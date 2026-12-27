/** Environment-driven configuration for the ipguard service. */

export interface ProxyEndpoint {
	provider: string;
	host: string;
	port: number;
	url: string;
}

export interface Config {
	host: string;
	port: number;
	dbPath: string;
	dataDir: string;

	allowedCountries: Set<string>;
	allowedCidrs: string[];
	allowedAsns: Set<number>;
	blockedAsns: Set<number>;

	proxyHarvestEnabled: boolean;
	proxyEndpoints: ProxyEndpoint[];
	proxyRequireCountry: string;
	proxyDelayMs: number;
	proxyTtlSeconds: number;
	/** Daily proxy traffic cap in MiB; 0 means no cap. */
	proxyDailyLimitMb: number;
	proxyDailyLimitBytes: number;
	proxyTraceUrl: string;
	fetchTimeoutMs: number;

	torExitCountry: string;
	torTtlSeconds: number;
	torDelayMs: number;
	torMaxDuplicates: number;
	torExhaustedDelayMs: number;
	torFailureDelayMs: number;
	torHttpProxy: string;
	torHttpPort: number;
	torBinary: string;
	torIpifyUrl: string;
	torRequestTimeoutMs: number;
	torRunSeconds: number;

	iplocateApiKey: string;
	iplocateBaseUrl: string;
	iplocateRefreshSeconds: number;
	iplocateImportOnStart: boolean;

	cleanupIntervalSeconds: number;
	logChecks: boolean;
}

function stringEnv(env: NodeJS.ProcessEnv, name: string, fallback = ''): string {
	const value = env[name];
	return value === undefined || value.trim() === '' ? fallback : value.trim();
}

function intEnv(env: NodeJS.ProcessEnv, name: string, fallback: number): number {
	const raw = env[name];
	if (raw === undefined || raw.trim() === '') return fallback;
	const parsed = Number(raw);
	return Number.isFinite(parsed) && parsed >= 0 ? Math.floor(parsed) : fallback;
}

function numberEnv(env: NodeJS.ProcessEnv, name: string, fallback: number): number {
	const raw = env[name];
	if (raw === undefined || raw.trim() === '') return fallback;
	const parsed = Number(raw);
	return Number.isFinite(parsed) && parsed >= 0 ? parsed : fallback;
}

function boolEnv(env: NodeJS.ProcessEnv, name: string, fallback: boolean): boolean {
	const raw = env[name];
	if (raw === undefined || raw.trim() === '') return fallback;
	return ['1', 'true', 'yes', 'on'].includes(raw.trim().toLowerCase());
}

function csvEnv(env: NodeJS.ProcessEnv, name: string): string[] {
	return stringEnv(env, name)
		.split(',')
		.map((part) => part.trim())
		.filter(Boolean);
}

/** Parses `host:port:user:pass` (or `host:port`) into a proxy URL. */
export function parseProxySpec(spec: string, provider = 'proxy'): ProxyEndpoint | null {
	const trimmed = spec.trim();
	if (!trimmed) return null;
	const parts = trimmed.split(':');
	if (parts.length < 2) return null;

	const host = parts[0].trim();
	if (!host) return null;

	const actualPort = Number(parts[1]);
	let username = '';
	let password = '';
	if (parts.length >= 4) {
		username = parts[2];
		password = parts.slice(3).join(':');
	}

	if (!Number.isInteger(actualPort) || actualPort <= 0 || actualPort > 65535) return null;

	const auth = username ? `${encodeURIComponent(username)}:${encodeURIComponent(password)}@` : '';
	return {
		provider,
		host,
		port: actualPort,
		url: `http://${auth}${host}:${actualPort}`
	};
}

