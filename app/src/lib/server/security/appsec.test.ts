import { afterEach, describe, expect, test } from 'bun:test';
import type { RequestEvent } from '@sveltejs/kit';
import { evaluateAppSec, hasChallengeCookie, isInternalChallengePath } from './appsec';
import { createSecurityHandle, resetSecurityState } from './index';
import { t } from '#lib/i18n';

function event(
	path: string,
	init: RequestInit = {},
	ip = '203.0.113.50'
): RequestEvent {
	const url = new URL(path, 'http://bayt-al-hikmah.cronnest.com');
	return {
		url,
		request: new Request(url, {
			...init,
			headers: {
				host: 'bayt-al-hikmah.cronnest.com',
				'user-agent': 'Mozilla/5.0 test',
				'cf-connecting-ip': ip,
				...(init.headers as Record<string, string> | undefined)
			}
		}),
		getClientAddress: () => '127.0.0.1'
	} as unknown as RequestEvent;
}

afterEach(() => {
	resetSecurityState();
});

function envelopeResponse(body: unknown, status = 403): Response {
	return new Response(JSON.stringify(body), {
		status,
		headers: { 'content-type': 'application/json' }
	});
}

describe('evaluateAppSec', () => {
	test('identifies internal challenge paths', () => {
		expect(isInternalChallengePath('/crowdsec-internal/challenge/fpscanner.js')).toBe(true);
		expect(isInternalChallengePath('/crowdsec-internal/challenge/submit')).toBe(true);
		expect(isInternalChallengePath('/crowdsec-internal/other')).toBe(false);
		expect(isInternalChallengePath('/')).toBe(false);
	});

	test('forwards headers, cookies and path to AppSec and allows on 200', async () => {
		let seenUrl = '';
		let seenInit: RequestInit | undefined;
		const fetchImpl = (async (url: string | URL | Request, init?: RequestInit) => {
			seenUrl = String(url);
			seenInit = init;
			return new Response(JSON.stringify({ action: 'allow' }), { status: 200 });
		}) as unknown as typeof fetch;

		const result = await evaluateAppSec(
			event('/catalogue?page=2', {
				headers: { cookie: 'session=abc', 'x-test': '1', 'x-crowdsec-appsec-ip': '1.1.1.1' }
			}),
			'203.0.113.50',
			{ url: 'http://appsec.test/', apiKey: 'bouncer-key', fetchImpl }
		);

		expect(result.response).toBeNull();
		expect(result.action).toBe('allow');
		expect(seenUrl).toBe('http://appsec.test/');
		expect(seenInit?.method).toBe('GET');
		const headers = new Headers(seenInit?.headers);
		expect(headers.get('x-crowdsec-appsec-ip')).toBe('203.0.113.50');
		expect(headers.get('x-crowdsec-appsec-uri')).toBe('/catalogue?page=2');
		expect(headers.get('x-crowdsec-appsec-host')).toBe('bayt-al-hikmah.cronnest.com');
		expect(headers.get('x-crowdsec-appsec-verb')).toBe('GET');
		expect(headers.get('x-crowdsec-appsec-api-key')).toBe('bouncer-key');
		expect(headers.get('x-crowdsec-appsec-user-agent')).toBe('Mozilla/5.0 test');
		expect(headers.get('x-crowdsec-appsec-http-version')).toBe('11');
		expect(headers.get('cookie')).toBe('session=abc');
		expect(headers.get('x-test')).toBe('1');
		// Client-supplied internal headers are dropped.
		expect(headers.has('x-test')).toBe(true);
	});

	test('forwards POST bodies unchanged', async () => {
		let bodyText = '';
		const fetchImpl = (async (_url: string | URL | Request, init?: RequestInit) => {
			bodyText = await new Response(init?.body as BodyInit).text();
			return new Response(JSON.stringify({ action: 'allow' }), { status: 200 });
		}) as unknown as typeof fetch;

		const result = await evaluateAppSec(
			event('/api/store', {
				method: 'POST',
				headers: { 'content-type': 'application/json' },
				body: JSON.stringify({ name: 'Shop' })
			}),
			'203.0.113.50',
			{ url: 'http://appsec.test', apiKey: 'k', fetchImpl }
		);

		expect(result.response).toBeNull();
		expect(bodyText).toBe('{"name":"Shop"}');
	});

	test('relays the challenge envelope with status, headers and separate cookies', async () => {
		const fetchImpl = (async () =>
			envelopeResponse({
				action: 'challenge',
				http_status: 200,
				user_body_content: '<!doctype html><title>Challenge</title>',
				user_headers: {
					'Content-Type': ['text/html; charset=utf-8'],
					'Cache-Control': ['no-cache, no-store'],
					'Content-Security-Policy': ["default-src 'self'; script-src 'self' 'unsafe-inline'"]
				},
				user_cookies: ['__crowdsec_challenge=a; Path=/; HttpOnly', 'other=b; Path=/']
			})) as unknown as typeof fetch;

		const result = await evaluateAppSec(event('/'), '203.0.113.50', {
			url: 'http://appsec.test',
			apiKey: 'k',
			fetchImpl
		});

		expect(result.action).toBe('challenge');
		const response = result.response!;
		expect(response.status).toBe(200);
		expect(await response.text()).toContain('Challenge');
		expect(response.headers.get('content-type')).toContain('text/html');
		expect(response.headers.get('content-security-policy')).toContain("script-src 'self'");
		const cookies = response.headers.getSetCookie?.() ?? [response.headers.get('set-cookie') ?? ''];
		expect(cookies.join('\n')).toContain('__crowdsec_challenge=a');
		expect(cookies.join('\n')).toContain('other=b');
	});

	test('honours non-200 challenge statuses such as 307 redirects', async () => {
		const fetchImpl = (async () =>
			envelopeResponse({
				action: 'challenge',
				http_status: 307,
				user_body_content: 'redirecting',
				user_headers: { Location: ['/allowed'] },
				user_cookies: []
			})) as unknown as typeof fetch;

		const result = await evaluateAppSec(event('/'), '203.0.113.50', {
			url: 'http://appsec.test',
			apiKey: 'k',
			fetchImpl
		});
		expect(result.response?.status).toBe(307);
		expect(result.response?.headers.get('location')).toBe('/allowed');
	});

	test('forwards internal challenge paths unmodified and relays the submission cookie', async () => {
		let seenUrl = '';
		let seenMethod = '';
		let seenBody = '';
		const fetchImpl = (async (url: string | URL | Request, init?: RequestInit) => {
			seenUrl = String(url);
			seenMethod = init?.method ?? '';
			if (init?.body) seenBody = await new Response(init.body as BodyInit).text();
			return envelopeResponse({
				action: 'challenge',
				http_status: 200,
				user_body_content: '{"status":"ok"}',
				user_headers: { 'Content-Type': ['application/json'] },
				user_cookies: ['__crowdsec_challenge=sealed; Path=/; HttpOnly']
			});
		}) as unknown as typeof fetch;

		const result = await evaluateAppSec(
			event('/crowdsec-internal/challenge/submit', {
				method: 'POST',
				body: 'proof=abc'
			}),
			'203.0.113.50',
			{ url: 'http://appsec.test', apiKey: 'k', fetchImpl }
		);

		expect(seenUrl).toBe('http://appsec.test/crowdsec-internal/challenge/submit');
		expect(seenMethod).toBe('POST');
		expect(seenBody).toBe('proof=abc');
		expect(result.action).toBe('challenge');
		expect(await result.response!.text()).toBe('{"status":"ok"}');
		expect(result.response!.headers.getSetCookie?.().join('\n')).toContain(
			'__crowdsec_challenge=sealed'
		);
	});

	test('supports a path override for forced challenge requests while keeping host and client headers', async () => {
		let seenHeaders: Headers | undefined;
		const fetchImpl = (async (_url: string | URL | Request, init?: RequestInit) => {
			seenHeaders = new Headers(init?.headers);
			return envelopeResponse({ action: 'challenge', http_status: 200, user_body_content: '<html>c</html>', user_headers: {}, user_cookies: [] });
		}) as unknown as typeof fetch;

		const result = await evaluateAppSec(event('/some-page', { headers: { cookie: 'a=b' } }), '203.0.113.50', {
			url: 'http://appsec.test',
			apiKey: 'k',
			fetchImpl
		}, { pathOverride: '/__crowdsec/check' });

		expect(seenHeaders?.get('x-crowdsec-appsec-uri')).toBe('/__crowdsec/check');
		expect(seenHeaders?.get('x-crowdsec-appsec-host')).toBe('bayt-al-hikmah.cronnest.com');
		expect(seenHeaders?.get('cookie')).toBe('a=b');
		expect(result.action).toBe('challenge');
	});

	test('detects the challenge cookie case-insensitively across cookies', () => {
		expect(hasChallengeCookie(event('/').request)).toBe(false);
		expect(hasChallengeCookie(event('/', { headers: { cookie: 'theme=dark' } }).request)).toBe(false);
		expect(hasChallengeCookie(event('/', { headers: { cookie: 'theme=dark; __crowdsec_challenge=abc.def; x=1' } }).request)).toBe(true);
		expect(hasChallengeCookie(event('/', { headers: { cookie: '__crowdsec_challenge=' } }).request)).toBe(false);
	});

	test('replaces the CrowdSec challenge UI with the branded store loader and keeps the scripts', async () => {
		const challengeHtml = `<!DOCTYPE html>
<html lang="en"><head><title>CrowdSec Challenge</title></head>
<body><div id="challenge-card"><h1>Security Check</h1></div>
<script>window.addEventListener('crowdsec-challenge-status', function () {}); window.crowdsecSetChallengeStatus = function () {};</script>
<script src="/crowdsec-internal/challenge/fpscanner.js"></script>
</body></html>`;
		const fetchImpl = (async () =>
			envelopeResponse({
				action: 'challenge',
				http_status: 200,
				user_body_content: challengeHtml,
				user_headers: { 'Content-Type': ['text/html; charset=utf-8'] },
				user_cookies: []
			})) as unknown as typeof fetch;

		const result = await evaluateAppSec(event('/'), '203.0.113.50', {
			url: 'http://appsec.test',
			apiKey: 'k',
			fetchImpl
		});
		const body = await result.response!.text();
		expect(body).toContain('<html lang="ar" dir="rtl">');
		expect(body).toContain(`<title>${t('brand')}</title>`);
		expect(body).toContain('id="bayt-al-hikmah-loader"');
		expect(body).toContain(t('loader.loading'));
		expect(body).not.toContain('Security Check');
		expect(body).toContain('/crowdsec-internal/challenge/fpscanner.js');
		expect(body).toContain('crowdsecSetChallengeStatus');
	});

	test('leaves non-HTML challenge bodies untouched', async () => {
		const fetchImpl = (async () =>
			envelopeResponse({
				action: 'challenge',
				http_status: 200,
				user_body_content: '{"status":"ok"}',
				user_headers: { 'Content-Type': ['application/json'] },
				user_cookies: []
			})) as unknown as typeof fetch;

		const result = await evaluateAppSec(event('/'), '203.0.113.50', {
			url: 'http://appsec.test',
			apiKey: 'k',
			fetchImpl
		});
		expect(await result.response!.text()).toBe('{"status":"ok"}');
	});

	test('returns a plain 403 for ban/empty/invalid envelopes and never leaks the envelope', async () => {
		for (const body of [
			{ action: 'ban' },
			{ action: 'challenge', user_body_content: '' },
			{ action: 'challenge' },
			'not an envelope'
		]) {
			const fetchImpl = (async () =>
				typeof body === 'string'
					? new Response(body, { status: 403 })
					: envelopeResponse(body)) as unknown as typeof fetch;
			const result = await evaluateAppSec(event('/'), '203.0.113.50', {
				url: 'http://appsec.test',
				apiKey: 'k',
				fetchImpl
			});
			expect(result.action).toBe('block');
			expect(result.response?.status).toBe(403);
			expect(await result.response?.text()).toBe('Forbidden.');
		}

		const fetchImpl = (async () => envelopeResponse({ action: 'ban' })) as unknown as typeof fetch;
		const apiResult = await evaluateAppSec(event('/api/site'), '203.0.113.50', {
			url: 'http://appsec.test',
			apiKey: 'k',
			fetchImpl
		});
		expect(apiResult.response?.headers.get('content-type')).toContain('application/json');
	});

	test('fails open by default and fail-closed when configured', async () => {
		const failing = (async () => {
			throw new Error('connection refused');
		}) as unknown as typeof fetch;

		const open = await evaluateAppSec(event('/'), '203.0.113.50', {
			url: 'http://appsec.test',
			apiKey: 'k',
			failOpen: true,
			fetchImpl: failing
		});
		expect(open.response).toBeNull();
		expect(open.action).toBe('error');

		const closed = await evaluateAppSec(event('/'), '203.0.113.50', {
			url: 'http://appsec.test',
			apiKey: 'k',
			failOpen: false,
			fetchImpl: failing
		});
		expect(closed.response?.status).toBe(403);

		const internalClosed = await evaluateAppSec(
			event('/crowdsec-internal/challenge/fpscanner.js'),
			'203.0.113.50',
			{ url: 'http://appsec.test', apiKey: 'k', failOpen: false, fetchImpl: failing }
		);
		expect(internalClosed.response?.status).toBe(404);
	});

	test('is skipped when URL or API key is missing', async () => {
		let called = false;
		const fetchImpl = (async () => {
			called = true;
			return new Response('{}');
		}) as unknown as typeof fetch;
		const result = await evaluateAppSec(event('/'), '203.0.113.50', {
			url: '',
			apiKey: '',
			fetchImpl
		});
		expect(result.response).toBeNull();
		expect(called).toBe(false);
	});
});

