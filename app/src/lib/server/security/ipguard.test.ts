import { describe, expect, test } from 'bun:test';
import type { RequestEvent } from '@sveltejs/kit';
import { createSecurityHandle } from './index';
import { evaluateIpGuard, isSensitiveRequest, queryIpGuard } from './ipguard';

function event(path: string, headers: Record<string, string> = {}, ip = '127.0.0.1'): RequestEvent {
	const url = new URL(path, 'http://bayt-al-hikmah.test');
	return {
		url,
		request: new Request(url, { headers }),
		getClientAddress: () => ip
	} as unknown as RequestEvent;
}

describe('queryIpGuard', () => {
	test('forwards Cloudflare headers and the socket fallback', async () => {
		let seenUrl = '';
		let seenHeaders: Headers | undefined;
		const fetchImpl = (async (url: string | URL | Request, init?: RequestInit) => {
			seenUrl = String(url);
			seenHeaders = new Headers(init?.headers);
			return new Response(JSON.stringify({ allowed: true, ip: '105.100.94.11' }), {
				headers: { 'content-type': 'application/json' }
			});
		}) as unknown as typeof fetch;

		const result = await queryIpGuard(
			event('/x', {
				'cf-connecting-ip': '105.100.94.11',
				'cf-ipcountry': 'DZ'
			}),
			{ url: 'http://ipguard:8100/', fetchImpl }
		);

		expect(seenUrl).toBe('http://ipguard:8100/v1/check');
		expect(seenHeaders?.get('cf-connecting-ip')).toBe('105.100.94.11');
		expect(seenHeaders?.get('cf-ipcountry')).toBe('DZ');
		expect(seenHeaders?.get('x-client-ip')).toBe('127.0.0.1');
		expect(result.verdict?.allowed).toBe(true);
	});

	test('fails open or closed when the service is down', async () => {
		const failing = (async () => {
			throw new Error('connection refused');
		}) as unknown as typeof fetch;

		const open = await evaluateIpGuard(event('/x'), {
			url: 'http://ipguard:8100',
			failOpen: true,
			fetchImpl: failing
		});
		expect(open.allowed).toBe(true);
		expect(open.error).toContain('connection refused');

		const closed = await evaluateIpGuard(event('/x'), {
			url: 'http://ipguard:8100',
			failOpen: false,
			fetchImpl: failing
		});
		expect(closed.allowed).toBe(false);
	});
});

describe('isSensitiveRequest', () => {
	test('marks registration and seller registration as sensitive', () => {
		expect(isSensitiveRequest('/register', 'GET')).toBe(true);
		expect(isSensitiveRequest('/register/', 'GET')).toBe(true);
		expect(isSensitiveRequest('/api/store', 'POST')).toBe(true);
		expect(isSensitiveRequest('/api/store/', 'PUT')).toBe(true);
		expect(isSensitiveRequest('/api/orders', 'POST')).toBe(true);
		expect(isSensitiveRequest('/api/orders/', 'POST')).toBe(true);
	});

	test('keeps browsing, reads and other seller routes open for now', () => {
		expect(isSensitiveRequest('/', 'GET')).toBe(false);
		expect(isSensitiveRequest('/login', 'GET')).toBe(false);
		expect(isSensitiveRequest('/api/store', 'GET')).toBe(false);
		expect(isSensitiveRequest('/api/store/books', 'POST')).toBe(false);
		expect(isSensitiveRequest('/api/site', 'GET')).toBe(false);
		expect(isSensitiveRequest('/api/orders', 'GET')).toBe(false);
	});
});

describe('ipguard in the security handle', () => {
	test('returns 403 with an ipguard log line when a sensitive action is denied', async () => {
		const lines: string[] = [];
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			ipguard: {
				url: 'http://ipguard:8100',
				log: (line) => lines.push(line),
				fetchImpl: (async () =>
					new Response(
						JSON.stringify({
							allowed: false,
							ip: '8.8.8.8',
							reasons: ['deny:country_not_allowed:US']
						}),
						{ headers: { 'content-type': 'application/json' } }
					)) as unknown as typeof fetch
			},
			log: (line) => lines.push(line)
		});

		const register = await handle({
			event: event('/register', { 'cf-connecting-ip': '8.8.8.8', 'cf-ipcountry': 'US' }),
			resolve: async () => new Response('ok')
		});
		expect(register.status).toBe(403);

		const store = await handle({
			event: event('/api/store', { 'cf-connecting-ip': '8.8.8.8', 'cf-ipcountry': 'US' }),
			resolve: async () => new Response('ok')
		});
		expect(store.status).toBe(200);

		const storePost = new Request('http://bayt-al-hikmah.test/api/store', {
			method: 'POST',
			headers: { 'cf-connecting-ip': '8.8.8.8', 'cf-ipcountry': 'US' }
		});
		const postEvent = {
			url: new URL('http://bayt-al-hikmah.test/api/store'),
			request: storePost,
			getClientAddress: () => '127.0.0.1'
		} as unknown as RequestEvent;
		const deniedPost = await handle({ event: postEvent, resolve: async () => new Response('ok') });
		expect(deniedPost.status).toBe(403);
		expect(deniedPost.headers.get('content-type')).toContain('application/json');
		expect(lines.filter((line) => line.includes('reason=ipguard')).length).toBe(2);
	});

	test('allows reading pages and store reads even when ipguard denies, without calling ipguard', async () => {
		let calls = 0;
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			ipguard: {
				url: 'http://ipguard:8100',
				fetchImpl: (async () => {
					calls++;
					return new Response(
						JSON.stringify({ allowed: false, reasons: ['deny:country_not_allowed:US'] }),
						{ headers: { 'content-type': 'application/json' } }
					);
				}) as unknown as typeof fetch
			},
			log: () => {}
		});

		for (const [path, method] of [
			['/', 'GET'],
			['/login', 'GET'],
			['/api/store', 'GET'],
			['/api/store/books', 'POST']
		]) {
			const request = new Request(`http://bayt-al-hikmah.test${path}`, {
				method,
				headers: { 'cf-connecting-ip': '8.8.8.8', 'cf-ipcountry': 'US' }
			});
			const response = await handle({
				event: {
					url: new URL(request.url),
					request,
					getClientAddress: () => '127.0.0.1'
				} as unknown as RequestEvent,
				resolve: async () => new Response('ok')
			});
			expect(response.status).toBe(200);
		}
		expect(calls).toBe(0);
	});

	test('lets the diagnostic route through and forwards allowed requests', async () => {
		const handle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			ipguard: {
				url: 'http://ipguard:8100',
				fetchImpl: (async () =>
					new Response(JSON.stringify({ allowed: false, reasons: ['deny:country_not_allowed:US'] }), {
						headers: { 'content-type': 'application/json' }
					})) as unknown as typeof fetch
			},
			log: () => {}
		});

		const diagnostic = await handle({
			event: event('/api/ip-check'),
			resolve: async () => new Response('verdict')
		});
		expect(diagnostic.status).toBe(200);

		const allowedHandle = createSecurityHandle({
			enabled: true,
			trustProxy: false,
			ipguard: {
				url: 'http://ipguard:8100',
				fetchImpl: (async () =>
					new Response(JSON.stringify({ allowed: true, reasons: ['allow:country:DZ'] }), {
						headers: { 'content-type': 'application/json' }
					})) as unknown as typeof fetch
			},
			log: () => {}
		});
		const allowed = await allowedHandle({
			event: event('/register'),
			resolve: async () => new Response('ok')
		});
		expect(allowed.status).toBe(200);
	});
});
