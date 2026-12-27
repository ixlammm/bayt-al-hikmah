import { appendFile, mkdir } from 'node:fs/promises';
import { dirname } from 'node:path';
import type { RequestEvent } from '@sveltejs/kit';
import type { Handle } from '@sveltejs/kit/hooks';
import { evaluateAppSec, hasChallengeCookie, type AppSecConfig } from './appsec';
import { CrowdSecBouncer } from './crowdsec';
import {
	evaluateIpGuard,
	isIpGuardExempt,
	isSensitiveRequest,
	type IpGuardConfig
} from './ipguard';
import { ipKey, isIp } from './ip';
import { TokenBucketLimiter, type LimitRule } from './rate-limit';

export type LimitName = 'global' | 'page' | 'auth' | 'apiRead' | 'apiWrite';

export interface SecurityOptions {
	/** Master switch, so local work can opt out with SECURITY_ENABLED=false. */
	enabled: boolean;
	/**
	 * Trust `X-Real-IP`, `CF-Connecting-IP` and `X-Forwarded-For`. Only enable
	 * behind your own proxy/Cloudflare, never on a directly exposed port.
	 */
	trustProxy: boolean;
	crowdsec?: { lapiUrl: string; apiKey: string };
	/** IP reputation / country guard. Omit to disable the check. */
	ipguard?: IpGuardConfig;
	/** CrowdSec AppSec WAF / bot challenge. Omit to disable it. */
	appsec?: AppSecConfig;
	/** Optional file for nginx-combined access lines read by a local CrowdSec engine. */
	accessLog?: string;
	limits?: Partial<Record<LimitName, LimitRule>>;
	log?: (line: string) => void;
}

/** Requests per window, per client. Tuned to be invisible to people, sharp on scripts. */
export const DEFAULT_LIMITS: Record<LimitName, LimitRule> = {
	global: { points: 600, windowMs: 60_000 },
	page: { points: 180, windowMs: 60_000 },
	auth: { points: 60, windowMs: 60_000 },
	apiRead: { points: 120, windowMs: 60_000 },
	apiWrite: { points: 30, windowMs: 60_000 }
};

interface PendingChallenge {
	firstAt: number;
	count: number;
	navigate: boolean;
}

// A real browser solves the hidden-iframe challenge within seconds, even on a
// slow phone. Give page navigations a generous grace window before falling back
// to the visible branded loader (which is mainly for scripts without JS).
const BACKGROUND_CHALLENGE_GRACE_MS = 90_000;
const BACKGROUND_CHALLENGE_GRACE_REQUESTS = 12;
const BACKGROUND_CHALLENGE_DATA_GRACE_REQUESTS = 120;

/** SvelteKit client-side navigations fetch a route's data from this endpoint. */
function isSvelteKitDataRequest(event: RequestEvent): boolean {
	// SvelteKit normalises `event.url` to the page path; the raw request URL keeps
	// the `/__data.json` suffix that identifies a client-side navigation payload.
	const paths = [event.url.pathname];
	try {
		paths.push(new URL(event.request.url).pathname);
	} catch {
		// Fall back to the normalised URL if the request URL cannot be parsed.
	}

	return paths.some((path) => path === '/__data.json' || path.endsWith('/__data.json'));
}

interface SecurityState {
	limiter: TokenBucketLimiter;
	bouncer: CrowdSecBouncer | undefined;
	pendingChallenges: Map<string, PendingChallenge>;
}

// Kept on globalThis so Vite's dev reload doesn't stack pollers and buckets.
const globalState = globalThis as unknown as { __baytAlHikmahSecurity?: SecurityState };

function state(): SecurityState {
	globalState.__baytAlHikmahSecurity ??= {
		limiter: new TokenBucketLimiter(),
		bouncer: undefined,
		pendingChallenges: new Map()
	};
	return globalState.__baytAlHikmahSecurity;
}

/** Allows an unverified page navigation while the hidden iframe solves the challenge. */
function allowBackgroundChallenge(event: RequestEvent, key: string, now: number): boolean {
	const shared = state();
	if (shared.pendingChallenges.size > 1000) {
		for (const [candidate, pending] of shared.pendingChallenges) {
			if (now - pending.firstAt > 3600_000) shared.pendingChallenges.delete(candidate);
		}
	}

	const entry = shared.pendingChallenges.get(key);
	const dataRequest = isSvelteKitDataRequest(event);
	const navigate = event.request.headers.get('sec-fetch-mode') === 'navigate' || dataRequest;
	if (
		!entry ||
		(navigate && !entry.navigate) ||
		(navigate && now - entry.firstAt >= BACKGROUND_CHALLENGE_GRACE_MS)
	) {
		shared.pendingChallenges.set(key, { firstAt: now, count: 1, navigate });
		return true;
	}

	const limit = dataRequest
		? BACKGROUND_CHALLENGE_DATA_GRACE_REQUESTS
		: BACKGROUND_CHALLENGE_GRACE_REQUESTS;

	if (navigate && entry.navigate && entry.count < limit) {
		entry.count += 1;
		return true;
	}

	return false;
}

