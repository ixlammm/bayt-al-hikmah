/**
 * IP parsing and matching used by the request firewall.
 *
 * Everything here is pure and has no SvelteKit imports so it can be unit tested
 * with `bun test`.
 */

export interface ParsedIp {
	/** 32 for IPv4, 128 for IPv6. */
	bits: 32 | 128;
	value: bigint;
}

/** Strips brackets, ports and zone ids that can appear in forwarding headers. */
function clean(input: string): string {
	let value = input.trim();

	if (value.startsWith('[')) {
		const end = value.indexOf(']');
		if (end !== -1) value = value.slice(1, end);
	} else if (value.includes(':') && value.split(':').length === 2 && value.includes('.')) {
		// `1.2.3.4:5678` — only for IPv4; a bare IPv6 always has more colons.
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

	// An embedded IPv4 tail (`::ffff:192.0.2.1`) becomes two hex groups.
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

export function parseIp(input: string): ParsedIp | null {
	const value = clean(input);
	if (!value) return null;

	if (value.includes(':')) {
		const parsed = parseIpv6(value);
		return parsed === null ? null : { bits: 128, value: parsed };
	}

	const parsed = parseIpv4(value);
	return parsed === null ? null : { bits: 32, value: parsed };
}

export function isIp(input: string): boolean {
	return parseIp(input) !== null;
}

/**
 * Rate-limit key for an address. IPv6 is grouped by /64 because a single
 * subscriber usually owns a whole /64 and can rotate the host part for free.
 */
export function ipKey(input: string): string {
	const parsed = parseIp(input);
	if (parsed === null) return input;

	if (parsed.bits === 32) return `v4:${parsed.value.toString(16)}`;

	const network = (parsed.value >> 64n) << 64n;
	return `v6:${network.toString(16)}/64`;
}

/** Immutable set of CIDR networks with O(prefix lengths) lookup. */
export class CidrSet {
	private networks = new Map<string, Set<bigint>>();

	add(cidr: string): void {
		const slash = cidr.indexOf('/');
		const address = slash === -1 ? cidr : cidr.slice(0, slash);
		const parsed = parseIp(address);
		if (parsed === null) return;

		const prefix = slash === -1 ? parsed.bits : Number(cidr.slice(slash + 1));
		if (!Number.isInteger(prefix) || prefix < 0 || prefix > parsed.bits) return;

		const hostBits = BigInt(parsed.bits - prefix);
		const network = (parsed.value >> hostBits) << hostBits;
		const key = `${parsed.bits}:${prefix}`;

		const bucket = this.networks.get(key);
		if (bucket) bucket.add(network);
		else this.networks.set(key, new Set([network]));
	}

	has(input: string): boolean {
		const parsed = parseIp(input);
		if (parsed === null) return false;

		for (const [key, bucket] of this.networks) {
			const [bits, prefix] = key.split(':').map(Number);
			if (bits !== parsed.bits) continue;

			const network = (parsed.value >> BigInt(bits - prefix)) << BigInt(bits - prefix);
			if (bucket.has(network)) return true;
		}

		return false;
	}

	clear(): void {
		this.networks.clear();
	}

	get size(): number {
		let size = 0;
		for (const bucket of this.networks.values()) size += bucket.size;
		return size;
	}
}