export function loadConfig(env: NodeJS.ProcessEnv = process.env): Config {
	const allowedCountries = new Set(
		csvEnv(env, 'IPGUARD_ALLOWED_COUNTRIES').map((code) => code.toUpperCase())
	);
	if (allowedCountries.size === 0) allowedCountries.add('DZ');

	const allowedAsns = new Set(
		csvEnv(env, 'IPGUARD_ALLOWED_ASNS')
			.map((value) => Number(value.replace(/^AS/i, '')))
			.filter((value) => Number.isInteger(value) && value > 0)
	);

	// Cloudflare-operated ASNs (WARP/Gateway exits) and dedicated Algerian
	// hosting/cloud ASNs (HOSTARTS, AYRADE) are blocked by default: proxy/bot
	// traffic often arrives from them with a plausible country code. Major
	// consumer/mobile ISPs stay allowed; only their bad IPs are blocked.
	const defaultBlockedAsns = [
		'13335', '14789', '22061', '132892', '139242', '202623', '203898', '209242',
		'394536', '395747', '400095', '402542',
		'329667', '329494'
	];
	const blockedAsnsRaw = env.IPGUARD_BLOCKED_ASNS;
	const blockedAsns = new Set(
		(blockedAsnsRaw === undefined || blockedAsnsRaw.trim() === ''
			? defaultBlockedAsns
			: csvEnv(env, 'IPGUARD_BLOCKED_ASNS')
		)
			.map((value) => Number(value.replace(/^AS/i, '')))
			.filter((value) => Number.isInteger(value) && value > 0)
	);

	const proxyEndpoints: ProxyEndpoint[] = [];
	const extraProviders = stringEnv(env, 'IPGUARD_PROXY_PROVIDERS');
	if (extraProviders) {
		try {
			const parsed: unknown = JSON.parse(extraProviders);
			if (Array.isArray(parsed)) {
				for (const provider of parsed) {
					if (
						!provider ||
						typeof provider !== 'object' ||
						typeof (provider as { name?: unknown }).name !== 'string' ||
						!Array.isArray((provider as { proxies?: unknown }).proxies)
					) {
						continue;
					}
					const name = (provider as { name: string }).name.trim();
					for (const spec of (provider as { proxies: unknown[] }).proxies) {
						if (typeof spec !== 'string') continue;
						const endpoint = parseProxySpec(spec, name || 'proxy');
						if (endpoint) proxyEndpoints.push(endpoint);
					}
				}
			}
		} catch {
			// Ignore malformed JSON; FLASHPROXY_LITE_PROXIES still works.
		}
	}
	for (const spec of csvEnv(env, 'FLASHPROXY_LITE_PROXIES')) {
		const endpoint = parseProxySpec(spec, 'flashproxy-lite');
		if (endpoint) proxyEndpoints.push(endpoint);
	}
	const uniqueEndpoints = [
		...new Map(proxyEndpoints.map((endpoint) => [`${endpoint.provider}|${endpoint.url}`, endpoint])).values()
	];
	const parsedLimitMb = numberEnv(env, 'PROXY_DAILY_LIMIT_MB', 0);
	const proxyDailyLimitMb = parsedLimitMb > 0 ? parsedLimitMb : 0;
	const proxyDailyLimitBytes = Math.floor(proxyDailyLimitMb * 1024 * 1024);

	return {
		host: stringEnv(env, 'IPGUARD_HOST', '127.0.0.1'),
		port: intEnv(env, 'IPGUARD_PORT', 8100),
		dbPath: stringEnv(env, 'IPGUARD_DB', './data/ipguard.sqlite'),
		dataDir: stringEnv(env, 'IPGUARD_DATA_DIR', './data'),

		allowedCountries,
		allowedCidrs: csvEnv(env, 'IPGUARD_ALLOWED_CIDRS'),
		allowedAsns,
		blockedAsns,

		proxyHarvestEnabled: boolEnv(env, 'PROXY_HARVEST_ENABLED', true),
		proxyEndpoints: uniqueEndpoints,
		proxyRequireCountry: stringEnv(env, 'PROXY_REQUIRE_COUNTRY', 'DZ').toUpperCase(),
		proxyDelayMs: intEnv(env, 'PROXY_HARVEST_DELAY_MS', 1000),
		proxyTtlSeconds: intEnv(env, 'PROXY_IP_TTL_SECONDS', 7 * 24 * 3600),
		proxyDailyLimitMb,
		proxyDailyLimitBytes,
		proxyTraceUrl: stringEnv(env, 'PROXY_TRACE_URL', 'https://www.cloudflare.com/cdn-cgi/trace'),
		proxyTraceUrl: stringEnv(env, 'PROXY_TRACE_URL', 'https://www.cloudflare.com/cdn-cgi/trace'),
		fetchTimeoutMs: intEnv(env, 'IPGUARD_FETCH_TIMEOUT_MS', 20_000),

		torExitCountry: stringEnv(env, 'TOR_EXIT_COUNTRY', 'dz').toLowerCase().replace(/[{}]/g, ''),
		torTtlSeconds: intEnv(env, 'TOR_IP_TTL_SECONDS', 30 * 24 * 3600),
		torDelayMs: intEnv(env, 'TOR_HARVEST_DELAY_MS', 1000),
		torMaxDuplicates: intEnv(env, 'TOR_MAX_DUPLICATES', 20),
		torExhaustedDelayMs: intEnv(env, 'TOR_EXHAUSTED_DELAY_MS', 30 * 60 * 1000),
		torFailureDelayMs: intEnv(env, 'TOR_FAILURE_DELAY_MS', 15_000),
		torHttpProxy: stringEnv(env, 'TOR_HTTP_PROXY', ''),
		torHttpPort: intEnv(env, 'TOR_HTTP_PORT', 8118),
		torBinary: stringEnv(env, 'TOR_BINARY', 'tor'),
		torIpifyUrl: stringEnv(env, 'TOR_IPIFY_URL', 'https://api.ipify.org'),
		torRequestTimeoutMs: intEnv(env, 'TOR_REQUEST_TIMEOUT_MS', 20_000),
		torRunSeconds: intEnv(env, 'TOR_RUN_SECONDS', 0),

		iplocateApiKey: stringEnv(env, 'IPLOCATE_API_KEY'),
		iplocateBaseUrl: stringEnv(env, 'IPLOCATE_BASE_URL', 'https://www.iplocate.io').replace(
			/\/$/,
			''
		),
		iplocateRefreshSeconds: intEnv(env, 'IPLOCATE_REFRESH_SECONDS', 24 * 3600),
		iplocateImportOnStart: boolEnv(env, 'IPLOCATE_IMPORT_ON_START', true),

		cleanupIntervalSeconds: intEnv(env, 'IPGUARD_CLEANUP_INTERVAL_SECONDS', 3600),
		logChecks: boolEnv(env, 'IPGUARD_LOG_CHECKS', false)
	};
}
