import type { Config } from './config';
import { epochSeconds, type IpGuardDb } from './db';
import {
	formatIp,
	ipInCidr,
	isPrivateIp,
	parseCidr,
	parseIp,
	type ParsedCidr
} from './ip';

export interface CheckInput {
	headers: Headers;
	/** Explicit IP for diagnostics (`?ip=`). Does not consult forwarding headers. */
	ipOverride?: string | null;
	/** Explicit CF country for diagnostics (`?country=`); normally read from CF-IPCountry. */
	cfCountryOverride?: string | null;
	now?: number;
}

export interface BadIpRecord {
	source: string;
	firstSeen: number;
	lastSeen: number;
	expiresAt: number;
	active: boolean;
}

export interface CheckResult {
	allowed: boolean;
	ip: string | null;
	reasons: string[];
	country: {
		/** Cloudflare's CF-IPCountry header (null when absent/XX/unknown). */
		cf: string | null;
		/** Country from the offline iplocate ip-to-country database (null when unknown). */
		db: string | null;
		dbName: string | null;
		allowed: boolean;
		blockedCountries: string[];
	};
	asn: {
		asn: number;
		name: string | null;
		org: string | null;
		domain: string | null;
		countryCode: string | null;
	} | null;
	/** Active bad-IP sources (blocking). */
	bad: string[];
	/** Every stored reputation record, including expired ones. */
	records: BadIpRecord[];
	/** True when the address is in the permanent Tor don't-use list. */
	torSeen: boolean;
	sameNetwork: boolean;
	privateNetwork: boolean;
	network: {
		private: boolean;
		trustedCidr: string | null;
		trustedAsn: number | null;
	};
	checkedAt: number;
}

function firstHeaderValue(value: string | null): string | null {
	if (!value) return null;
	const first = value.split(',')[0]?.trim();
	return first ? first : null;
}

function resolveClientIp(input: CheckInput): string | null {
	if (input.ipOverride !== undefined && input.ipOverride !== null && input.ipOverride !== '') {
		return input.ipOverride.trim();
	}
	const headers = input.headers;
	for (const name of ['cf-connecting-ip', 'x-client-ip', 'x-real-ip', 'x-forwarded-for']) {
		const candidate = firstHeaderValue(headers.get(name));
		if (candidate) return candidate;
	}
	return null;
}

function normalizeCfCountry(raw: string | null | undefined): string | null {
	if (!raw) return null;
	const code = raw.trim().toUpperCase();
	if (code === 'T1') return code;
	if (!/^[A-Z]{2}$/.test(code)) return null;
	if (code === 'XX') return null;
	return code;
}

const cidrCache = new Map<string, ParsedCidr | null>();

function cachedCidr(value: string): ParsedCidr | null {
	if (!cidrCache.has(value)) cidrCache.set(value, parseCidr(value));
	return cidrCache.get(value) ?? null;
}

/**
 * Decides whether an IP is good.
 *
 * Allowed when it is not in a blocked ASN, not in any active bad-IP list, and either:
 *  - it belongs to this machine's network (loopback/private/CGNAT/ULA,
 *    configured trusted CIDR or trusted ASN), or
 *  - its country is in IPGUARD_ALLOWED_COUNTRIES (Algeria by default).
 *
 * Country comes from Cloudflare's CF-IPCountry header and, as a fallback or
 * cross-check, the offline ip-to-country database. If both know the country
 * they must agree, and an unknown country denies public IPs.
 */
