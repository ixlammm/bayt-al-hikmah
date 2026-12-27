import { describe, expect, test } from 'bun:test';
import { IpGuardDb, utcDay, type AsnRow, type CountryRow } from '../src/db';
import { cidrRangeBytes, parseCidr, parseIp } from '../src/ip';

function countryRow(cidr: string, code: string, name: string): CountryRow {
	const range = cidrRangeBytes(parseCidr(cidr)!);
	return { ...range, countryCode: code, countryName: name, continentCode: 'AF' };
}

function asnRow(cidr: string, asn: number, org: string): AsnRow {
	const range = cidrRangeBytes(parseCidr(cidr)!);
	return {
		...range,
		asn,
		countryCode: 'DZ',
		name: 'TEST-AS',
		org,
		domain: 'test.dz'
	};
}

describe('IpGuardDb', () => {
	test('looks up country and ASN ranges after swapping staging data', () => {
		const db = new IpGuardDb(':memory:');
		db.resetCountryStaging();
		db.insertCountryBatch([
			countryRow('105.100.0.0/16', 'DZ', 'Algeria'),
			countryRow('2001:db8::/32', 'DZ', 'Algeria'),
			countryRow('8.8.8.0/24', 'US', 'United States')
		]);
		db.swapCountryStaging();

		db.resetAsnStaging();
		db.insertAsnBatch([
			asnRow('105.100.0.0/16', 36947, 'Telecom Algeria'),
			asnRow('2001:db8::/32', 64500, 'Test IPv6')
		]);
		db.swapAsnStaging();

		expect(db.lookupCountry(parseIp('105.100.94.11')!)?.countryCode).toBe('DZ');
		expect(db.lookupCountry(parseIp('2001:db8::5')!)?.countryCode).toBe('DZ');
		expect(db.lookupCountry(parseIp('8.8.8.8')!)?.countryCode).toBe('US');
		expect(db.lookupCountry(parseIp('192.0.2.1')!)).toBeNull();
		expect(db.lookupAsn(parseIp('105.100.1.2')!)?.asn).toBe(36947);
		expect(db.lookupAsn(parseIp('105.100.1.2')!)?.org).toBe('Telecom Algeria');
		expect(db.lookupAsn(parseIp('2001:db8::5')!)?.asn).toBe(64500);
		expect(db.lookupAsn(parseIp('8.8.8.8')!)).toBeNull();
		expect(db.stats().countryRows).toBe(3);
	});

	test('stores bad IPs with TTL and cleanup removes expired ones', () => {
		const db = new IpGuardDb(':memory:');
		const now = 1_700_000_000;
		expect(db.recordBadIp('1.2.3.4', 'flashproxy-lite', 100, now).inserted).toBe(true);
		expect(db.activeBadSources('1.2.3.4', now + 50)).toEqual(['flashproxy-lite']);
		expect(db.activeBadSources('1.2.3.4', now + 100)).toEqual([]);
		expect(db.activeBadSources('1.2.3.4', now + 101)).toEqual([]);

		// Re-observing a known IP refreshes its TTL without marking it new.
		const refreshed = db.recordBadIp('1.2.3.4', 'flashproxy-lite', 100, now + 150);
		expect(refreshed.inserted).toBe(false);
		expect(refreshed.expiresAt).toBe(now + 250);
		expect(db.activeBadSources('1.2.3.4', now + 200)).toEqual(['flashproxy-lite']);

		expect(db.cleanupExpired(now + 300)).toBe(1);
		expect(db.stats(now + 300).badIps.total).toBe(0);
	});

	test('supports multiple sources for the same IP, records and stats', () => {
		const db = new IpGuardDb(':memory:');
		const now = 1_700_000_000;
		db.recordBadIp('1.2.3.4', 'tor', 100, now);
		db.recordBadIp('1.2.3.4', 'flashproxy-lite', 50, now);
		expect(db.activeBadSources('1.2.3.4', now)).toEqual(['flashproxy-lite', 'tor']);
		expect(db.activeBadSources('1.2.3.4', now + 60)).toEqual(['tor']);

		const records = db.badRecords('1.2.3.4', now + 60);
		expect(records.map((record) => [record.source, record.active])).toEqual([
			['flashproxy-lite', false],
			['tor', true]
		]);
		expect(records[1]).toMatchObject({ firstSeen: now, lastSeen: now, expiresAt: now + 100 });

		const stats = db.stats(now);
		expect(stats.badIps.active).toBe(2);
		expect(stats.badIps.bySource).toEqual({ 'flashproxy-lite': 1, tor: 1 });
	});

	test('keeps a permanent Tor don\'t-use list', () => {
		const db = new IpGuardDb(':memory:');
		expect(db.isTorSeen('1.2.3.4')).toBe(false);
		expect(db.markTorSeen('1.2.3.4', 100)).toBe(true);
		expect(db.isTorSeen('1.2.3.4')).toBe(true);
		expect(db.markTorSeen('1.2.3.4', 200)).toBe(false);
		expect(db.stats().torSeen).toBe(1);
	});

	test('meta values round-trip', () => {
		const db = new IpGuardDb(':memory:');
		expect(db.getMeta('missing')).toBeNull();
		db.setMeta('asn_imported_at', 123);
		expect(db.getMeta('asn_imported_at')).toBe('123');
		db.setMeta('asn_imported_at', 456);
		expect(db.getMeta('asn_imported_at')).toBe('456');
	});

	test('lists bad IPs with search, source/status filters, sorting and pagination', () => {
		const db = new IpGuardDb(':memory:');
		db.resetAsnStaging();
		db.insertAsnBatch([
			asnRow('105.100.0.0/16', 36947, 'Telecom Algeria'),
			asnRow('41.98.0.0/16', 36947, 'Telecom Algeria')
		]);
		db.swapAsnStaging();

		const now = 1_700_000_000;
		db.recordBadIp('105.100.1.1', 'flashproxy-lite', 100, now - 20);
		db.recordBadIp('41.98.1.1', 'flashproxy-lite', 100, now - 10);
		db.recordBadIp('41.98.1.1', 'tor', 500, now - 5);
		db.recordBadIp('8.8.8.8', 'tor', 5, now - 100); // expired
		db.markTorSeen('41.98.1.1', now - 5);

		const all = db.listBadIps({ now });
		expect(all.total).toBe(3);
		expect(all.items.map((item) => item.ip)).toEqual(['41.98.1.1', '105.100.1.1', '8.8.8.8']);

		const torItem = all.items.find((item) => item.ip === '41.98.1.1')!;
		expect(torItem.sources).toEqual(['flashproxy-lite', 'tor']);
		expect(torItem.activeSources).toEqual(['flashproxy-lite', 'tor']);
		expect(torItem.records).toHaveLength(2);
		expect(torItem.torSeen).toBe(true);
		expect(torItem.asn?.org).toBe('Telecom Algeria');
		expect(torItem.active).toBe(true);

		const expiredItem = all.items.find((item) => item.ip === '8.8.8.8')!;
		expect(expiredItem.active).toBe(false);
		expect(expiredItem.activeSources).toEqual([]);

		expect(db.listBadIps({ q: '105.100', now }).items.map((item) => item.ip)).toEqual([
			'105.100.1.1'
		]);
		expect(db.listBadIps({ source: 'tor', now }).total).toBe(2);
		expect(db.listBadIps({ source: 'tor', status: 'active', now }).items.map((item) => item.ip)).toEqual([
			'41.98.1.1'
		]);
		expect(db.listBadIps({ status: 'expired', now }).items.map((item) => item.ip)).toEqual(['8.8.8.8']);

		// Search wildcards are escaped.
		expect(db.listBadIps({ q: '%', now }).total).toBe(0);

		// Sorting and pagination.
		const page1 = db.listBadIps({ sort: 'ip', dir: 'asc', limit: 2, offset: 0, now });
		expect(page1.total).toBe(3);
		expect(page1.items.map((item) => item.ip)).toEqual(['105.100.1.1', '41.98.1.1']);
		const page2 = db.listBadIps({ sort: 'ip', dir: 'asc', limit: 2, offset: 2, now });
		expect(page2.items.map((item) => item.ip)).toEqual(['8.8.8.8']);
		expect(db.stats(now).sources).toEqual(['flashproxy-lite', 'tor']);
	});

	test('tracks proxy traffic usage per UTC day', () => {
		const db = new IpGuardDb(':memory:');
		expect(db.getProxyUsage('2026-12-20')).toEqual({
			day: '2026-12-20',
			bytes: 0,
			requests: 0
		});
		db.addProxyUsage('2026-12-20', 7600);
		db.addProxyUsage('2026-12-20', 7900, 1);
		db.addProxyUsage('2026-12-21', 500);

		expect(db.getProxyUsage('2026-12-20')).toEqual({
			day: '2026-12-20',
			bytes: 15500,
			requests: 2
		});
		expect(db.getProxyUsage('2026-12-21').bytes).toBe(500);
		expect(utcDay(Date.UTC(2026, 11, 20, 23, 59, 59))).toBe('2026-12-20');
		expect(utcDay(Date.UTC(2026, 11, 21, 0, 0, 0))).toBe('2026-12-21');
		const stats = db.stats(Math.floor(Date.UTC(2026, 11, 20, 12) / 1000));
		expect(stats.proxyUsageToday).toEqual({ day: '2026-12-20', bytes: 15500, requests: 2 });
	});
});
