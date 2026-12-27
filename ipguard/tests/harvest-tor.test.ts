import { describe, expect, test } from 'bun:test';
import { loadConfig } from '../src/config';
import { IpGuardDb } from '../src/db';
import { recordTorExit, runTorHarvester } from '../src/harvest-tor';
import { silentLogger } from '../src/logger';

const torEnv = {
	TOR_HTTP_PROXY: 'http://127.0.0.1:8118',
	TOR_EXIT_COUNTRY: 'dz',
	TOR_IP_TTL_SECONDS: '300',
	TOR_HARVEST_DELAY_MS: '0',
	TOR_EXHAUSTED_DELAY_MS: '0',
	TOR_FAILURE_DELAY_MS: '0',
	TOR_MAX_DUPLICATES: '2'
};

describe('Tor harvester', () => {
	test('adds new exits to the don\'t-use list and bad-IP table', () => {
		const db = new IpGuardDb(':memory:');
		const config = loadConfig(torEnv);

		const first = recordTorExit(db, '1.2.3.4', config, 1_700_000_000);
		expect(first.isNew).toBe(true);
		expect(db.isTorSeen('1.2.3.4')).toBe(true);
		expect(db.activeBadSources('1.2.3.4', 1_700_000_100)).toEqual(['tor']);

		const duplicate = recordTorExit(db, '1.2.3.4', config, 1_700_000_250);
		expect(duplicate.isNew).toBe(false);
		// The TTL is refreshed for the still-active exit.
		expect(db.activeBadSources('1.2.3.4', 1_700_000_500)).toEqual(['tor']);
		expect(db.stats(1_700_000_500).torSeen).toBe(1);
	});

	test('rotates circuits with unique proxy usernames and skips duplicates as new', async () => {
		const db = new IpGuardDb(':memory:');
		const config = loadConfig(torEnv);
		const ips = ['1.2.3.4', '1.2.3.4', '5.6.7.8', '5.6.7.8', '9.9.9.9'];
		const proxyUrls: string[] = [];

		await runTorHarvester(db, config, silentLogger, {
			maxAttempts: 4,
			fetchImpl: (async (_url: string | URL | Request, init?: RequestInit & { proxy?: string }) => {
				proxyUrls.push(init?.proxy ?? '');
				return new Response(ips[proxyUrls.length - 1]);
			}) as unknown as typeof fetch
		});

		expect(proxyUrls).toHaveLength(4);
		// Each request uses its own tunnel username so Tor isolates circuits.
		expect(new Set(proxyUrls.map((url) => new URL(url).username)).size).toBe(4);
		expect(db.isTorSeen('1.2.3.4')).toBe(true);
		expect(db.isTorSeen('5.6.7.8')).toBe(true);
		expect(db.isTorSeen('9.9.9.9')).toBe(false);
		expect(db.stats().torSeen).toBe(2);
		expect(db.stats().badIps.bySource).toEqual({ tor: 2 });
	});

	test('survives failed requests and keeps going', async () => {
		const db = new IpGuardDb(':memory:');
		const config = loadConfig(torEnv);
		let calls = 0;
		await runTorHarvester(db, config, silentLogger, {
			maxAttempts: 2,
			fetchImpl: (async () => {
				calls++;
				if (calls === 1) throw new Error('tor not ready');
				return new Response('1.2.3.4\n');
			}) as unknown as typeof fetch
		});
		expect(calls).toBe(2);
		expect(db.stats().torSeen).toBe(1);
	});
});
