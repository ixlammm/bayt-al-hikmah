import { describe, expect, test } from 'bun:test';
import { checkIp } from '../src/check';
import { loadConfig } from '../src/config';
import { IpGuardDb, type CountryRow } from '../src/db';
import { cidrRangeBytes, parseCidr } from '../src/ip';

function seed(db: IpGuardDb): void {
	db.resetCountryStaging();
	const countries: Array<[string, string, string]> = [
		['105.100.0.0/16', 'DZ', 'Algeria'],
		['8.8.8.0/24', 'US', 'United States'],
		['2a09:bac5::/32', 'DZ', 'Algeria'],
		['102.206.40.0/22', 'DZ', 'Algeria'],
		['102.207.216.0/22', 'DZ', 'Algeria']
	];
	db.insertCountryBatch(
		countries.map(([cidr, code, name]) => ({
			...cidrRangeBytes(parseCidr(cidr)!),
			countryCode: code,
			countryName: name,
			continentCode: null
		})) as CountryRow[]
	);
	db.swapCountryStaging();

	db.resetAsnStaging();
	db.insertAsnBatch([
		{
			...cidrRangeBytes(parseCidr('105.100.0.0/16')!),
			asn: 36947,
			countryCode: 'DZ',
			name: 'ALGTEL-AS',
			org: 'Telecom Algeria',
			domain: 'djaweb.dz'
		},
		{
			...cidrRangeBytes(parseCidr('8.8.8.0/24')!),
			asn: 15169,
			countryCode: 'US',
			name: 'GOOGLE',
			org: 'Google LLC',
			domain: 'google.com'
		},
		{
			...cidrRangeBytes(parseCidr('2a09:bac5::/32')!),
			asn: 13335,
			countryCode: 'US',
			name: 'CLOUDFLARENET',
			org: 'Cloudflare, Inc.',
			domain: 'cloudflare.com'
		},
		{
			...cidrRangeBytes(parseCidr('102.206.40.0/22')!),
			asn: 329667,
			countryCode: 'DZ',
			name: 'HOSTARTS',
			org: 'EURL HOST ARTS',
			domain: 'hostarts.com'
		},
		{
			...cidrRangeBytes(parseCidr('102.207.216.0/22')!),
			asn: 329494,
			countryCode: 'DZ',
			name: 'AYRADE',
			org: 'AYRADE',
			domain: 'ayrade.com'
		}
	]);
	db.swapAsnStaging();
}

