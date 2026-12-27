import type { Config, ProxyEndpoint } from './config';
import { utcDay, type IpGuardDb } from './db';
import { formatIp, parseIp } from './ip';
import type { Logger } from './logger';
import { errorMessage, sleep } from './util';

/**
 * Wire-traffic estimate per HTTPS request through the proxy. A real FlashProxy
 * Lite CONNECT + TLS handshake + Cloudflare trace exchange measures ~7.6 KB
 * (TLS setup dominates the ~230-byte body); charging a conservative fixed
 * overhead keeps the daily cap below the provider quota.
 */
export const PROXY_WIRE_OVERHEAD_BYTES = 7000;
export const PROXY_FAILED_REQUEST_BYTES = 7600;

export function estimateProxyWireBytes(response: Response, bodyBytes: number): number {
	let responseHeaderBytes = 24; // HTTP status line
	response.headers.forEach((value, key) => {
		responseHeaderBytes += key.length + value.length + 4;
	});
	const requestHeaderBytes = 180; // request line + headers + proxy auth
	return PROXY_WIRE_OVERHEAD_BYTES + requestHeaderBytes + responseHeaderBytes + bodyBytes;
}

export interface ProxyBudget {
	day: string;
	usedBytes: number;
	limitBytes: number;
	remainingBytes: number | null;
	reached: boolean;
	resetAtMs: number | null;
}

/** Snapshot of today's (UTC) proxy traffic budget; limit 0 disables the cap. */
export function proxyBudget(db: IpGuardDb, config: Config, nowMs = Date.now()): ProxyBudget {
	const day = utcDay(nowMs);
	const usedBytes = db.getProxyUsage(day).bytes;
	const limitBytes = config.proxyDailyLimitBytes;
	const reached = limitBytes > 0 && usedBytes >= limitBytes;
	let resetAtMs: number | null = null;
	if (limitBytes > 0) {
		const d = new Date(nowMs);
		resetAtMs = Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate() + 1);
	}
	return {
		day,
		usedBytes,
		limitBytes,
		remainingBytes: limitBytes > 0 ? Math.max(0, limitBytes - usedBytes) : null,
		reached,
		resetAtMs
	};
}

export interface TraceInfo {
	ip: string;
	loc: string | null;
}

export function parseTrace(text: string): TraceInfo | null {
	let ip: string | null = null;
	let loc: string | null = null;
	for (const line of text.split(/\r?\n/)) {
		const eq = line.indexOf('=');
		if (eq === -1) continue;
		const key = line.slice(0, eq).trim();
		const value = line.slice(eq + 1).trim();
		if (key === 'ip') ip = value;
		else if (key === 'loc') loc = value;
	}
	if (!ip) return null;
	const parsed = parseIp(ip);
	if (!parsed) return null;
	return { ip: formatIp(parsed), loc: loc ? loc.toUpperCase() : null };
}

export interface ProxyHarvestOptions {
	fetchImpl?: typeof fetch;
	now?: () => number;
	cursor?: { index: number };
}

export interface ProxyHarvestResult {
	recorded: boolean;
	ip?: string;
	loc?: string | null;
	source?: string;
	reason?: string;
	inserted?: boolean;
	expiresAt?: number;
	bytesUsed?: number;
}

/** Performs one request through the next configured proxy endpoint. */
export async function harvestProxyOnce(
	db: IpGuardDb,
	config: Config,
	logger: Logger,
	options: ProxyHarvestOptions = {}
): Promise<ProxyHarvestResult> {
	const endpoints = config.proxyEndpoints;
	if (endpoints.length === 0) return { recorded: false, reason: 'no_proxy_endpoints' };

	const cursor = options.cursor ?? { index: 0 };
	const endpoint: ProxyEndpoint = endpoints[cursor.index % endpoints.length];
	cursor.index = (cursor.index + 1) % endpoints.length;

	const fetchImpl = options.fetchImpl ?? fetch;
	const now = options.now ?? Date.now;

	const response = await fetchImpl(config.proxyTraceUrl, {
		proxy: endpoint.url,
		headers: {
			accept: 'text/plain',
			// Force a fresh proxy tunnel per request: FlashProxy Lite hands out a
			// sticky exit per proxy connection, so connection reuse would keep
			// returning the same IP instead of rotating.
			connection: 'close',
			'user-agent': 'bayt-al-hikmah-ipguard/0.1'
		},
		signal: AbortSignal.timeout(config.fetchTimeoutMs)
	} as RequestInit);

	if (!response.ok) {
		throw new Error(`trace returned HTTP ${response.status}`);
	}

	const bodyText = await response.text();
	const bytesUsed = estimateProxyWireBytes(response, Buffer.byteLength(bodyText));
	const trace = parseTrace(bodyText);
	if (!trace) {
		return { recorded: false, reason: 'invalid_trace', source: endpoint.provider, bytesUsed };
	}

	if (config.proxyRequireCountry && trace.loc !== config.proxyRequireCountry) {
		logger.warn(
			`proxy harvest skipped ip=${trace.ip} loc=${trace.loc ?? '-'} expected=${config.proxyRequireCountry}`
		);
		return {
			recorded: false,
			ip: trace.ip,
			loc: trace.loc,
			source: endpoint.provider,
			reason: 'country_mismatch',
			bytesUsed
		};
	}

	const recorded = db.recordBadIp(
		trace.ip,
		endpoint.provider,
		config.proxyTtlSeconds,
		Math.floor(now() / 1000)
	);
	return {
		recorded: true,
		ip: trace.ip,
		loc: trace.loc,
		source: endpoint.provider,
		inserted: recorded.inserted,
		expiresAt: recorded.expiresAt,
		bytesUsed
	};
}

