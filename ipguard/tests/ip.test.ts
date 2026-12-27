import { describe, expect, test } from 'bun:test';
import {
	cidrRangeBytes,
	formatIp,
	ipInCidr,
	ipToBytes,
	isPrivateIp,
	parseCidr,
	parseIp
} from '../src/ip';

describe('ip parsing', () => {
	test('parses IPv4 and IPv6, folding IPv4-mapped addresses', () => {
		expect(parseIp('192.0.2.1')).toEqual({ bits: 32, value: 0xc0000201n });
		expect(parseIp('::ffff:192.0.2.1')).toEqual({ bits: 32, value: 0xc0000201n });
		expect(parseIp('2001:db8::1')?.bits).toBe(128);
		expect(formatIp(parseIp('2001:db8::1')!)).toBe('2001:db8:0:0:0:0:0:1');
		expect(parseIp('not-an-ip')).toBeNull();
		expect(parseIp('1.2.3')).toBeNull();
	});

	test('handles ports, brackets and zones', () => {
		expect(parseIp('192.0.2.5:8080')).toEqual({ bits: 32, value: 0xc0000205n });
		expect(parseIp('[2001:db8::1]:443')?.bits).toBe(128);
		expect(parseIp('fe80::1%eth0')?.bits).toBe(128);
	});

	test('serializes big-endian bytes', () => {
		expect([...ipToBytes(parseIp('1.2.3.4')!)]).toEqual([1, 2, 3, 4]);
		expect(ipToBytes(parseIp('::1')!).length).toBe(16);
		expect(ipToBytes(parseIp('::1')!)[15]).toBe(1);
	});
});

describe('CIDR ranges', () => {
	test('computes start and end bounds', () => {
		const range = parseCidr('10.0.0.0/8')!;
		expect(range.bits).toBe(32);
		expect(range.start).toBe(0x0a000000n);
		expect(range.end).toBe(0x0affffffn);
		expect(ipInCidr(parseIp('10.20.30.40')!, range)).toBe(true);
		expect(ipInCidr(parseIp('11.0.0.1')!, range)).toBe(false);

		const v6 = parseCidr('2001:db8::/32')!;
		expect(ipInCidr(parseIp('2001:db8:ffff::1')!, v6)).toBe(true);
		expect(ipInCidr(parseIp('2001:db9::1')!, v6)).toBe(false);

		const bytes = cidrRangeBytes(range);
		expect(bytes.family).toBe(4);
		expect([...bytes.start]).toEqual([10, 0, 0, 0]);
		expect([...bytes.end]).toEqual([10, 255, 255, 255]);
	});

	test('rejects invalid CIDRs', () => {
		expect(parseCidr('10.0.0.0/33')).toBeNull();
		expect(parseCidr('nope')).toBeNull();
	});
});

describe('private networks', () => {
	test('recognises the same-network address space', () => {
		for (const ip of ['127.0.0.1', '10.1.2.3', '172.16.4.5', '192.168.1.1', '100.64.0.1', '169.254.1.1', '::1', 'fd00::1', 'fe80::1']) {
			expect(isPrivateIp(parseIp(ip)!)).toBe(true);
		}
		for (const ip of ['8.8.8.8', '105.100.94.11', '2001:4860:4860::8888']) {
			expect(isPrivateIp(parseIp(ip)!)).toBe(false);
		}
	});
});