function markChallengePending(event: RequestEvent, pending: boolean): void {
	if (event.locals) event.locals.appsecChallenge = pending;
}

/** Vite's dev server serves source modules and dependencies under these prefixes. */
function isViteDevAsset(pathname: string): boolean {
	return (
		pathname.startsWith('/src/') ||
		pathname.startsWith('/node_modules/') ||
		pathname.startsWith('/@vite/') ||
		pathname.startsWith('/@id/') ||
		pathname.startsWith('/@fs/')
	);
}

/** True for things the framework serves from disk rather than rendering. */
export function isStaticAsset(pathname: string): boolean {
	if (
		pathname.startsWith('/_app/') ||
		pathname.startsWith('/fonts/') ||
		isViteDevAsset(pathname)
	) {
		return true;
	}
	return /\.(?:avif|css|eot|gif|ico|jpe?g|js|map|png|svg|ttf|webmanifest|woff2?)$/i.test(pathname);
}

/** Script/style/image/font fetches are assets, never a document challenge. */
function isAssetDestination(request: Request): boolean {
	const dest = (request.headers.get('sec-fetch-dest') ?? '').toLowerCase();
	return [
		'script',
		'style',
		'image',
		'font',
		'manifest',
		'worker',
		'sharedworker',
		'audio',
		'video',
		'track'
	].includes(dest);
}

/** Decides which limit buckets a request is charged against. */
export function classifyRequest(pathname: string, method: string): LimitName[] {
	// Check the API first: a route like `/api/store/books/cover.png` is still an
	// API call, not a static asset.
	if (pathname === '/api' || pathname.startsWith('/api/')) {
		const read = method === 'GET' || method === 'HEAD';
		return ['global', read ? 'apiRead' : 'apiWrite'];
	}

	if (isStaticAsset(pathname)) return [];

	const rules: LimitName[] = ['global'];

	if (pathname === '/login' || pathname === '/register') {
		rules.push('auth');
	} else {
		rules.push('page');
	}

	return rules;
}

/** HTML page requests eligible for the invisible background challenge. */
function isBackgroundChallengeCandidate(event: RequestEvent): boolean {
	if (event.request.method !== 'GET' && event.request.method !== 'HEAD') return false;
	const path = event.url.pathname;
	if (path === '/api' || path.startsWith('/api/')) return false;
	if (path.startsWith('/crowdsec-internal/') || path === '/__crowdsec/check') return false;
	if (isSvelteKitDataRequest(event)) return true;
	if (isStaticAsset(path) || /\.[a-z0-9]{2,5}$/i.test(path)) return false;

	const dest = event.request.headers.get('sec-fetch-dest');
	if (dest && dest !== 'document') return false;
	const accept = event.request.headers.get('accept') ?? '';
	if (accept.includes('text/html') || dest === 'document') return true;
	return accept === '' || accept.includes('*/*');
}

/**
 * Resolves the address to rate-limit. Headers are only read when the app is
 * explicitly told it sits behind a trusted proxy.
 */
export function resolveClientIp(event: RequestEvent, trustProxy: boolean): string {
	if (trustProxy) {
		for (const header of ['x-real-ip', 'cf-connecting-ip']) {
			const value = event.request.headers.get(header);
			if (value && isIp(value)) return value;
		}

		const forwarded = event.request.headers.get('x-forwarded-for');
		if (forwarded) {
			for (const part of forwarded.split(',')) {
				const value = part.trim();
				if (isIp(value)) return value;
			}
		}
	}

	try {
		return event.getClientAddress();
	} catch {
		return '0.0.0.0';
	}
}

function securityLog(
	log: (line: string) => void,
	event: RequestEvent,
	ip: string,
	status: number,
	reason: string,
	extra?: string
): void {
	const ua = (event.request.headers.get('user-agent') ?? '-').replace(/[\r\n]+/g, ' ').slice(0, 200);
	const path = encodeURI(event.url.pathname).slice(0, 200);
	const suffix = extra ? ` ${extra}` : '';
	log(
		`bayt-al-hikmah-security ip=${ip} status=${status} method=${event.request.method} path=${path} reason=${reason}${suffix} ua=${ua}`
	);
}

function deny(message: string, status: number, api: boolean, retryAfter?: number): Response {
	const headers: Record<string, string> = {
		'cache-control': 'no-store',
		'content-type': api ? 'application/json' : 'text/plain; charset=utf-8'
	};
	if (retryAfter !== undefined) headers['retry-after'] = String(retryAfter);

	return new Response(api ? JSON.stringify({ message }) : message, { status, headers });
}


const preparedLogFiles = new Set<string>();

