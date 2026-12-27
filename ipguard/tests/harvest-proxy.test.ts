import { describe, expect, test } from 'bun:test';
import { loadConfig } from '../src/config';
import { IpGuardDb, utcDay } from '../src/db';
import {
	estimateProxyWireBytes,
	harvestProxyOnce,
	parseTrace,
	proxyBudget,
	runProxyHarvester
} from '../src/harvest-proxy';
import { silentLogger } from '../src/logger';

const baseEnv = {
	FLASHPROXY_LITE_PROXIES: 'proxy.example:6969:user-country-DZ:secret',
	PROXY_REQUIRE_COUNTRY: 'DZ',
	PROXY_IP_TTL_SECONDS: '600'
};

describe('proxy harvester', () => {
	test('parses Cloudflare trace output', () => {
		expect(parseTrace('fl=1\nip=105.100.94.11\nloc=DZ\n')).toEqual({
			ip: '105.100.94.11',
			loc: 'DZ'
		});
		expect(parseTrace('nope=1')).toBeNull();
		expect(parseTrace('ip=not-an-ip')).toBeNull();
	});

	test('records a DZ exit IP with a TTL through the configured proxy', async () => {
		const db = new IpGuardDb(':memory:');
		const config = loadConfig(baseEnv);
		const now = () => 1_700_000_000_000;
		let seenProxy: unknown;
		let seenConnection: string | null = null;

		const result = await harvestProxyOnce(db, config, silentLogger, {
			now,
			fetchImpl: (async (_url: string | URL | Request, init?: RequestInit & { proxy?: string }) => {
				seenProxy = init?.proxy;
				seenConnection = new Headers(init?.headers).get('connection');
				return new Response('ip=105.100.94.11\nloc=DZ\n');
			}) as unknown as typeof fetch
		});

		expect(seenProxy).toBe('http://user-country-DZ:secret@proxy.example:6969');
		expect(seenConnection).toBe('close');
		expect(result).toMatchObject({
			recorded: true,
			ip: '105.100.94.11',
			loc: 'DZ',
			source: 'flashproxy-lite',
			inserted: true
		});
		expect(db.activeBadSources('105.100.94.11', 1_700_000_500)).toEqual(['flashproxy-lite']);
		expect(db.activeBadSources('105.100.94.11', 1_700_000_600)).toEqual([]);
	});

	test('re-refreshes the TTL without counting the IP as new again', async () => {
		const db = new IpGuardDb(':memory:');
		const config = loadConfig(baseEnv);
		let nowMs = 1_700_000_000_000;
		const fetchImpl = (async () =>
			new Response('ip=105.100.94.11\nloc=DZ\n')) as unknown as typeof fetch;

		const first = await harvestProxyOnce(db, config, silentLogger, {
			now: () => nowMs,
			fetchImpl
		});
		nowMs += 300_000;
		const second = await harvestProxyOnce(db, config, silentLogger, {
			now: () => nowMs,
			fetchImpl
		});

		expect(first.inserted).toBe(true);
		expect(second.inserted).toBe(false);
		expect(second.expiresAt).toBe(first.expiresAt! + 300);
	});

	test('skips exit IPs from another country', async () => {
		const db = new IpGuardDb(':memory:');
		const config = loadConfig(baseEnv);
		const result = await harvestProxyOnce(db, config, silentLogger, {
			fetchImpl: (async () => new Response('ip=8.8.8.8\nloc=US\n')) as unknown as typeof fetch
		});
		expect(result.recorded).toBe(false);
		expect(result.reason).toBe('country_mismatch');
		expect(db.stats().badIps.total).toBe(0);
	});

	test('rotates through multiple endpoints', async () => {
		const db = new IpGuardDb(':memory:');
		const config = loadConfig({
			...baseEnv,
			FLASHPROXY_LITE_PROXIES:
				'one.example:6969:user:pass,two.example:6970:user2:pass2'
		});
		const proxies: string[] = [];
		const fetchImpl = (async (_url: string | URL | Request, init?: RequestInit & { proxy?: string }) => {
			proxies.push(init?.proxy ?? '');
			return new Response('ip=105.100.94.11\nloc=DZ\n');
		}) as unknown as typeof fetch;
		const cursor = { index: 0 };

		await harvestProxyOnce(db, config, silentLogger, { fetchImpl, cursor });
		await harvestProxyOnce(db, config, silentLogger, { fetchImpl, cursor });

		expect(proxies).toEqual([
			'http://user:pass@one.example:6969',
			'http://user2:pass2@two.example:6970'
		]);
	});

	test('estimates conservative wire bytes including TLS/tunnel overhead', () => {
		const response = new Response('ip=105.100.94.11\nloc=DZ\n', {
			headers: { 'content-type': 'text/plain', 'cf-ray': 'abc-MAD' }
		});
		const estimate = estimateProxyWireBytes(response, 23);
		expect(estimate).toBeGreaterThan(7000);
		expect(estimate).toBeLessThan(9000);
	});

	test('charges usage and pauses once the daily cap is reached, resetting next UTC day', async () => {
		const db = new IpGuardDb(':memory:');
		let nowMs = Date.UTC(2026, 11, 20, 12, 0, 0);
		const config = loadConfig({
			...baseEnv,
			// 0.0001 MiB = ~105 bytes, so one request exceeds the cap.
			PROXY_DAILY_LIMIT_MB: '0.0001',
			PROXY_HARVEST_DELAY_MS: '0'
		});
		let calls = 0;
		const fetchImpl = (async () => {
			calls++;
			return new Response('ip=105.100.94.11\nloc=DZ\n');
		}) as unknown as typeof fetch;

		const firstAbort = new AbortController();
		const firstRun = runProxyHarvester(db, config, silentLogger, {
			fetchImpl,
			now: () => nowMs,
			signal: firstAbort.signal,
			capPollMs: 1
		});
		await Bun.sleep(30);
		firstAbort.abort();
		await firstRun;

		expect(calls).toBe(1);
		const day1 = utcDay(nowMs);
		const usage1 = db.getProxyUsage(day1);
		expect(usage1.requests).toBe(1);
		expect(usage1.bytes).toBeGreaterThan(7000);
		expect(proxyBudget(db, config, nowMs).reached).toBe(true);
		expect(proxyBudget(db, config, nowMs).remainingBytes).toBe(0);
		expect(proxyBudget(db, config, nowMs).resetAtMs).toBe(Date.UTC(2026, 11, 21));

		// The next UTC day gets a fresh budget.
		nowMs = Date.UTC(2026, 11, 21, 0, 1, 0);
		const secondAbort = new AbortController();
		const secondRun = runProxyHarvester(db, config, silentLogger, {
			fetchImpl,
			now: () => nowMs,
			signal: secondAbort.signal,
			capPollMs: 1
		});
		await Bun.sleep(30);
		secondAbort.abort();
		await secondRun;

		expect(calls).toBe(2);
		expect(db.getProxyUsage(utcDay(nowMs)).bytes).toBeGreaterThan(7000);
	});

	test('has no cap when PROXY_DAILY_LIMIT_MB is unset or zero', () => {
		const db = new IpGuardDb(':memory:');
		const config = loadConfig(baseEnv);
		const budget = proxyBudget(db, config, Date.UTC(2026, 11, 20, 12));
		expect(budget.reached).toBe(false);
		expect(budget.remainingBytes).toBeNull();
		expect(budget.resetAtMs).toBeNull();
	});
});
