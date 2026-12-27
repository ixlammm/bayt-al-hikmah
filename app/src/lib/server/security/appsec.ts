import type { RequestEvent } from '@sveltejs/kit';
import { t } from '#lib/i18n';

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

/** True when the request carries a non-empty CrowdSec challenge cookie. */
export function hasChallengeCookie(request: Request): boolean {
	const header = request.headers.get('cookie');
	if (!header) return false;
	return header.split(';').some((part) => {
		const trimmed = part.trim();
		const equals = trimmed.indexOf('=');
		return equals !== -1 && trimmed.slice(0, equals) === '__crowdsec_challenge' && trimmed.slice(equals + 1).length > 0;
	});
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

function escapeHtml(value: string): string {
	return value
		.replace(/&/g, '&amp;')
		.replace(/</g, '&lt;')
		.replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;')
		.replace(/'/g, '&#39;');
}

function jsString(value: string): string {
	return JSON.stringify(value).replace(/</g, '\\u003c');
}

/**
 * Replaces CrowdSec's visible challenge UI with the store's own loading screen
 * while keeping the challenge scripts intact. Visitors only see a brief
 * branded loader; on success the original page is reloaded automatically.
 */
export function brandedChallengeBody(body: string): string {
	if (
		!/<body\b[^>]*>/i.test(body) ||
		!body.includes('crowdsec-challenge-status') ||
		!body.includes('<script')
	) {
		return body;
	}

	const brand = escapeHtml(t('brand'));
	const loading = escapeHtml(t('loader.loading'));
	const retry = escapeHtml(t('loader.retry'));
	const retryLabel = jsString(t('loader.retry'));
	const errorLabel = jsString(t('loader.error'));

	const loader = `<div id="bayt-al-hikmah-loader" role="status" aria-live="polite">
			<div class="bayt-al-hikmah-loader-brand">
				<svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/></svg>
				<span>${brand}</span>
			</div>
			<span class="bayt-al-hikmah-loader-spinner" aria-hidden="true"></span>
			<p id="bayt-al-hikmah-loader-status">${loading}</p>
			<button id="bayt-al-hikmah-loader-retry" type="button" hidden>${retry}</button>
		</div>
		<script>
			(function () {
				var loader = document.getElementById('bayt-al-hikmah-loader');
				var status = document.getElementById('bayt-al-hikmah-loader-status');
				var retry = document.getElementById('bayt-al-hikmah-loader-retry');
				if (!loader || !status) return;
				var reloaded = false;
				var errorText = ${errorLabel};
				function setStatus(value) {
					var s = String(value || '').toLowerCase();
					if (s === 'ok' || s === 'success') {
						if (reloaded) return;
						reloaded = true;
						setTimeout(function () { window.location.reload(); }, 250);
						return;
					}
					if (s === 'fail' || s === 'failed' || s === 'error' || s === 'rejected') {
						loader.classList.add('is-error');
						status.textContent = errorText;
						if (retry) retry.hidden = false;
					}
				}
				window.addEventListener('crowdsec-challenge-status', function (event) {
					setStatus(event && event.detail && event.detail.status);
				});
				if (retry) {
					retry.textContent = ${retryLabel};
					retry.addEventListener('click', function () { window.location.reload(); });
				}
				setStatus(window.__crowdsecChallengeStatus);
			})();
		</script>`;

	const styles = `<style>
			@font-face { font-family: 'Droid Arabic Kufi'; src: url('/fonts/DroidArabicKufi-Regular.ttf') format('truetype'); font-weight: 400; font-display: swap; }
			@font-face { font-family: 'Droid Arabic Kufi'; src: url('/fonts/DroidArabicKufi-Bold.ttf') format('truetype'); font-weight: 700; font-display: swap; }
			html, body { height: 100%; width: 100%; margin: 0; background: #f7fbfb !important; color: #0d2b30; }
			body { display: flex !important; align-items: center !important; justify-content: center !important; min-height: 100vh; font-family: 'Droid Arabic Kufi', ui-sans-serif, system-ui, sans-serif !important; }
			#bayt-al-hikmah-loader { display: flex; flex-direction: column; align-items: center; gap: 18px; padding: 32px 24px; text-align: center; }
			.bayt-al-hikmah-loader-brand { display: flex; align-items: center; gap: 10px; color: #0a3f47; font-size: 28px; font-weight: 700; line-height: 1; }
			.bayt-al-hikmah-loader-spinner { width: 26px; height: 26px; border-radius: 50%; border: 2px solid #d8e9eb; border-top-color: #0e6f7c; animation: bayt-al-hikmah-loader-spin 0.9s linear infinite; }
			#bayt-al-hikmah-loader p { margin: 0; color: #0e6f7c; font-size: 14px; }
			#bayt-al-hikmah-loader button { appearance: none; border: 0; border-radius: 4px; background: #0e6f7c; color: #fff; padding: 9px 22px; font: inherit; font-size: 14px; cursor: pointer; }
			#bayt-al-hikmah-loader button[hidden] { display: none; }
			#bayt-al-hikmah-loader button:hover { background: #0b5a66; }
			#bayt-al-hikmah-loader.is-error .bayt-al-hikmah-loader-spinner { animation: none; border-color: #d8e9eb; }
			@keyframes bayt-al-hikmah-loader-spin { to { transform: rotate(360deg); } }
		</style>`;

	let output = body
		.replace(/<html\b[^>]*>/i, '<html lang="ar" dir="rtl">')
		.replace(/<title\b[^>]*>[\s\S]*?<\/title>/i, `<title>${brand}</title>`)
		.replace(/<\/head>/i, `${styles}\n</head>`);

	output = output.replace(
		/(<body\b[^>]*>)[\s\S]*?(<script\b)/i,
		(_match, openBody: string, firstScript: string) => `${openBody}\n${loader}\n${firstScript}`
	);

	return output;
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

	const isHtml = (headers.get('content-type') ?? '').toLowerCase().includes('text/html');
	return new Response(isHtml ? brandedChallengeBody(body) : body, { status, headers });
}

/**
 * Forwards the request to the CrowdSec AppSec component following the bouncer
 * protocol (WAF inspection + bot-detection challenge). Internal challenge paths
 * are always handled by AppSec and never reach the origin.
 */
export async function evaluateAppSec(
	event: RequestEvent,
	clientIp: string,
	config: AppSecConfig,
	options: { pathOverride?: string } = {}
): Promise<AppSecDecision> {
	const base = config.url.replace(/\/$/, '');
	if (!base || !config.apiKey) return { response: null, action: 'allow' };

	const request = event.request;
	const method = request.method.toUpperCase();
	const pathname = options.pathOverride ?? event.url.pathname;
	const search = options.pathOverride ? '' : event.url.search;
	const internal = isInternalChallengePath(pathname);
	const target = internal ? `${base}${pathname}${search}` : `${base}/`;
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
	headers.set('x-crowdsec-appsec-uri', `${pathname}${search}`);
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
		config.log?.(`bayt-al-hikmah-security appsec unavailable: ${message}`);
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
	config.log?.(`bayt-al-hikmah-security appsec returned ${message}`);
	if (config.failOpen ?? true) return { response: null, action: 'error', error: message };
	return {
		response: internal ? notFoundResponse() : denyResponse(event, 403),
		action: 'error',
		error: message
	};
}
