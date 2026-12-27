import { describe, expect, test } from 'bun:test';
import { loadConfig, parseProxySpec } from '../src/config';
import { importIfStale } from '../src/iplocate';
import { IpGuardDb } from '../src/db';
import { silentLogger } from '../src/logger';

describe('config', () => {
	test('parses host:port:user:pass proxy specs', () => {
		expect(parseProxySpec('lite.flashproxy.io:6969:user-country-DZ:secret', 'flashproxy-lite')).toEqual({
			provider: 'flashproxy-lite',
			host: 'lite.flashproxy.io',
			port: 6969,
			url: 'http://user-country-DZ:secret@lite.flashproxy.io:6969'
		});
		expect(parseProxySpec('host:8080:user:pa:ss', 'p')?.url).toBe(
			'http://user:pa%3Ass@host:8080'
		);
		expect(parseProxySpec('host:notaport:user:pass')).toBeNull();
		expect(parseProxySpec('hostonly')).toBeNull();
	});

	test('supports extra proxy providers from JSON', () => {
		const config = loadConfig({
			FLASHPROXY_LITE_PROXIES: 'a.example:6969:u:p',
			IPGUARD_PROXY_PROVIDERS: JSON.stringify([
				{ name: 'other-provider', proxies: ['b.example:6970:u2:p2'] }
			])
		});
		expect(config.proxyEndpoints.map((endpoint) => endpoint.provider)).toEqual([
			'other-provider',
			'flashproxy-lite'
		]);
	});

	test('defaults to Algeria and DZ proxy filtering', () => {
		const config = loadConfig({});
		expect([...config.allowedCountries]).toEqual(['DZ']);
		expect(config.proxyRequireCountry).toBe('DZ');
		expect(config.torExitCountry).toBe('dz');
	});

	test('blocks Cloudflare and Algerian hosting ASNs by default and parses custom lists', () => {
		const defaults = loadConfig({}).blockedAsns;
		expect(defaults.has(13335)).toBe(true);
		expect(defaults.has(329667)).toBe(true);
		expect(defaults.has(329494)).toBe(true);
		expect(defaults.has(15169)).toBe(false);
		expect(defaults.has(36947)).toBe(false);

		const custom = loadConfig({ IPGUARD_BLOCKED_ASNS: 'AS15169, 13335' });
		expect([...custom.blockedAsns].sort((a, b) => a - b)).toEqual([13335, 15169]);
	});

	test('proxy daily limit defaults to no cap and parses MiB from env', () => {
		expect(loadConfig({}).proxyDailyLimitMb).toBe(0);
		expect(loadConfig({}).proxyDailyLimitBytes).toBe(0);
		expect(loadConfig({ PROXY_DAILY_LIMIT_MB: '0' }).proxyDailyLimitBytes).toBe(0);

		const capped = loadConfig({ PROXY_DAILY_LIMIT_MB: '100' });
		expect(capped.proxyDailyLimitMb).toBe(100);
		expect(capped.proxyDailyLimitBytes).toBe(100 * 1024 * 1024);
	});
});

describe('import scheduling', () => {
	test('skips the import when both databases are fresh', async () => {
		const db = new IpGuardDb(':memory:');
		const now = 1_700_000_000_000;
		const nowSec = Math.floor(now / 1000);
		db.setMeta('country_imported_at', nowSec - 100);
		db.setMeta('asn_imported_at', nowSec - 100);
		const config = loadConfig({ IPLOCATE_REFRESH_SECONDS: '86400' });

		const result = await importIfStale(db, config, { logger: silentLogger, now: () => now });
		expect(result).toBeNull();
	});
});
