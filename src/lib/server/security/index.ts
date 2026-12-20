import { appendFile, mkdir } from 'node:fs/promises';
import { dirname } from 'node:path';
import type { RequestEvent } from '@sveltejs/kit';
import type { Handle } from '@sveltejs/kit/hooks';
import { evaluateAppSec, type AppSecConfig } from './appsec';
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

interface SecurityState {
	limiter: TokenBucketLimiter;
	bouncer: CrowdSecBouncer | undefined;
}

// Kept on globalThis so Vite's dev reload doesn't stack pollers and buckets.
const globalState = globalThis as unknown as { __kitabokSecurity?: SecurityState };

function state(): SecurityState {
	globalState.__kitabokSecurity ??= { limiter: new TokenBucketLimiter(), bouncer: undefined };
	return globalState.__kitabokSecurity;
}

/** True for things the framework serves from disk rather than rendering. */
export function isStaticAsset(pathname: string): boolean {
	if (pathname.startsWith('/_app/') || pathname.startsWith('/fonts/')) return true;
	return /\.(?:avif|css|eot|gif|ico|jpe?g|js|map|png|svg|ttf|webmanifest|woff2?)$/i.test(pathname);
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
		`kitabok-security ip=${ip} status=${status} method=${event.request.method} path=${path} reason=${reason}${suffix} ua=${ua}`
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

		if (options.appsec) {
			const decision = await evaluateAppSec(event, ip, { ...options.appsec, log });
			if (decision.response) {
				if (decision.action === 'block') {
					securityLog(log, event, ip, decision.response.status, 'appsec');
				}
				writeAccess(decision.response.status);
				return decision.response;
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
}
