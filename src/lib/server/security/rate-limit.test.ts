import { describe, expect, test } from 'bun:test';
import { TokenBucketLimiter } from './rate-limit';

describe('TokenBucketLimiter', () => {
	test('allows a burst then blocks', () => {
		let now = 0;
		const limiter = new TokenBucketLimiter(() => now);
		const rule = { points: 3, windowMs: 3000 };

		expect(limiter.consume('a', rule).allowed).toBe(true);
		expect(limiter.consume('a', rule).allowed).toBe(true);
		expect(limiter.consume('a', rule).allowed).toBe(true);

		const blocked = limiter.consume('a', rule);
		expect(blocked.allowed).toBe(false);
		expect(blocked.retryAfterSeconds).toBe(1);
	});

	test('refills continuously', () => {
		let now = 0;
		const limiter = new TokenBucketLimiter(() => now);
		const rule = { points: 1, windowMs: 1000 };

		expect(limiter.consume('a', rule).allowed).toBe(true);
		expect(limiter.consume('a', rule).allowed).toBe(false);

		now += 500;
		expect(limiter.consume('a', rule).allowed).toBe(false);

		now += 500;
		expect(limiter.consume('a', rule).allowed).toBe(true);
	});

	test('keeps keys independent', () => {
		const limiter = new TokenBucketLimiter(() => 0);
		const rule = { points: 1, windowMs: 60_000 };

		expect(limiter.consume('a', rule).allowed).toBe(true);
		expect(limiter.consume('a', rule).allowed).toBe(false);
		expect(limiter.consume('b', rule).allowed).toBe(true);
	});

	test('sweeps idle keys', () => {
		let now = 0;
		const limiter = new TokenBucketLimiter(() => now);
		const rule = { points: 1, windowMs: 1000 };

		limiter.consume('old', rule);
		expect(limiter.size).toBe(1);

		now += 120_000;
		limiter.consume('new', rule);
		expect(limiter.size).toBe(1);
	});
});