function accessLogLine(event: RequestEvent, ip: string, status: number): string {
	const now = new Date();
	const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
	const pad = (value: number) => String(value).padStart(2, '0');
	const stamp =
		`${pad(now.getUTCDate())}/${months[now.getUTCMonth()]}/${now.getUTCFullYear()}:` +
		`${pad(now.getUTCHours())}:${pad(now.getUTCMinutes())}:${pad(now.getUTCSeconds())} +0000`;
	const clean = (value: string) => value.replace(/[\r\n"]/g, ' ').slice(0, 400);
	const uri = clean(`${event.url.pathname}${event.url.search}`);
	const method = clean(event.request.method);
	const referer = clean(event.request.headers.get('referer') ?? '-');
	const ua = clean(event.request.headers.get('user-agent') ?? '-');
	return `${ip} - - [${stamp}] "${method} ${uri} HTTP/1.1" ${status} 0 "${referer}" "${ua}"\n`;
}

function appendAccessLog(file: string, line: string): void {
	void (async () => {
		if (!preparedLogFiles.has(file)) {
			await mkdir(dirname(file), { recursive: true });
			preparedLogFiles.add(file);
		}
		await appendFile(file, line, 'utf8');
	})().catch(() => {});
}

/** Builds the SvelteKit `handle` hook that enforces the local decisions and limits. */
export function createSecurityHandle(options: SecurityOptions): Handle {
	const log = options.log ?? ((line) => console.warn(line));
	const shared = state();
	const limits = { ...DEFAULT_LIMITS, ...options.limits } as Record<LimitName, LimitRule>;

	if (options.enabled && options.crowdsec && !shared.bouncer) {
		shared.bouncer = new CrowdSecBouncer({ ...options.crowdsec, log });
		shared.bouncer.start();
	}

	return async ({ event, resolve }) => {
		if (!options.enabled) return resolve(event);

		const api = event.url.pathname === '/api' || event.url.pathname.startsWith('/api/');
		const ip = resolveClientIp(event, options.trustProxy);
		const writeAccess = (status: number) => {
			if (options.accessLog) appendAccessLog(options.accessLog, accessLogLine(event, ip, status));
		};

		if (shared.bouncer?.isBlocked(ip)) {
			securityLog(log, event, ip, 403, 'crowdsec');
			writeAccess(403);
			return deny('Forbidden.', 403, api);
		}

		if (
			options.ipguard &&
			isSensitiveRequest(event.url.pathname, event.request.method) &&
			!isIpGuardExempt(event.url.pathname)
		) {
			const decision = await evaluateIpGuard(event, { ...options.ipguard, log });
			if (!decision.allowed) {
				const detail = decision.verdict
					? `ip=${decision.verdict.ip ?? ip} reasons=${decision.verdict.reasons?.join(',') || '-'}`
					: `error=${decision.error ?? 'unavailable'}`;
				securityLog(log, event, ip, 403, 'ipguard', detail);
				writeAccess(403);
				return deny('Forbidden.', 403, api);
			}
		}

		for (const name of classifyRequest(event.url.pathname, event.request.method)) {
			const result = shared.limiter.consume(`${name}:${ipKey(ip)}`, limits[name]);
			if (result.allowed) continue;

			securityLog(log, event, ip, 429, 'rate_limit', `limit=${name}`);
			writeAccess(429);
			return deny('Too many requests.', 429, api, result.retryAfterSeconds);
		}

		if (options.appsec && !isStaticAsset(event.url.pathname) && !isAssetDestination(event.request)) {
			const candidate = isBackgroundChallengeCandidate(event);
			const decision = await evaluateAppSec(event, ip, { ...options.appsec, log });
			if (decision.response) {
				// A stale/expired cookie makes AppSec challenge a normal page request.
				// Don't interrupt the visitor: let the page load and re-solve the
				// challenge in the hidden iframe while the grace window lasts.
				if (decision.action === 'challenge' && candidate) {
					markChallengePending(event, true);
					if (allowBackgroundChallenge(event, ipKey(ip), Date.now())) {
						// fall through to render the page
					} else {
						writeAccess(decision.response.status);
						return decision.response;
					}
				} else {
					if (decision.action === 'block') {
						securityLog(log, event, ip, decision.response.status, 'appsec');
					}
					writeAccess(decision.response.status);
					return decision.response;
				}
			} else {
				const key = ipKey(ip);
				if (hasChallengeCookie(event.request)) {
					state().pendingChallenges.delete(key);
					markChallengePending(event, false);
				} else if (candidate) {
					// No valid challenge cookie yet: let the page load and solve the
					// challenge in a hidden iframe. Real navigations get a generous
					// grace window; scripts that ignore the iframe hit the fallback.
					markChallengePending(event, true);
					if (!allowBackgroundChallenge(event, key, Date.now())) {
						const forced = await evaluateAppSec(
							event,
							ip,
							{ ...options.appsec, log },
							{ pathOverride: '/__crowdsec/check' }
						);
						if (forced.response) {
							if (forced.action === 'block') {
								securityLog(log, event, ip, forced.response.status, 'appsec');
							}
							writeAccess(forced.response.status);
							return forced.response;
						}
					}
				}
			}
		}

		const response = await resolve(event);
		writeAccess(response.status);
		return response;
	};
}

/** Test helper: clears the shared buckets. */
export function resetSecurityState(): void {
	state().limiter.reset();
	state().bouncer?.stop();
	state().bouncer = undefined;
	state().pendingChallenges.clear();
}
