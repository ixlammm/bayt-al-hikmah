import { describe, expect, test } from 'bun:test';
import { CidrSet, isIp, parseIp, parseIpv4, parseIpv6, ipKey } from './ip';

describe('parseIp', () => {
	test('accepts IPv4', () => {
		expect(parseIpv4('127.0.0.1')).toBe(0x7f000001n);
		expect(parseIp('255.255.255.255')).toEqual({ bits: 32, value: 0xffffffffn });
	});

	test('accepts compressed and mapped IPv6', () => {
		expect(parseIpv6('::1')).toBe(1n);
		expect(parseIpv6('::')).toBe(0n);
		expect(parseIpv6('2001:db8::1')).toBe(0x20010db8000000000000000000000001n);
		expect(parseIpv6('::ffff:192.0.2.1')).toBe(0xffffc0000201n);
		expect(parseIpv6('1:2:3:4:5:6:7:8')).toBe(0x00010002000300040005000600070008n);
	});

	test('rejects malformed addresses', () => {
		expect(parseIp('1.2.3')).toBeNull();
		expect(parseIp('256.0.0.1')).toBeNull();
		expect(parseIp('1:2:3:4:5:6:7')).toBeNull();
		expect(parseIp('gggg::1')).toBeNull();
		expect(parseIp('')).toBeNull();
		expect(isIp('not-an-ip')).toBe(false);
	});

	test('cleans ports, brackets and zones', () => {
		expect(parseIp('1.2.3.4:5678')).toEqual({ bits: 32, value: 0x01020304n });
		expect(parseIp('[::1]:443')).toEqual({ bits: 128, value: 1n });
		expect(parseIp('fe80::1%eth0')).toEqual({ bits: 128, value: 0xfe800000000000000000000000000001n });
	});
});

describe('ipKey', () => {
	test('groups IPv6 by /64', () => {
		expect(ipKey('2001:db8::1')).toBe(ipKey('2001:db8::ffff:1'));
		expect(ipKey('2001:db8::1')).not.toBe(ipKey('2001:db9::1'));
	});

	test('keeps IPv4 addresses distinct', () => {
		expect(ipKey('192.0.2.1')).not.toBe(ipKey('192.0.2.2'));
	});
});

describe('CidrSet', () => {
	test('matches exact hosts and ranges', () => {
		const set = new CidrSet();
		set.add('192.0.2.10');
		set.add('10.0.0.0/8');
		set.add('2001:db8::/64');

		expect(set.has('192.0.2.10')).toBe(true);
		expect(set.has('192.0.2.11')).toBe(false);
		expect(set.has('10.42.7.3')).toBe(true);
		expect(set.has('11.0.0.1')).toBe(false);
		expect(set.has('2001:db8::abcd')).toBe(true);
		expect(set.has('2001:db9::1')).toBe(false);
		expect(set.size).toBe(3);
	});

	test('ignores invalid entries and family mismatches', () => {
		const set = new CidrSet();
		set.add('nope');
		set.add('10.0.0.0/99');
		set.add('::/0');

		expect(set.size).toBe(1);
		expect(set.has('0.0.0.0')).toBe(false);
		expect(set.has('2001:db8::1')).toBe(true);
	});
});