describe('checkIp', () => {
	const now = 1_700_000_000_000;

	test('allows an Algerian IP from the Cloudflare header', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		const result = checkIp(db, loadConfig({}), {
			headers: new Headers({
				'cf-connecting-ip': '105.100.94.11',
				'cf-ipcountry': 'DZ'
			}),
			now
		});

		expect(result.allowed).toBe(true);
		expect(result.reasons).toEqual(['allow:country:DZ']);
		expect(result.country).toEqual({
			cf: 'DZ',
			db: 'DZ',
			dbName: 'Algeria',
			allowed: true,
			blockedCountries: []
		});
		expect(result.asn?.asn).toBe(36947);
	});

	test('denies blocked ASNs such as Cloudflare even when the country is allowed', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		const result = checkIp(db, loadConfig({}), {
			headers: new Headers({
				'cf-connecting-ip': '2a09:bac5:306c:3632::566:35',
				'cf-ipcountry': 'DZ'
			}),
			now
		});

		expect(result.allowed).toBe(false);
		expect(result.asn?.asn).toBe(13335);
		expect(result.reasons).toContain('deny:blocked_asn:13335');
	});

	test('gives blocked ASNs precedence over trusted CIDRs and allowed ASNs', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		const result = checkIp(
			db,
			loadConfig({
				IPGUARD_ALLOWED_CIDRS: '8.8.8.0/24',
				IPGUARD_ALLOWED_ASNS: 'AS15169',
				IPGUARD_BLOCKED_ASNS: 'AS15169'
			}),
			{ headers: new Headers({ 'cf-connecting-ip': '8.8.8.8' }), now }
		);

		expect(result.allowed).toBe(false);
		expect(result.reasons).toContain('deny:blocked_asn:15169');
	});

	test('denies Algerian hosting ASNs by default even with matching country', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		for (const [ip, asn] of [
			['102.206.40.10', 329667],
			['102.207.216.10', 329494]
		] as const) {
			const result = checkIp(db, loadConfig({}), {
				headers: new Headers({ 'cf-connecting-ip': ip, 'cf-ipcountry': 'DZ' }),
				now
			});
			expect(result.allowed).toBe(false);
			expect(result.asn?.asn).toBe(asn);
			expect(result.reasons).toContain(`deny:blocked_asn:${asn}`);
		}
	});

	test('denies foreign IPs', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		const result = checkIp(db, loadConfig({}), {
			headers: new Headers({
				'cf-connecting-ip': '8.8.8.8',
				'cf-ipcountry': 'US'
			}),
			now
		});
		expect(result.allowed).toBe(false);
		expect(result.reasons).toContain('deny:country_not_allowed:US');
		expect(result.country.blockedCountries).toEqual(['US']);
	});

	test('falls back to the ip-to-country database when CF-IPCountry is missing', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		const result = checkIp(db, loadConfig({}), {
			headers: new Headers({ 'cf-connecting-ip': '105.100.94.11' }),
			now
		});
		expect(result.allowed).toBe(true);
		expect(result.country.cf).toBeNull();
		expect(result.country.db).toBe('DZ');
		expect(result.reasons).toEqual(['allow:country:DZ']);

		const unknown = checkIp(db, loadConfig({}), {
			headers: new Headers({ 'cf-connecting-ip': '192.0.2.55' }),
			now
		});
		expect(unknown.allowed).toBe(false);
		expect(unknown.reasons).toContain('deny:country_unknown');
	});

	test('denies country mismatches and database-blocked countries', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		const mismatch = checkIp(db, loadConfig({}), {
			headers: new Headers({ 'cf-connecting-ip': '8.8.8.8', 'cf-ipcountry': 'DZ' }),
			now
		});
		expect(mismatch.allowed).toBe(false);
		expect(mismatch.reasons).toContain('deny:db_country_not_allowed:US');
		expect(mismatch.reasons).toContain('deny:country_mismatch:DZ/US');

		const dbBlocked = checkIp(db, loadConfig({}), {
			headers: new Headers({ 'cf-connecting-ip': '8.8.8.8' }),
			now
		});
		expect(dbBlocked.allowed).toBe(false);
		expect(dbBlocked.reasons).toContain('deny:db_country_not_allowed:US');
	});

	test('denies a bad IP even when it is Algerian', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		db.recordBadIp('105.100.94.11', 'flashproxy-lite', 600, Math.floor(now / 1000));
		const result = checkIp(db, loadConfig({}), {
			headers: new Headers({
				'cf-connecting-ip': '105.100.94.11',
				'cf-ipcountry': 'DZ'
			}),
			now
		});
		expect(result.allowed).toBe(false);
		expect(result.bad).toEqual(['flashproxy-lite']);
		expect(result.reasons).toContain('deny:bad_ip:flashproxy-lite');
		expect(result.records).toEqual([
			{
				source: 'flashproxy-lite',
				firstSeen: Math.floor(now / 1000),
				lastSeen: Math.floor(now / 1000),
				expiresAt: Math.floor(now / 1000) + 600,
				active: true
			}
		]);
	});

	test('includes torSeen and expired records for a looked-up IP', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		const nowSec = Math.floor(now / 1000);
		db.markTorSeen('105.100.94.11', nowSec);
		db.recordBadIp('105.100.94.11', 'tor', 10, nowSec - 100);
		const result = checkIp(db, loadConfig({}), {
			headers: new Headers({
				'cf-connecting-ip': '105.100.94.11',
				'cf-ipcountry': 'DZ'
			}),
			now
		});
		expect(result.torSeen).toBe(true);
		expect(result.bad).toEqual([]);
		expect(result.records[0].active).toBe(false);
		expect(result.allowed).toBe(true);
	});

	test('allows private / same-network IPs without a country', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		for (const ip of ['127.0.0.1', '10.0.0.5', '100.64.1.2', '192.168.1.10']) {
			const result = checkIp(db, loadConfig({}), {
				headers: new Headers({ 'x-client-ip': ip }),
				now
			});
			expect(result.allowed).toBe(true);
			expect(result.sameNetwork).toBe(true);
			expect(result.privateNetwork).toBe(true);
		}
	});

	test('supports configured trusted CIDRs and ASNs', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		const byCidr = checkIp(
			db,
			loadConfig({ IPGUARD_ALLOWED_CIDRS: '8.8.8.0/24' }),
			{ headers: new Headers({ 'cf-connecting-ip': '8.8.8.8' }), now }
		);
		expect(byCidr.allowed).toBe(true);
		expect(byCidr.reasons).toContain('allow:same_network:cidr:8.8.8.0/24');

		const byAsn = checkIp(
			db,
			loadConfig({ IPGUARD_ALLOWED_ASNS: 'AS15169' }),
			{ headers: new Headers({ 'cf-connecting-ip': '8.8.8.8' }), now }
		);
		expect(byAsn.allowed).toBe(true);
		expect(byAsn.reasons).toContain('allow:same_network:asn:15169');
	});

	test('treats CF-IPCountry XX as unknown, falling back to the database or same-network', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		const publicResult = checkIp(db, loadConfig({}), {
			headers: new Headers({
				'cf-connecting-ip': '105.100.94.11',
				'cf-ipcountry': 'XX'
			}),
			now
		});
		expect(publicResult.allowed).toBe(true);
		expect(publicResult.country.cf).toBeNull();
		expect(publicResult.country.db).toBe('DZ');

		const unknownResult = checkIp(db, loadConfig({}), {
			headers: new Headers({
				'cf-connecting-ip': '192.0.2.55',
				'cf-ipcountry': 'XX'
			}),
			now
		});
		expect(unknownResult.allowed).toBe(false);
		expect(unknownResult.reasons).toContain('deny:country_unknown');

		const localResult = checkIp(db, loadConfig({}), {
			headers: new Headers({ 'x-client-ip': '127.0.0.1', 'cf-ipcountry': 'XX' }),
			now
		});
		expect(localResult.allowed).toBe(true);
		expect(localResult.reasons).toContain('info:country_unknown');
	});

	test('denies Cloudflare T1 (Tor) even for otherwise unknown addresses', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		const result = checkIp(db, loadConfig({}), {
			headers: new Headers({
				'cf-connecting-ip': '192.0.2.55',
				'cf-ipcountry': 'T1'
			}),
			now
		});
		expect(result.allowed).toBe(false);
		expect(result.reasons).toContain('deny:cf_country:T1');
	});

	test('handles missing or invalid IPs', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		const missing = checkIp(db, loadConfig({}), { headers: new Headers(), now });
		expect(missing.allowed).toBe(false);
		expect(missing.reasons).toEqual(['deny:missing_ip']);

		const invalid = checkIp(db, loadConfig({}), {
			headers: new Headers({ 'cf-connecting-ip': 'not-an-ip' }),
			now
		});
		expect(invalid.allowed).toBe(false);
		expect(invalid.reasons).toEqual(['deny:invalid_ip']);
	});

	test('prefers CF-Connecting-IP and forwards CF-IPCountry from headers', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		const result = checkIp(db, loadConfig({}), {
			headers: new Headers({
				'cf-connecting-ip': '105.100.94.11',
				'x-client-ip': '8.8.8.8',
				'cf-ipcountry': 'dz'
			}),
			now
		});
		expect(result.ip).toBe('105.100.94.11');
		expect(result.allowed).toBe(true);
	});

	test('supports diagnostic ip and country overrides', () => {
		const db = new IpGuardDb(':memory:');
		seed(db);
		const result = checkIp(db, loadConfig({}), {
			headers: new Headers(),
			ipOverride: '105.100.94.11',
			cfCountryOverride: 'dz',
			now
		});
		expect(result.allowed).toBe(true);
		expect(result.reasons).toEqual(['allow:country:DZ']);

		const mismatch = checkIp(db, loadConfig({}), {
			headers: new Headers(),
			ipOverride: '8.8.8.8',
			cfCountryOverride: 'DZ',
			now
		});
		expect(mismatch.allowed).toBe(false);
		expect(mismatch.reasons).toContain('deny:country_mismatch:DZ/US');
	});
});
