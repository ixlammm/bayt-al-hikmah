/**
 * IP parsing, CIDR math and helpers shared by lookups, harvesting and import.
 * Pure functions (no I/O) so they are easy to unit test.
 */

export interface ParsedIp {
	/** 32 for IPv4, 128 for IPv6. */
	bits: 32 | 128;
	value: bigint;
}

export interface ParsedCidr {
	bits: 32 | 128;
	start: bigint;
	end: bigint;
}

function clean(input: string): string {
	let value = input.trim();

	if (value.startsWith('[')) {
		const end = value.indexOf(']');
		if (end !== -1) value = value.slice(1, end);
	} else if (value.includes(':') && value.split(':').length === 2 && value.includes('.')) {
		// `1.2.3.4:5678` — only IPv4; a bare IPv6 always has more colons.
		value = value.slice(0, value.lastIndexOf(':'));
	}

	const zone = value.indexOf('%');
	if (zone !== -1) value = value.slice(0, zone);

	return value;
}

export function parseIpv4(input: string): bigint | null {
	const parts = input.split('.');
	if (parts.length !== 4) return null;

	let value = 0n;
	for (const part of parts) {
		if (!/^\d{1,3}$/.test(part)) return null;
		const octet = Number(part);
		if (octet > 255) return null;
		value = (value << 8n) | BigInt(octet);
	}
	return value;
}

export function parseIpv6(input: string): bigint | null {
	let value = input;

	if (value.includes('.')) {
		const colon = value.lastIndexOf(':');
		if (colon === -1) return null;
		const ipv4 = parseIpv4(value.slice(colon + 1));
		if (ipv4 === null) return null;
		const high = (ipv4 >> 16n).toString(16);
		const low = (ipv4 & 0xffffn).toString(16);
		value = `${value.slice(0, colon + 1)}${high}:${low}`;
	}

	const compressed = value.includes('::');
	const pieces = value.split('::');
	if (pieces.length > 2) return null;

	const head = pieces[0] ? pieces[0].split(':') : [];
	const tail = pieces[1] ? pieces[1].split(':') : [];
	const groups = compressed ? [...head, ...tail] : head;

	if (groups.length > 8) return null;
	if (!compressed && groups.length !== 8) return null;

	const expanded = compressed
		? [...head, ...Array<string>(8 - groups.length).fill('0'), ...tail]
		: groups;

	if (expanded.length !== 8) return null;

	let result = 0n;
	for (const group of expanded) {
		if (!/^[0-9a-fA-F]{1,4}$/.test(group)) return null;
		result = (result << 16n) | BigInt(parseInt(group, 16));
	}
	return result;
}

/** Parses IPv4 and IPv6, folding IPv4-mapped IPv6 (`::ffff:1.2.3.4`) to IPv4. */
export function parseIp(input: string): ParsedIp | null {
	const value = clean(input);
	if (!value) return null;

	if (value.includes(':')) {
		const parsed = parseIpv6(value);
		if (parsed === null) return null;
		if (parsed >> 32n === 0xffffn) return { bits: 32, value: parsed & 0xffffffffn };
		return { bits: 128, value: parsed };
	}

	const parsed = parseIpv4(value);
	return parsed === null ? null : { bits: 32, value: parsed };
}

export function isIp(input: string): boolean {
	return parseIp(input) !== null;
}

export function formatIp(ip: ParsedIp): string {
	if (ip.bits === 32) {
		return [24n, 16n, 8n, 0n].map((shift) => Number((ip.value >> shift) & 0xffn)).join('.');
	}
	const groups: string[] = [];
	for (let i = 7; i >= 0; i--) groups.push(((ip.value >> BigInt(i * 16)) & 0xffffn).toString(16));
	return groups.join(':');
}

/** Big-endian bytes used as fixed-width BLOB keys in SQLite. */
export function ipToBytes(ip: ParsedIp): Uint8Array {
	const length = ip.bits === 32 ? 4 : 16;
	const bytes = new Uint8Array(length);
	let value = ip.value;
	for (let i = length - 1; i >= 0; i--) {
		bytes[i] = Number(value & 0xffn);
		value >>= 8n;
	}
	return bytes;
}

export function bigintToBytes(value: bigint, length: number): Uint8Array {
	const bytes = new Uint8Array(length);
	let current = value;
	for (let i = length - 1; i >= 0; i--) {
		bytes[i] = Number(current & 0xffn);
		current >>= 8n;
	}
	return bytes;
}

export function parseCidr(cidr: string): ParsedCidr | null {
	const slash = cidr.indexOf('/');
	const address = (slash === -1 ? cidr : cidr.slice(0, slash)).trim();
	const parsed = parseIp(address);
	if (parsed === null) return null;

	const bits = parsed.bits;
	const prefix = slash === -1 ? bits : Number(cidr.slice(slash + 1));
	if (!Number.isInteger(prefix) || prefix < 0 || prefix > bits) return null;

	const hostBits = BigInt(bits - prefix);
	const start = (parsed.value >> hostBits) << hostBits;
	const end = start | ((1n << hostBits) - 1n);
	return { bits, start, end };
}

export function cidrRangeBytes(cidr: ParsedCidr): {
	family: 4 | 6;
	start: Uint8Array;
	end: Uint8Array;
} {
	const length = cidr.bits === 32 ? 4 : 16;
	return {
		family: cidr.bits === 32 ? 4 : 6,
		start: bigintToBytes(cidr.start, length),
		end: bigintToBytes(cidr.end, length)
	};
}

export function ipInCidr(ip: ParsedIp, cidr: ParsedCidr): boolean {
	return ip.bits === cidr.bits && ip.value >= cidr.start && ip.value <= cidr.end;
}

const PRIVATE_RANGES = [
	// IPv4 loopback, private, link-local and shared/CGNAT (also used by Tailscale).
	'0.0.0.0/8',
	'10.0.0.0/8',
	'100.64.0.0/10',
	'127.0.0.0/8',
	'169.254.0.0/16',
	'172.16.0.0/12',
	'192.168.0.0/16',
	// IPv6 loopback, unique local and link-local.
	'::1/128',
	'fc00::/7',
	'fe80::/10'
].map((cidr) => parseCidr(cidr)!);

/** Loopback, RFC1918, CGNAT/Tailscale, link-local and ULA addresses. */
export function isPrivateIp(ip: ParsedIp): boolean {
	return PRIVATE_RANGES.some((range) => ipInCidr(ip, range));
}
