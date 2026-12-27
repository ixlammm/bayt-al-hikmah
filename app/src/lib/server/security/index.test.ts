import { afterEach, describe, expect, test } from 'bun:test';
import { unlink } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import type { RequestEvent } from '@sveltejs/kit';
import {
	classifyRequest,
	createSecurityHandle,
	resetSecurityState,
	resolveClientIp
} from './index';

function event(path: string, init?: RequestInit & { ip?: string }): RequestEvent {
	const url = new URL(path, 'http://bayt-al-hikmah.test');
	return {
		url,
		request: new Request(url, init),
		getClientAddress: () => init?.ip ?? '192.0.2.1'
	} as unknown as RequestEvent;
}

afterEach(() => {
	resetSecurityState();
});

describe('classifyRequest', () => {
	test('skips framework assets but not data endpoints', () => {
		expect(classifyRequest('/_app/immutable/app.js', 'GET')).toEqual([]);
		expect(classifyRequest('/fonts/droid.woff2', 'GET')).toEqual([]);
		expect(classifyRequest('/category/__data.json', 'GET')).toEqual(['global', 'page']);
	});

	test('separates API reads and writes', () => {
		expect(classifyRequest('/api/store/books', 'GET')).toEqual(['global', 'apiRead']);
		expect(classifyRequest('/api/store/books', 'POST')).toEqual(['global', 'apiWrite']);
	});

	test('does not treat an API path as a static asset', () => {
		expect(classifyRequest('/api/store/books/cover.png', 'POST')).toEqual(['global', 'apiWrite']);
	});

	test('lets SvelteKit data requests through an AppSec challenge and skips assets', async () => {
		let appSecCalls = 0;
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			appsec: {
				url: 'http://appsec.test',
				apiKey: 'test-key',
				fetchImpl: (async () => {
					appSecCalls += 1;
					return new Response(
						JSON.stringify({
							action: 'challenge',
							http_status: 403,
							user_body_content: '<html>challenge</html>',
							user_headers: { 'content-type': 'text/html' },
							user_cookies: []
						}),
						{ status: 403, headers: { 'content-type': 'application/json' } }
					);
				}) as unknown as typeof fetch
			},
			log: () => {}
		});

		const resolveOk = async () => new Response('ok');

		for (const asset of [
			event('/node_modules/.vite/deps/svelte.js?v=1', { headers: { 'sec-fetch-dest': 'script' } }),
			event('/src/routes/account/import/[id]/+page.svelte', { headers: { 'sec-fetch-dest': 'script' } }),
			event('/_app/immutable/app.js', { headers: { 'sec-fetch-dest': 'script' } })
		]) {
			const response = await handle({ event: asset, resolve: resolveOk });
			expect(response.status).toBe(200);
			expect(await response.text()).toBe('ok');
		}
		expect(appSecCalls).toBe(0);

		// SvelteKit normalises event.url while request.url keeps the /__data.json suffix.
		const normalizedUrl = new URL('/account/import', 'http://bayt-al-hikmah.test');
		const dataEvent = {
			url: normalizedUrl,
			request: new Request('http://bayt-al-hikmah.test/account/import/__data.json', {
				headers: { accept: '*/*' }
			}),
			getClientAddress: () => '192.0.2.1'
		} as unknown as RequestEvent;
		const resolve = async () =>
			new Response('{"data":true}', { headers: { 'content-type': 'application/json' } });

		for (let i = 0; i < 3; i += 1) {
			const response = await handle({ event: dataEvent, resolve });
			expect(response.status).toBe(200);
			expect(await response.text()).toBe('{"data":true}');
		}
	});

	test('charges the auth pages separately', () => {
		expect(classifyRequest('/register', 'GET')).toEqual(['global', 'auth']);
	});
});

describe('resolveClientIp', () => {
	test('ignores forwarding headers unless trusted', () => {
		const request = event('/x', {
			headers: { 'x-real-ip': '203.0.113.7' },
			ip: '10.0.0.2'
		});

		expect(resolveClientIp(request, false)).toBe('10.0.0.2');
		expect(resolveClientIp(request, true)).toBe('203.0.113.7');
	});

	test('falls back through the forwarding chain and rejects junk', () => {
		const request = event('/x', {
			headers: {
				'x-real-ip': 'not-an-ip',
				'cf-connecting-ip': '198.51.100.4',
				'x-forwarded-for': '203.0.113.8, 10.0.0.1'
			}
		});

		expect(resolveClientIp(request, true)).toBe('198.51.100.4');
	});
});

describe('createSecurityHandle', () => {
	test('returns 429 once the limit is spent', async () => {
		const lines: string[] = [];
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			limits: {
				global: { points: 2, windowMs: 60_000 },
				page: { points: 2, windowMs: 60_000 }
			},
			log: (line) => lines.push(line)
		});

		const resolve = async () => new Response('ok');
		const request = event('/some-page');

		expect((await handle({ event: request, resolve })).status).toBe(200);
		expect((await handle({ event: request, resolve })).status).toBe(200);

		const blocked = await handle({ event: request, resolve });
		expect(blocked.status).toBe(429);
		expect(blocked.headers.get('retry-after')).toBeTruthy();
		expect(lines.some((line) => line.includes('reason=rate_limit'))).toBe(true);
	});

	test('answers API limits with JSON', async () => {
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			limits: {
				global: { points: 1, windowMs: 60_000 },
				apiWrite: { points: 1, windowMs: 60_000 }
			},
			log: () => {}
		});

		const request = event('/api/store', { method: 'POST', ip: '198.51.100.9' });
		const resolve = async () => new Response('ok');

		await handle({ event: request, resolve });
		const blocked = await handle({ event: request, resolve });

		expect(blocked.status).toBe(429);
		expect(blocked.headers.get('content-type')).toContain('application/json');
	});
	test('appends nginx-combined access lines when accessLog is configured', async () => {
		const file = join(tmpdir(), `bayt-al-hikmah-access-${Date.now()}-${Math.random()}.log`);
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			accessLog: file,
			log: () => {}
		});

		await handle({
			event: event('/hello?x=1', { headers: { 'user-agent': 'test-agent' } }),
			resolve: async () => new Response('ok', { status: 201 })
		});
		await Bun.sleep(20);

		const text = await Bun.file(file).text();
		expect(text).toContain('"GET /hello?x=1 HTTP/1.1" 201 0 "-" "test-agent"');
		await unlink(file);
	});
});

