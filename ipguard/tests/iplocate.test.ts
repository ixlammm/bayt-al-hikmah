import { describe, expect, test } from 'bun:test';
import { IpGuardDb } from '../src/db';
import { importAsnFromStream, importCountryFromStream, parseCsvLine, readLines } from '../src/iplocate';
import { parseIp } from '../src/ip';
import { silentLogger } from '../src/logger';

function streamOf(text: string): ReadableStream<Uint8Array> {
	const bytes = new TextEncoder().encode(text);
	return new ReadableStream({
		start(controller) {
			// Split into small chunks to exercise the line buffering.
			for (let i = 0; i < bytes.length; i += 1024) {
				controller.enqueue(bytes.slice(i, i + 1024));
			}
			controller.close();
		}
	});
}

describe('iplocate CSV', () => {
	test('parses quoted fields and escaped quotes', () => {
		expect(parseCsvLine('1.0.0.0/24,13335,US,CLOUDFLARENET,"Cloudflare, Inc.",cloudflare.com')).toEqual([
			'1.0.0.0/24',
			'13335',
			'US',
			'CLOUDFLARENET',
			'Cloudflare, Inc.',
			'cloudflare.com'
		]);
		expect(parseCsvLine('a,"b ""quoted"" c",d')).toEqual(['a', 'b "quoted" c', 'd']);
	});

	test('streams lines across chunk boundaries', async () => {
		const lines: string[] = [];
		for await (const line of readLines(streamOf('a\nb\r\nc'))) lines.push(line);
		expect(lines).toEqual(['a', 'b', 'c']);
	});

	test('imports country CSV into the live table', async () => {
		const db = new IpGuardDb(':memory:');
		const rows = ['network,continent_code,country_code,country_name'];
		for (let i = 0; i < 150; i++) {
			rows.push(`10.${i}.0.0/16,AF,DZ,Algeria`);
		}
		rows.push('8.8.8.0/24,NA,US,United States');

		const count = await importCountryFromStream(streamOf(rows.join('\n')), db, silentLogger);
		expect(count).toBe(151);
		expect(db.lookupCountry(parseIp('10.42.0.1')!)?.countryCode).toBe('DZ');
		expect(db.lookupCountry(parseIp('8.8.8.8')!)?.countryCode).toBe('US');
	});

	test('imports ASN CSV into the live table', async () => {
		const db = new IpGuardDb(':memory:');
		const rows = ['network,asn,country_code,name,org,domain'];
		for (let i = 0; i < 150; i++) {
			rows.push(`10.${i}.0.0/16,36947,DZ,ALGTEL-AS,Telecom Algeria,djaweb.dz`);
		}
		const count = await importAsnFromStream(streamOf(rows.join('\n')), db, silentLogger);
		expect(count).toBe(150);
		expect(db.lookupAsn(parseIp('10.99.1.1')!)).toMatchObject({
			asn: 36947,
			org: 'Telecom Algeria'
		});
	});

	test('keeps the old table when an import has too few rows', async () => {
		const db = new IpGuardDb(':memory:');
		await expect(
			importAsnFromStream(streamOf('network,asn,country_code\n8.8.8.0/24,15169,US\n'), db, silentLogger)
		).rejects.toThrow('usable rows');
		expect(db.stats().asnRows).toBe(0);
	});
});