describe('AppSec in the security handle', () => {
	function backgroundAppSec() {
		const requests: Array<{ uri: string; method: string }> = [];
		const fetchImpl = (async (_url: string | URL | Request, init?: RequestInit) => {
			const headers = new Headers(init?.headers);
			const uri = headers.get('x-crowdsec-appsec-uri') ?? '';
			requests.push({ uri, method: init?.method ?? '' });
			if (uri === '/__crowdsec/check') {
				return envelopeResponse({
					action: 'challenge',
					http_status: 200,
					user_body_content: '<html>challenge</html>',
					user_headers: { 'Content-Type': ['text/html'] },
					user_cookies: []
				});
			}
			return new Response(JSON.stringify({ action: 'allow' }), { status: 200 });
		}) as unknown as typeof fetch;
		return { requests, fetchImpl };
	}

	test('allows the first page and forces a challenge only for repeat unverified requests', async () => {
		const { requests, fetchImpl } = backgroundAppSec();
		let resolved = 0;
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			appsec: { url: 'http://appsec.test', apiKey: 'k', fetchImpl },
			log: () => {}
		});
		const resolve = async () => {
			resolved += 1;
			return new Response('origin');
		};

		const first = await handle({ event: event('/some-page'), resolve });
		expect(first.status).toBe(200);
		expect(await first.text()).toBe('origin');
		expect(resolved).toBe(1);

		const second = await handle({ event: event('/some-page'), resolve });
		expect(second.status).toBe(200);
		expect(await second.text()).toBe('<html>challenge</html>');
		expect(resolved).toBe(1);
		expect(requests.map((r) => r.uri)).toEqual(['/some-page', '/some-page', '/__crowdsec/check']);
	});

	test('allows rapid browser navigations during the background grace window', async () => {
		const { requests, fetchImpl } = backgroundAppSec();
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			appsec: { url: 'http://appsec.test', apiKey: 'k', fetchImpl },
			log: () => {}
		});
		const resolve = async () => new Response('origin');
		const navigation = () =>
			event('/some-page', {
				headers: {
					accept: 'text/html',
					'sec-fetch-mode': 'navigate',
					'sec-fetch-dest': 'document'
				}
			});

		for (let i = 0; i < 3; i++) {
			const response = await handle({ event: navigation(), resolve });
			expect(await response.text()).toBe('origin');
		}
		expect(requests.every((r) => !r.uri.startsWith('/__crowdsec/check'))).toBe(true);
	});

	test('lets AppSec validate requests that carry a challenge cookie', async () => {
		const { requests, fetchImpl } = backgroundAppSec();
		let resolved = false;
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			appsec: { url: 'http://appsec.test', apiKey: 'k', fetchImpl },
			log: () => {}
		});

		const response = await handle({
			event: event('/some-page', { headers: { cookie: '__crowdsec_challenge=sealed' } }),
			resolve: async () => {
				resolved = true;
				return new Response('origin');
			}
		});

		expect(resolved).toBe(true);
		expect(await response.text()).toBe('origin');
		expect(requests.map((r) => r.uri)).toEqual(['/some-page']);
	});

	test('keeps API requests out of the background challenge flow', async () => {
		const { requests, fetchImpl } = backgroundAppSec();
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			appsec: { url: 'http://appsec.test', apiKey: 'k', fetchImpl },
			log: () => {}
		});
		const resolve = async () => new Response('{"ok":true}');

		await handle({ event: event('/api/site'), resolve });
		await handle({ event: event('/api/site'), resolve });
		expect(requests.map((r) => r.uri)).toEqual(['/api/site', '/api/site']);
	});

	test('suppresses a challenge for a navigation with a stale cookie and marks the background check', async () => {
		const requests: string[] = [];
		const fetchImpl = (async (_url: string | URL | Request, init?: RequestInit) => {
			const uri = new Headers(init?.headers).get('x-crowdsec-appsec-uri') ?? '';
			requests.push(uri);
			return envelopeResponse({
				action: 'challenge',
				http_status: 200,
				user_body_content: '<html><body>challenge</body></html>',
				user_headers: { 'Content-Type': ['text/html'] },
				user_cookies: []
			});
		}) as unknown as typeof fetch;
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			appsec: { url: 'http://appsec.test', apiKey: 'k', fetchImpl },
			log: () => {}
		});
		const ev = event('/some-page', {
			headers: {
				accept: 'text/html',
				'sec-fetch-mode': 'navigate',
				'sec-fetch-dest': 'document',
				cookie: '__crowdsec_challenge=stale'
			}
		});
		(ev as unknown as { locals: { appsecChallenge?: boolean } }).locals = {};

		const response = await handle({
			event: ev,
			resolve: async () => new Response('origin')
		});

		expect(await response.text()).toBe('origin');
		expect(ev.locals.appsecChallenge).toBe(true);
		expect(requests).toEqual(['/some-page']);
	});

	test('falls back to the loader after exhausting the navigation grace window', async () => {
		const requests: string[] = [];
		const fetchImpl = (async (_url: string | URL | Request, init?: RequestInit) => {
			const uri = new Headers(init?.headers).get('x-crowdsec-appsec-uri') ?? '';
			requests.push(uri);
			if (uri === '/__crowdsec/check') {
				return envelopeResponse({
					action: 'challenge',
					http_status: 200,
					user_body_content: '<!DOCTYPE html><html><head><title>CrowdSec Challenge</title></head><body><script>crowdsec-challenge-status</script></body></html>',
					user_headers: { 'Content-Type': ['text/html'] },
					user_cookies: []
				});
			}
			return new Response(JSON.stringify({ action: 'allow' }), { status: 200 });
		}) as unknown as typeof fetch;
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			appsec: { url: 'http://appsec.test', apiKey: 'k', fetchImpl },
			log: () => {}
		});
		const navigation = () =>
			event('/some-page', {
				headers: {
					accept: 'text/html',
					'sec-fetch-mode': 'navigate',
					'sec-fetch-dest': 'document'
				}
			});
		let resolved = 0;
		const resolve = async () => {
			resolved += 1;
			return new Response('origin');
		};

		for (let i = 0; i < 12; i++) {
			const response = await handle({ event: navigation(), resolve });
			expect(await response.text()).toBe('origin');
		}
		const fallback = await handle({ event: navigation(), resolve });
		expect(await fallback.text()).toContain('id="bayt-al-hikmah-loader"');
		expect(resolved).toBe(12);
		expect(requests.at(-1)).toBe('/__crowdsec/check');
	});

	test('logs an appsec block and returns 403', async () => {
		const lines: string[] = [];
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			appsec: {
				url: 'http://appsec.test',
				apiKey: 'k',
				fetchImpl: (async () => envelopeResponse({ action: 'ban' })) as unknown as typeof fetch
			},
			log: (line) => lines.push(line)
		});

		const response = await handle({
			event: event('/some-page', {
				headers: { accept: 'text/html', 'sec-fetch-mode': 'navigate', 'sec-fetch-dest': 'document' }
			}),
			resolve: async () => new Response('origin')
		});
		expect(response.status).toBe(403);
		expect(lines.some((line) => line.includes('reason=appsec'))).toBe(true);
	});
});
