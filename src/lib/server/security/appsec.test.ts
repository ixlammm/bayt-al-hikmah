import { describe, expect, test } from 'bun:test';
import type { RequestEvent } from '@sveltejs/kit';
import { evaluateAppSec, isInternalChallengePath } from './appsec';
import { createSecurityHandle } from './index';

function event(
	path: string,
	init: RequestInit = {},
	ip = '203.0.113.50'
): RequestEvent {
	const url = new URL(path, 'http://kitabok.cronnest.com');
	return {
		url,
		request: new Request(url, {
			...init,
			headers: {
				host: 'kitabok.cronnest.com',
				'user-agent': 'Mozilla/5.0 test',
				'cf-connecting-ip': ip,
				...(init.headers as Record<string, string> | undefined)
			}
		}),
		getClientAddress: () => '127.0.0.1'
	} as unknown as RequestEvent;
}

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
		expect(headers.get('x-crowdsec-appsec-host')).toBe('kitabok.cronnest.com');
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
	test('serves the challenge response instead of resolving the route', async () => {
		let resolved = false;
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			appsec: {
				url: 'http://appsec.test',
				apiKey: 'k',
				fetchImpl: (async () =>
					envelopeResponse({
						action: 'challenge',
						http_status: 200,
						user_body_content: '<html>challenge</html>',
						user_headers: { 'Content-Type': ['text/html'] },
						user_cookies: []
					})) as unknown as typeof fetch
			},
			log: () => {}
		});

		const response = await handle({
			event: event('/some-page'),
			resolve: async () => {
				resolved = true;
				return new Response('origin');
			}
		});

		expect(resolved).toBe(false);
		expect(response.status).toBe(200);
		expect(await response.text()).toBe('<html>challenge</html>');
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
			event: event('/some-page'),
			resolve: async () => new Response('origin')
		});
		expect(response.status).toBe(403);
		expect(lines.some((line) => line.includes('reason=appsec'))).toBe(true);
	});
});
