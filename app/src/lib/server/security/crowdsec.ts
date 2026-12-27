import { CidrSet } from './ip';

export interface CrowdSecOptions {
	/** Base URL of the local API, e.g. `http://crowdsec:8080`. */
	lapiUrl: string;
	/** Bouncer API key created with `cscli bouncers add`. */
	apiKey: string;
	/** How often the decision list is refreshed. */
	intervalMs?: number;
	/** Timeout for a single local API call. */
	timeoutMs?: number;
	/** Injection point for tests. */
	fetchImpl?: typeof fetch;
	log?: (message: string) => void;
}

interface Decision {
	scope?: string;
	type?: string;
	value?: string;
}

/**
 * A minimal CrowdSec local-API bouncer.
 *
 * The full decision list is pulled and replaced atomically on success. That
 * avoids the known stream-mode failure where an empty snapshot can be returned
 * when the local database is unavailable, which would otherwise lift every ban.
 */
export class CrowdSecBouncer {
	private blocked = new CidrSet();
	private timer: ReturnType<typeof setInterval> | undefined;
	private inFlight: Promise<void> | undefined;
	private loaded = false;
	private lastError: string | undefined;
	private loggedError: string | undefined;

	constructor(private readonly options: CrowdSecOptions) {}

	get ready(): boolean {
		return this.loaded;
	}

	get count(): number {
		return this.blocked.size;
	}

	get error(): string | undefined {
		return this.lastError;
	}

	isBlocked(ip: string): boolean {
		return this.blocked.has(ip);
	}

	start(): void {
		if (this.timer) return;

		const interval = this.options.intervalMs ?? 30_000;
		void this.refresh();
		this.timer = setInterval(() => void this.refresh(), interval);

		// Don't keep a development process alive just for the poller.
		this.timer.unref?.();
	}

	stop(): void {
		if (this.timer) clearInterval(this.timer);
		this.timer = undefined;
	}

	/** Fetches the current ban list. Safe to call concurrently. */
	refresh(): Promise<void> {
		this.inFlight ??= this.fetchDecisions().finally(() => {
			this.inFlight = undefined;
		});
		return this.inFlight;
	}

	private async fetchDecisions(): Promise<void> {
		const { lapiUrl, apiKey, timeoutMs = 4_000 } = this.options;
		const url = `${lapiUrl.replace(/\/$/, '')}/v1/decisions?scope=ip,range&type=ban`;
		const fetchImpl = this.options.fetchImpl ?? fetch;

		try {
			const response = await fetchImpl(url, {
				headers: { 'x-api-key': apiKey, accept: 'application/json' },
				signal: AbortSignal.timeout(timeoutMs)
			});

			if (!response.ok) {
				throw new Error(`local API returned ${response.status}`);
			}

			const data: unknown = await response.json();
			if (data === null) {
				// The local API answers `null` when there is no decision at all.
				this.replace([]);
				return;
			}

			if (!Array.isArray(data)) throw new Error('unexpected local API payload');
			this.replace(data as Decision[]);
		} catch (error) {
			this.lastError = error instanceof Error ? error.message : String(error);
			// A wrong key would otherwise log every poll interval.
			if (this.lastError !== this.loggedError) {
				this.loggedError = this.lastError;
				this.options.log?.(`bayt-al-hikmah-security crowdsec refresh failed: ${this.lastError}`);
			}
		}
	}

	private replace(decisions: Decision[]): void {
		const next = new CidrSet();
		let skipped = 0;

		for (const decision of decisions) {
			const scope = decision.scope?.toLowerCase();
			const type = decision.type?.toLowerCase();
			if (type !== 'ban' || (scope !== 'ip' && scope !== 'range')) {
				skipped += 1;
				continue;
			}
			if (decision.value) next.add(decision.value);
		}

		const changed = next.size !== this.blocked.size;
		this.blocked = next;
		this.loaded = true;
		this.lastError = undefined;
		this.loggedError = undefined;

		if (changed) {
			this.options.log?.(
				`bayt-al-hikmah-security crowdsec decisions=${next.size} ignored=${skipped}`
			);
		}
	}
}