export function checkIp(db: IpGuardDb, config: Config, input: CheckInput): CheckResult {
	const nowMs = input.now ?? Date.now();
	const nowSec = epochSeconds(nowMs);
	const rawIp = resolveClientIp(input);
	const parsed = rawIp ? parseIp(rawIp) : null;

	const cfRaw = (input.cfCountryOverride ?? input.headers.get('cf-ipcountry') ?? '').trim();
	const cfCode = normalizeCfCountry(cfRaw);

	if (!rawIp || !parsed) {
		return {
			allowed: false,
			ip: rawIp,
			reasons: [rawIp ? 'deny:invalid_ip' : 'deny:missing_ip'],
			country: {
				cf: cfCode,
				db: null,
				dbName: null,
				allowed: false,
				blockedCountries: cfCode && cfCode !== 'XX' ? [cfCode] : []
			},
			asn: null,
			bad: [],
			records: [],
			torSeen: false,
			sameNetwork: false,
			privateNetwork: false,
			network: { private: false, trustedCidr: null, trustedAsn: null },
			checkedAt: nowMs
		};
	}

	const normalizedIp = formatIp(parsed);
	const dbCountry = db.lookupCountry(parsed);
	const asn = db.lookupAsn(parsed);
	const records = db.badRecords(normalizedIp, nowSec);
	const bad = records.filter((record) => record.active).map((record) => record.source);
	const torSeen = db.isTorSeen(normalizedIp);

	const privateNetwork = isPrivateIp(parsed);
	let trustedCidr: string | null = null;
	for (const cidr of config.allowedCidrs) {
		const range = cachedCidr(cidr);
		if (range && ipInCidr(parsed, range)) {
			trustedCidr = cidr;
			break;
		}
	}
	const blockedAsn = asn && config.blockedAsns.has(asn.asn) ? asn.asn : null;
	const trustedAsn = asn && blockedAsn === null && config.allowedAsns.has(asn.asn) ? asn.asn : null;
	const sameNetwork = privateNetwork || trustedCidr !== null || trustedAsn !== null;

	const reasons: string[] = [];
	const blockedCountries: string[] = [];
	const countryReasons: string[] = [];

	if (cfCode === 'T1') {
		countryReasons.push('cf_country:T1');
		blockedCountries.push('T1');
	} else if (cfCode && !config.allowedCountries.has(cfCode)) {
		countryReasons.push(`country_not_allowed:${cfCode}`);
		blockedCountries.push(cfCode);
	}

	if (dbCountry && !config.allowedCountries.has(dbCountry.countryCode)) {
		countryReasons.push(`db_country_not_allowed:${dbCountry.countryCode}`);
		if (!blockedCountries.includes(dbCountry.countryCode)) {
			blockedCountries.push(dbCountry.countryCode);
		}
	}

	if (cfCode && cfCode !== 'T1' && dbCountry && cfCode !== dbCountry.countryCode) {
		countryReasons.push(`country_mismatch:${cfCode}/${dbCountry.countryCode}`);
	}

	if (!cfCode && !dbCountry) countryReasons.push('country_unknown');

	const countryAllowed = countryReasons.length === 0 && (cfCode !== null || dbCountry !== null);
	const effectiveCountry =
		cfCode && cfCode !== 'T1' ? cfCode : dbCountry?.countryCode ?? cfCode ?? null;

	if (blockedAsn !== null) reasons.push(`deny:blocked_asn:${blockedAsn}`);
	for (const source of bad) reasons.push(`deny:bad_ip:${source}`);
	if (bad.length === 0 && sameNetwork) {
		if (privateNetwork) reasons.push('allow:same_network:private');
		if (trustedCidr) reasons.push(`allow:same_network:cidr:${trustedCidr}`);
		if (trustedAsn !== null) reasons.push(`allow:same_network:asn:${trustedAsn}`);
	}
	if (countryAllowed) {
		reasons.push(`allow:country:${effectiveCountry}`);
	} else {
		for (const reason of countryReasons) {
			reasons.push(`${sameNetwork && bad.length === 0 ? 'info' : 'deny'}:${reason}`);
		}
	}

	const allowed = blockedAsn === null && bad.length === 0 && (sameNetwork || countryAllowed);

	return {
		allowed,
		ip: normalizedIp,
		reasons,
		country: {
			cf: cfCode,
			db: dbCountry?.countryCode ?? null,
			dbName: dbCountry?.countryName ?? null,
			allowed: countryAllowed,
			blockedCountries
		},
		asn: asn
			? {
					asn: asn.asn,
					name: asn.name,
					org: asn.org,
					domain: asn.domain,
					countryCode: asn.countryCode
				}
			: null,
		bad,
		records,
		torSeen,
		sameNetwork,
		privateNetwork,
		network: { private: privateNetwork, trustedCidr, trustedAsn },
		checkedAt: nowMs
	};
}
