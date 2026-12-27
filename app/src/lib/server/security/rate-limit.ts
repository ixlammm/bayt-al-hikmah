/** A token bucket: `points` requests per `windowMs`, refilling continuously. */
export interface LimitRule {
	points: number;
	windowMs: number;
}

export interface LimitResult {
	allowed: boolean;
	/** Whole seconds until one more request is allowed. */
	retryAfterSeconds: number;
	remaining: number;
}

interface Bucket {
	tokens: number;
	updatedAt: number;
}

/**
 * In-memory per-key token buckets.
 *
 * This is intentionally process-local: one SvelteKit instance needs no extra
 * infrastructure, and CrowdSec is the shared, cross-instance layer. If the app
 * is ever scaled horizontally, move this to Redis or let the edge enforce it.
 */
export class TokenBucketLimiter {
	private buckets = new Map<string, Bucket>();
	private lastSweep = 0;

	constructor(private readonly now: () => number = Date.now) {}

	consume(key: string, rule: LimitRule, now = this.now()): LimitResult {
		const refillPerMs = rule.points / rule.windowMs;
		let bucket = this.buckets.get(key);

		if (!bucket) {
			bucket = { tokens: rule.points, updatedAt: now };
			this.buckets.set(key, bucket);
		} else {
			const elapsed = Math.max(0, now - bucket.updatedAt);
			bucket.tokens = Math.min(rule.points, bucket.tokens + elapsed * refillPerMs);
			bucket.updatedAt = now;
		}

		this.sweep(now, rule.windowMs);

		if (bucket.tokens >= 1) {
			bucket.tokens -= 1;
			return { allowed: true, retryAfterSeconds: 0, remaining: Math.floor(bucket.tokens) };
		}

		const waitMs = (1 - bucket.tokens) / refillPerMs;
		return {
			allowed: false,
			retryAfterSeconds: Math.max(1, Math.ceil(waitMs / 1000)),
			remaining: 0
		};
	}

	/** Drops buckets that have had time to refill completely. */
	private sweep(now: number, windowMs: number): void {
		if (now - this.lastSweep < 60_000 && this.buckets.size < 10_000) return;
		this.lastSweep = now;

		for (const [key, bucket] of this.buckets) {
			if (now - bucket.updatedAt >= windowMs) this.buckets.delete(key);
		}
	}

	get size(): number {
		return this.buckets.size;
	}

	reset(): void {
		this.buckets.clear();
		this.lastSweep = 0;
	}
}