/** Continuously rotates through the proxy endpoints, recording each exit IP with a TTL. */
export async function runProxyHarvester(
	db: IpGuardDb,
	config: Config,
	logger: Logger,
	options: {
		fetchImpl?: typeof fetch;
		now?: () => number;
		signal?: AbortSignal;
		/** How often to re-check the day while the daily cap is reached. */
		capPollMs?: number;
	} = {}
): Promise<void> {
	if (config.proxyEndpoints.length === 0) {
		logger.warn('proxy harvester: FLASHPROXY_LITE_PROXIES is empty, not starting');
		return;
	}
	logger.info(
		`proxy harvester starting endpoints=${config.proxyEndpoints.length} ttl_s=${config.proxyTtlSeconds} delay_ms=${config.proxyDelayMs} daily_limit_mb=${config.proxyDailyLimitMb || 'none'}`
	);

	const now = options.now ?? Date.now;
	const capPollMs = options.capPollMs ?? 60_000;
	const cursor = { index: 0 };
	let failures = 0;
	let attempts = 0;
	let recorded = 0;
	let newIps = 0;
	let lastSummaryAt = Date.now();
	let capReachedDay: string | null = null;

	while (!options.signal?.aborted) {
		const budget = proxyBudget(db, config, now());
		if (budget.reached) {
			if (capReachedDay !== budget.day) {
				capReachedDay = budget.day;
				logger.warn(
					`proxy daily cap reached day=${budget.day} used_bytes=${budget.usedBytes} limit_bytes=${budget.limitBytes} pausing until ${new Date(budget.resetAtMs ?? now()).toISOString()}`
				);
			}
			const waitUntilReset = Math.max(1000, (budget.resetAtMs ?? now()) - now() + 500);
			await sleep(Math.min(Math.max(capPollMs, 1), waitUntilReset), options.signal);
			continue;
		}
		if (capReachedDay !== null) {
			logger.info(
				`proxy daily cap reset day=${budget.day} used_bytes=${budget.usedBytes} limit_bytes=${budget.limitBytes}`
			);
			capReachedDay = null;
		}

		let delay = config.proxyDelayMs;
		let bytesUsed = 0;
		try {
			const result = await harvestProxyOnce(db, config, logger, {
				...options,
				cursor
			});
			attempts++;
			failures = 0;
			bytesUsed = result.bytesUsed ?? PROXY_FAILED_REQUEST_BYTES;

			if (result.recorded && result.ip) {
				recorded++;
				if (result.inserted) newIps++;
				if (result.inserted && (newIps <= 5 || newIps % 100 === 0)) {
					logger.info(
						`proxy harvest new ip=${result.ip} source=${result.source} loc=${result.loc ?? '-'} new_total=${newIps}`
					);
				}
			} else if (result.reason && result.reason !== 'no_proxy_endpoints') {
				logger.warn(`proxy harvest not recorded reason=${result.reason} ip=${result.ip ?? '-'}`);
			}
		} catch (error) {
			attempts++;
			failures++;
			bytesUsed = PROXY_FAILED_REQUEST_BYTES;
			logger.warn(`proxy harvest failed: ${errorMessage(error)}`);
			delay = Math.min(30_000, config.proxyDelayMs * 2 ** Math.min(failures, 5));
		}

		if (bytesUsed > 0) db.addProxyUsage(utcDay(now()), bytesUsed);

		const nowMs = Date.now();
		if (nowMs - lastSummaryAt >= 60_000) {
			lastSummaryAt = nowMs;
			const usage = db.getProxyUsage(utcDay(now()));
			logger.info(
				`proxy harvest summary attempts=${attempts} recorded=${recorded} new=${newIps} failures=${failures} bytes_today=${usage.bytes}${config.proxyDailyLimitBytes > 0 ? ` limit_bytes=${config.proxyDailyLimitBytes}` : ''}`
			);
		}

		await sleep(delay, options.signal);
	}
}
