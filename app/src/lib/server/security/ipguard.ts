import type { RequestEvent } from '@sveltejs/kit';

export interface IpGuardConfig {
	/** Base URL of the ipguard service, e.g. `http://127.0.0.1:8100`. */
	url: string;
	timeoutMs?: number;
	/** Allow the request when ipguard cannot be reached (default true). */
	failOpen?: boolean;
	fetchImpl?: typeof fetch;
	log?: (line: string) => void;
}

export interface IpGuardVerdict {
	allowed: boolean;
	ip?: string | null;
	reasons?: string[];
	[key: string]: unknown;
}

export interface IpGuardQueryResult {
	verdict: IpGuardVerdict | null;
	error?: string;
}

/**
 * Asks ipguard about the request. Cloudflare's CF-Connecting-IP / CF-IPCountry
 * headers are forwarded verbatim (the socket address is the local cloudflared
 * connection, not the visitor); X-Client-IP is the fallback for direct calls.
 */
export async function queryIpGuard(
	event: RequestEvent,
	options: IpGuardConfig
): Promise<IpGuardQueryResult> {
	const headers = new Headers({ accept: 'application/json' });

	for (const name of ['cf-connecting-ip', 'cf-ipcountry']) {
		const value = event.request.headers.get(name);
		if (value) headers.set(name, value);
	}
	try {
		const clientIp = event.getClientAddress();
		if (clientIp) headers.set('x-client-ip', clientIp);
	} catch {
		// No address available; ipguard will rely on the Cloudflare headers.
	}

	const fetchImpl = options.fetchImpl ?? fetch;
	try {
		const response = await fetchImpl(`${options.url.replace(/\/$/, '')}/v1/check`, {
			headers,
			signal: AbortSignal.timeout(options.timeoutMs ?? 2500)
		});
		if (!response.ok) return { verdict: null, error: `ipguard returned HTTP ${response.status}` };
		const data: unknown = await response.json();
		if (!data || typeof data !== 'object' || typeof (data as IpGuardVerdict).allowed !== 'boolean') {
			return { verdict: null, error: 'ipguard returned an invalid payload' };
		}
		return { verdict: data as IpGuardVerdict };
	} catch (error) {
		return { verdict: null, error: error instanceof Error ? error.message : String(error) };
	}
}

let lastFailureMessage: string | undefined;
let lastFailureLoggedAt = 0;

function noteFailure(options: IpGuardConfig, message: string): void {
	const now = Date.now();
	if (message === lastFailureMessage && now - lastFailureLoggedAt < 60_000) return;
	lastFailureMessage = message;
	lastFailureLoggedAt = now;
	options.log?.(`bayt-al-hikmah-security ipguard unavailable: ${message}`);
}

export interface IpGuardDecision {
	allowed: boolean;
	verdict?: IpGuardVerdict;
	error?: string;
}

/** Evaluates the guard for a request, applying fail-open/fail-closed on outage. */
export async function evaluateIpGuard(
	event: RequestEvent,
	options: IpGuardConfig
): Promise<IpGuardDecision> {
	const result = await queryIpGuard(event, options);
	if (result.verdict) return { allowed: result.verdict.allowed, verdict: result.verdict };

	const message = result.error ?? 'unavailable';
	noteFailure(options, message);
	return { allowed: options.failOpen ?? true, error: message };
}

/** Paths that must stay reachable so operators can inspect the guard's verdict. */
export function isIpGuardExempt(pathname: string): boolean {
	return pathname === '/api/ip-check' || pathname === '/api/ip-check/';
}

/**
 * Sensitive actions that require a good IP; the rest of the site is read-only
 * accessible from any IP. Add future buying/checkout paths here.
 */
export function isSensitiveRequest(pathname: string, method: string): boolean {
	const path = pathname.length > 1 && pathname.endsWith('/') ? pathname.slice(0, -1) : pathname;
	const read = method === 'GET' || method === 'HEAD' || method === 'OPTIONS';

	// Registration page, seller registration and guest checkout (orders).
	if (path === '/register') return true;
	if (path === '/api/store' && !read) return true;
	if (path === '/api/orders' && !read) return true;

	return false;
}
