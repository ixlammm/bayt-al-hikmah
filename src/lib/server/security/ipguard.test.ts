import { describe, expect, test } from 'bun:test';
import type { RequestEvent } from '@sveltejs/kit';
import { createSecurityHandle } from './index';
import { evaluateIpGuard, queryIpGuard } from './ipguard';

function event(path: string, headers: Record<string, string> = {}, ip = '127.0.0.1'): RequestEvent {
	const url = new URL(path, 'http://kitabok.test');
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

describe('ipguard in the security handle', () => {
	test('returns 403 with an ipguard log line when denied', async () => {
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

		const response = await handle({
			event: event('/some-page', { 'cf-connecting-ip': '8.8.8.8', 'cf-ipcountry': 'US' }),
			resolve: async () => new Response('ok')
		});

		expect(response.status).toBe(403);
		expect(lines.some((line) => line.includes('reason=ipguard'))).toBe(true);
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
			event: event('/some-page'),
			resolve: async () => new Response('ok')
		});
		expect(allowed.status).toBe(200);
	});
});
