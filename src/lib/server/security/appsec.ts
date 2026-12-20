import type { RequestEvent } from '@sveltejs/kit';

export interface AppSecConfig {
	/** Base URL of the CrowdSec AppSec component, e.g. `http://127.0.0.1:17422`. */
	url: string;
	/** Bouncer API key sent as `X-Crowdsec-Appsec-Api-Key`. */
	apiKey: string;
	timeoutMs?: number;
	/** Max request body forwarded for WAF inspection (default 1 MiB). */
	maxBodyBytes?: number;
	/** Allow the request when AppSec is unreachable or errors (default true). */
	failOpen?: boolean;
	fetchImpl?: typeof fetch;
	log?: (line: string) => void;
}

export interface AppSecDecision {
	/** Response to send to the browser immediately (challenge/block), or null to continue. */
	response: Response | null;
	action: 'allow' | 'challenge' | 'block' | 'error';
	error?: string;
}

const DEFAULT_MAX_BODY_BYTES = 1024 * 1024;
const INTERNAL_PREFIX = '/crowdsec-internal/challenge/';

export function isInternalChallengePath(pathname: string): boolean {
	return pathname.startsWith(INTERNAL_PREFIX);
}

function isApiPath(pathname: string): boolean {
	return pathname === '/api' || pathname.startsWith('/api/');
}

function denyResponse(event: RequestEvent, status: number): Response {
	const api = isApiPath(event.url.pathname);
	return new Response(api ? JSON.stringify({ message: 'Forbidden.' }) : 'Forbidden.', {
		status,
		headers: {
			'cache-control': 'no-store',
			'content-type': api
				? 'application/json; charset=utf-8'
				: 'text/plain; charset=utf-8'
		}
	});
}

function notFoundResponse(): Response {
	return new Response('Not Found', {
		status: 404,
		headers: { 'cache-control': 'no-store', 'content-type': 'text/plain; charset=utf-8' }
	});
}

/**
 * Builds the browser response from a CrowdSec AppSec `challenge` envelope:
 * status, headers (replacing duplicates), body and each Set-Cookie separately.
 */
export function challengeResponse(envelope: Record<string, unknown>): Response | null {
	if (envelope.action !== 'challenge') return null;
	const body = typeof envelope.user_body_content === 'string' ? envelope.user_body_content : '';
	if (body === '') return null;

	const rawStatus = Number(envelope.http_status ?? 200);
	const status =
		Number.isInteger(rawStatus) && rawStatus >= 100 && rawStatus <= 599 ? rawStatus : 200;

	const headers = new Headers();
	const userHeaders = envelope.user_headers;
	if (userHeaders && typeof userHeaders === 'object' && !Array.isArray(userHeaders)) {
		for (const [name, rawValue] of Object.entries(userHeaders as Record<string, unknown>)) {
			const values = Array.isArray(rawValue) ? rawValue : [rawValue];
			for (const value of values) {
				if (typeof value === 'string') headers.append(name, value);
			}
		}
	}
	const cookies = envelope.user_cookies;
	if (Array.isArray(cookies)) {
		for (const cookie of cookies) {
			if (typeof cookie === 'string' && cookie !== '') headers.append('set-cookie', cookie);
		}
	}

	return new Response(body, { status, headers });
}

/**
 * Forwards the request to the CrowdSec AppSec component following the bouncer
 * protocol (WAF inspection + bot-detection challenge). Internal challenge paths
 * are always handled by AppSec and never reach the origin.
 */
export async function evaluateAppSec(
	event: RequestEvent,
	clientIp: string,
	config: AppSecConfig
): Promise<AppSecDecision> {
	const base = config.url.replace(/\/$/, '');
	if (!base || !config.apiKey) return { response: null, action: 'allow' };

	const request = event.request;
	const method = request.method.toUpperCase();
	const pathname = event.url.pathname;
	const internal = isInternalChallengePath(pathname);
	const target = internal ? `${base}${pathname}${event.url.search}` : `${base}/`;
	const hasBodyMethod = !['GET', 'HEAD', 'OPTIONS'].includes(method);
	const maxBody = config.maxBodyBytes ?? DEFAULT_MAX_BODY_BYTES;

	let body: ArrayBuffer | undefined;
	if (hasBodyMethod) {
		const declared = Number(request.headers.get('content-length') ?? '');
		const allowedByLength = !Number.isFinite(declared) || declared <= maxBody;
		if (internal || allowedByLength) {
			try {
				body = await request.clone().arrayBuffer();
			} catch {
				body = undefined;
			}
			if (body && !internal && body.byteLength > maxBody) body = undefined;
		}
	}

	const headers = new Headers();
	request.headers.forEach((value, key) => {
		const lower = key.toLowerCase();
		if (
			lower === 'host' ||
			lower === 'content-length' ||
			lower === 'connection' ||
			lower === 'transfer-encoding' ||
			lower === 'accept-encoding' ||
			lower.startsWith('x-crowdsec-appsec-')
		) {
			return;
		}
		headers.set(key, value);
	});

	headers.set('x-crowdsec-appsec-ip', clientIp);
	headers.set('x-crowdsec-appsec-uri', `${pathname}${event.url.search}`);
	headers.set('x-crowdsec-appsec-host', request.headers.get('host') ?? event.url.host);
	headers.set('x-crowdsec-appsec-verb', method);
	headers.set('x-crowdsec-appsec-api-key', config.apiKey);
	headers.set('x-crowdsec-appsec-user-agent', request.headers.get('user-agent') ?? '');
	headers.set('x-crowdsec-appsec-http-version', '11');

	const fetchImpl = config.fetchImpl ?? fetch;
	let response: Response;
	try {
		const init: RequestInit & { duplex?: string } = {
			method: hasBodyMethod ? 'POST' : 'GET',
			headers,
			signal: AbortSignal.timeout(config.timeoutMs ?? 2500)
		};
		if (body && body.byteLength > 0) init.body = body;
		response = await fetchImpl(target, init);
	} catch (error) {
		const message = error instanceof Error ? error.message : String(error);
		config.log?.(`kitabok-security appsec unavailable: ${message}`);
		if (config.failOpen ?? true) return { response: null, action: 'error', error: message };
		return {
			response: internal ? notFoundResponse() : denyResponse(event, 403),
			action: 'error',
			error: message
		};
	}

	if (response.status === 200) return { response: null, action: 'allow' };

	if (response.status === 403) {
		let envelope: unknown;
		try {
			envelope = await response.json();
		} catch {
			envelope = null;
		}

		if (envelope && typeof envelope === 'object') {
			const record = envelope as Record<string, unknown>;
			if (record.action === 'challenge') {
				const relayed = challengeResponse(record);
				if (relayed) return { response: relayed, action: 'challenge' };
			}
		}

		return {
			response: internal ? notFoundResponse() : denyResponse(event, 403),
			action: 'block'
		};
	}

	const message = `HTTP ${response.status}`;
	config.log?.(`kitabok-security appsec returned ${message}`);
	if (config.failOpen ?? true) return { response: null, action: 'error', error: message };
	return {
		response: internal ? notFoundResponse() : denyResponse(event, 403),
		action: 'error',
		error: message
	};
}
