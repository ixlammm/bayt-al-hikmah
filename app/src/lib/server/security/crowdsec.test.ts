import { describe, expect, test } from 'bun:test';
import { CrowdSecBouncer } from './crowdsec';

function fakeFetch(payload: unknown, status = 200): typeof fetch {
	return (async (_url: string | URL | Request, init?: RequestInit) => {
		const headers = new Headers(init?.headers);
		expect(headers.get('x-api-key')).toBe('secret');
		return new Response(JSON.stringify(payload), {
			status,
			headers: { 'content-type': 'application/json' }
		});
	}) as unknown as typeof fetch;
}

describe('CrowdSecBouncer', () => {
	test('caches ban decisions and ignores other types', async () => {
		const bouncer = new CrowdSecBouncer({
			lapiUrl: 'http://crowdsec:8080/',
			apiKey: 'secret',
			fetchImpl: fakeFetch([
				{ scope: 'Ip', type: 'ban', value: '192.0.2.5' },
				{ scope: 'Range', type: 'ban', value: '10.0.0.0/8' },
				{ scope: 'Ip', type: 'captcha', value: '203.0.113.9' }
			])
		});

		await bouncer.refresh();

		expect(bouncer.ready).toBe(true);
		expect(bouncer.count).toBe(2);
		expect(bouncer.isBlocked('192.0.2.5')).toBe(true);
		expect(bouncer.isBlocked('10.9.8.7')).toBe(true);
		expect(bouncer.isBlocked('203.0.113.9')).toBe(false);
		expect(bouncer.isBlocked('11.0.0.1')).toBe(false);
	});

	test('clears decisions on a null response', async () => {
		const bouncer = new CrowdSecBouncer({
			lapiUrl: 'http://crowdsec:8080',
			apiKey: 'secret',
			fetchImpl: fakeFetch(null)
		});

		await bouncer.refresh();
		expect(bouncer.ready).toBe(true);
		expect(bouncer.count).toBe(0);
	});

	test('keeps the last good list when the local API fails', async () => {
		let fail = false;
		const bouncer = new CrowdSecBouncer({
			lapiUrl: 'http://crowdsec:8080',
			apiKey: 'secret',
			fetchImpl: (async () => {
				if (fail) return new Response('boom', { status: 500 });
				return new Response(JSON.stringify([{ scope: 'Ip', type: 'ban', value: '192.0.2.5' }]));
			}) as unknown as typeof fetch
		});

		await bouncer.refresh();
		expect(bouncer.isBlocked('192.0.2.5')).toBe(true);

		fail = true;
		await bouncer.refresh();

		expect(bouncer.isBlocked('192.0.2.5')).toBe(true);
		expect(bouncer.error).toContain('500');
	});
});
