import { Database } from 'bun:sqlite';
import { mkdirSync } from 'node:fs';
import { dirname } from 'node:path';
import { ipToBytes, parseIp, type ParsedIp } from './ip';

export interface CountryRow {
	family: 4 | 6;
	start: Uint8Array;
	end: Uint8Array;
	countryCode: string;
	countryName: string | null;
	continentCode: string | null;
}

export interface CountryLookup {
	countryCode: string;
	countryName: string | null;
	continentCode: string | null;
	networkEnd: Uint8Array;
}

export interface AsnRow {
	family: 4 | 6;
	start: Uint8Array;
	end: Uint8Array;
	asn: number;
	countryCode: string | null;
	name: string | null;
	org: string | null;
	domain: string | null;
}

export interface AsnLookup {
	asn: number;
	countryCode: string | null;
	name: string | null;
	org: string | null;
	domain: string | null;
}

export interface BadIpRecord {
	source: string;
	firstSeen: number;
	lastSeen: number;
	expiresAt: number;
	active: boolean;
}

export interface BadIpListItem {
	ip: string;
	active: boolean;
	firstSeen: number;
	lastSeen: number;
	expiresAt: number;
	sources: string[];
	activeSources: string[];
	records: BadIpRecord[];
	torSeen: boolean;
	asn: AsnLookup | null;
}

export interface BadIpListOptions {
	q?: string;
	source?: string;
	status?: 'all' | 'active' | 'expired';
	sort?: 'ip' | 'first_seen' | 'last_seen' | 'expires_at';
	dir?: 'asc' | 'desc';
	limit?: number;
	offset?: number;
	now?: number;
}

const SCHEMA = `
CREATE TABLE IF NOT EXISTS bad_ips (
	ip TEXT NOT NULL,
	source TEXT NOT NULL,
	first_seen INTEGER NOT NULL,
	last_seen INTEGER NOT NULL,
	expires_at INTEGER NOT NULL,
	PRIMARY KEY (ip, source)
);
CREATE INDEX IF NOT EXISTS idx_bad_ips_ip ON bad_ips(ip);
CREATE INDEX IF NOT EXISTS idx_bad_ips_expires ON bad_ips(expires_at);

CREATE TABLE IF NOT EXISTS tor_seen (
	ip TEXT PRIMARY KEY,
	first_seen INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS ip_country (
	family INTEGER NOT NULL,
	start BLOB NOT NULL,
	end BLOB NOT NULL,
	country_code TEXT NOT NULL,
	country_name TEXT,
	continent_code TEXT
);
CREATE INDEX IF NOT EXISTS idx_ip_country_range ON ip_country(family, start);

CREATE TABLE IF NOT EXISTS ip_asn (
	family INTEGER NOT NULL,
	start BLOB NOT NULL,
	end BLOB NOT NULL,
	asn INTEGER NOT NULL,
	country_code TEXT,
	name TEXT,
	org TEXT,
	domain TEXT
);
CREATE INDEX IF NOT EXISTS idx_ip_asn_range ON ip_asn(family, start);

CREATE TABLE IF NOT EXISTS meta (
	key TEXT PRIMARY KEY,
	value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS proxy_usage (
	day TEXT PRIMARY KEY,
	bytes INTEGER NOT NULL DEFAULT 0,
	requests INTEGER NOT NULL DEFAULT 0
);
`;

/** UTC calendar day (`YYYY-MM-DD`) used for the proxy daily data cap. */
export function utcDay(nowMs = Date.now()): string {
	return new Date(nowMs).toISOString().slice(0, 10);
}

function compareBytes(a: Uint8Array, b: Uint8Array): number {
	const length = Math.min(a.length, b.length);
	for (let i = 0; i < length; i++) {
		if (a[i] !== b[i]) return a[i] - b[i];
	}
	return a.length - b.length;
}

export function epochSeconds(now = Date.now()): number {
	return Math.floor(now / 1000);
}

/** SQLite-backed store shared by the HTTP API, harvesters and database importer. */
export class IpGuardDb {
	readonly db: Database;

	constructor(readonly path: string) {
		if (path !== ':memory:') mkdirSync(dirname(path), { recursive: true });
		this.db = new Database(path, { create: true });
		this.db.exec('PRAGMA journal_mode = WAL;');
		this.db.exec('PRAGMA synchronous = NORMAL;');
		this.db.exec('PRAGMA busy_timeout = 5000;');
		this.db.exec(SCHEMA);
	}

	close(): void {
		this.db.close();
	}

	// ---- bad IP lists -------------------------------------------------------

	/** Adds (or refreshes) a bad IP for a source and returns whether it was new. */
	recordBadIp(
		ip: string,
		source: string,
		ttlSeconds: number,
		now = epochSeconds()
	): { inserted: boolean; expiresAt: number } {
		const existing = this.db
			.query<{ first_seen: number }, [string, string]>(
				'SELECT first_seen FROM bad_ips WHERE ip = ? AND source = ?'
			)
			.get(ip, source);
		const expiresAt = now + ttlSeconds;
		if (existing) {
			this.db
				.query(
					'UPDATE bad_ips SET last_seen = ?, expires_at = ? WHERE ip = ? AND source = ?'
				)
				.run(now, expiresAt, ip, source);
			return { inserted: false, expiresAt };
		}
		this.db
			.query(
				'INSERT INTO bad_ips (ip, source, first_seen, last_seen, expires_at) VALUES (?, ?, ?, ?, ?)'
			)
			.run(ip, source, now, now, expiresAt);
		return { inserted: true, expiresAt };
	}

	/**
	 * Lists bad IPs grouped by address with search, source/status filters,
	 * sorting and pagination. Each item carries its per-source records, ASN
	 * info, Tor don't-use flag and active state.
	 */
	listBadIps(options: BadIpListOptions = {}): { items: BadIpListItem[]; total: number } {
		const q = (options.q ?? '').trim();
		const source = (options.source ?? '').trim();
		const status = options.status ?? 'all';
		const sort = options.sort ?? 'last_seen';
		const dir = options.dir === 'asc' ? 'ASC' : 'DESC';
		const limit = Math.min(100, Math.max(1, options.limit ?? 25));
		const offset = Math.max(0, options.offset ?? 0);
		const now = options.now ?? epochSeconds();

		const where: string[] = [];
		const whereParams: Array<string | number> = [];
		if (q !== '') {
			const escaped = q.replace(/[\\%_]/g, '\\$&');
			where.push("ip LIKE ? ESCAPE '\\'");
			whereParams.push(`%${escaped}%`);
		}
		if (source !== '') {
			where.push('EXISTS (SELECT 1 FROM bad_ips f WHERE f.ip = bad_ips.ip AND f.source = ?)');
			whereParams.push(source);
		}

		const having: string[] = [];
		const havingParams: number[] = [];
		if (status === 'active') {
			having.push('MAX(expires_at) > ?');
			havingParams.push(now);
		} else if (status === 'expired') {
			having.push('MAX(expires_at) <= ?');
			havingParams.push(now);
		}

		const whereSql = where.length > 0 ? `WHERE ${where.join(' AND ')}` : '';
		const havingSql = having.length > 0 ? `HAVING ${having.join(' AND ')}` : '';

		const total =
			this.db
				.query<{ count: number }, Array<string | number>>(
					`SELECT COUNT(*) AS count FROM (SELECT ip FROM bad_ips ${whereSql} GROUP BY ip ${havingSql})`
				)
				.get(...whereParams, ...havingParams)?.count ?? 0;

		const sortColumn: Record<string, string> = {
			ip: 'ip',
			first_seen: 'MIN(first_seen)',
			last_seen: 'MAX(last_seen)',
			expires_at: 'MAX(expires_at)'
		};
		const orderSql = sortColumn[sort] ?? sortColumn.last_seen;

		const rows = this.db
			.query<
				{ ip: string; first_seen: number; last_seen: number; expires_at: number },
				Array<string | number>
			>(
				`SELECT ip, MIN(first_seen) AS first_seen, MAX(last_seen) AS last_seen, MAX(expires_at) AS expires_at
				 FROM bad_ips ${whereSql}
				 GROUP BY ip ${havingSql}
				 ORDER BY ${orderSql} ${dir}, ip ASC
				 LIMIT ? OFFSET ?`
			)
			.all(...whereParams, ...havingParams, limit, offset);

		if (rows.length === 0) return { items: [], total };

		const ips = rows.map((row) => row.ip);
		const placeholders = ips.map(() => '?').join(',');

		const recordsByIp = new Map<string, BadIpRecord[]>();
		const recordRows = this.db
			.query<
				{ ip: string; source: string; first_seen: number; last_seen: number; expires_at: number },
				string[]
			>(
				`SELECT ip, source, first_seen, last_seen, expires_at
				 FROM bad_ips WHERE ip IN (${placeholders}) ORDER BY source`
			)
			.all(...ips);
		for (const row of recordRows) {
			const list = recordsByIp.get(row.ip) ?? [];
			list.push({
				source: row.source,
				firstSeen: row.first_seen,
				lastSeen: row.last_seen,
				expiresAt: row.expires_at,
				active: row.expires_at > now
			});
			recordsByIp.set(row.ip, list);
		}

		const torSeenRows = this.db
			.query<{ ip: string }, string[]>(`SELECT ip FROM tor_seen WHERE ip IN (${placeholders})`)
			.all(...ips);
		const torSeenSet = new Set(torSeenRows.map((row) => row.ip));

		const items: BadIpListItem[] = rows.map((row) => {
			const records = recordsByIp.get(row.ip) ?? [];
			const parsed = parseIp(row.ip);
			return {
				ip: row.ip,
				active: row.expires_at > now,
				firstSeen: row.first_seen,
				lastSeen: row.last_seen,
				expiresAt: row.expires_at,
				sources: records.map((record) => record.source),
				activeSources: records.filter((record) => record.active).map((record) => record.source),
				records,
				torSeen: torSeenSet.has(row.ip),
				asn: parsed ? this.lookupAsn(parsed) : null
			};
		});

		return { items, total };
	}

	activeBadSources(ip: string, now = epochSeconds()): string[] {
		return this.db
			.query<{ source: string }, [string, number]>(
				'SELECT source FROM bad_ips WHERE ip = ? AND expires_at > ? ORDER BY source'
			)
			.all(ip, now)
			.map((row) => row.source);
	}

	/** Every bad-IP record for an address, active or expired. */
	badRecords(
		ip: string,
		now = epochSeconds()
	): Array<{ source: string; firstSeen: number; lastSeen: number; expiresAt: number; active: boolean }> {
		return this.db
			.query<
				{ source: string; first_seen: number; last_seen: number; expires_at: number },
				[string]
			>(
				'SELECT source, first_seen, last_seen, expires_at FROM bad_ips WHERE ip = ? ORDER BY source'
			)
			.all(ip)
			.map((row) => ({
				source: row.source,
				firstSeen: row.first_seen,
				lastSeen: row.last_seen,
				expiresAt: row.expires_at,
				active: row.expires_at > now
			}));
	}

	cleanupExpired(now = epochSeconds()): number {
		const result = this.db
			.query('DELETE FROM bad_ips WHERE expires_at <= ?')
			.run(now);
		return result.changes;
	}

	// ---- permanent Tor don't-use list --------------------------------------

	/** True when this exit IP was already discovered by the Tor harvester. */
	isTorSeen(ip: string): boolean {
		return (
			this.db.query<{ ip: string }, [string]>('SELECT ip FROM tor_seen WHERE ip = ?').get(ip) !==
			null
		);
	}

	/** Adds to the permanent don't-use list; returns false when already present. */
	markTorSeen(ip: string, now = epochSeconds()): boolean {
		const result = this.db
			.query('INSERT OR IGNORE INTO tor_seen (ip, first_seen) VALUES (?, ?)')
			.run(ip, now);
		return result.changes > 0;
	}

	// ---- iplocate lookups ---------------------------------------------------

	lookupCountry(ip: ParsedIp): CountryLookup | null {
		const bytes = ipToBytes(ip);
		const row = this.db
			.query<
				{
					end: Uint8Array;
					country_code: string;
					country_name: string | null;
					continent_code: string | null;
				},
				[number, Uint8Array, Uint8Array]
			>(
				`SELECT end, country_code, country_name, continent_code
				 FROM ip_country
				 WHERE family = ? AND start <= ? AND end >= ?
				 ORDER BY start DESC LIMIT 1`
			)
			.get(ip.bits === 32 ? 4 : 6, bytes, bytes);

		if (!row) return null;
		return {
			countryCode: row.country_code,
			countryName: row.country_name,
			continentCode: row.continent_code,
			networkEnd: row.end
		};
	}

	lookupAsn(ip: ParsedIp): AsnLookup | null {
		const bytes = ipToBytes(ip);
		const row = this.db
			.query<
				{
					asn: number;
					country_code: string | null;
					name: string | null;
					org: string | null;
					domain: string | null;
				},
				[number, Uint8Array, Uint8Array]
			>(
				`SELECT asn, country_code, name, org, domain
				 FROM ip_asn
				 WHERE family = ? AND start <= ? AND end >= ?
				 ORDER BY start DESC LIMIT 1`
			)
			.get(ip.bits === 32 ? 4 : 6, bytes, bytes);

		if (!row) return null;
		return {
			asn: row.asn,
			countryCode: row.country_code,
			name: row.name,
			org: row.org,
			domain: row.domain
		};
	}

	// ---- meta ---------------------------------------------------------------

	getMeta(key: string): string | null {
		const row = this.db
			.query<{ value: string }, [string]>('SELECT value FROM meta WHERE key = ?')
			.get(key);
		return row?.value ?? null;
	}

	setMeta(key: string, value: string | number): void {
		this.db
			.query(
				'INSERT INTO meta (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value'
			)
			.run(key, String(value));
	}

	// ---- proxy daily usage ------------------------------------------------

	getProxyUsage(day: string): { day: string; bytes: number; requests: number } {
		const row = this.db
			.query<{ bytes: number; requests: number }, [string]>(
				'SELECT bytes, requests FROM proxy_usage WHERE day = ?'
			)
			.get(day);
		return { day, bytes: row?.bytes ?? 0, requests: row?.requests ?? 0 };
	}

	addProxyUsage(day: string, bytes: number, requests = 1): void {
		this.db
			.query(
				`INSERT INTO proxy_usage (day, bytes, requests) VALUES (?, ?, ?)
				 ON CONFLICT(day) DO UPDATE SET
					bytes = bytes + excluded.bytes,
					requests = requests + excluded.requests`
			)
			.run(day, Math.max(0, Math.floor(bytes)), requests);
	}

	// ---- staging tables used by the daily import ---------------------------

	resetCountryStaging(): void {
		this.db.exec('DROP TABLE IF EXISTS ip_country_import;');
		this.db.exec(`
			CREATE TABLE ip_country_import (
				family INTEGER NOT NULL,
				start BLOB NOT NULL,
				end BLOB NOT NULL,
				country_code TEXT NOT NULL,
				country_name TEXT,
				continent_code TEXT
			);
		`);
	}

	insertCountryBatch(rows: CountryRow[]): void {
		if (rows.length === 0) return;
		const insert = this.db.prepare(
			'INSERT INTO ip_country_import (family, start, end, country_code, country_name, continent_code) VALUES (?, ?, ?, ?, ?, ?)'
		);
		const run = this.db.transaction((batch: CountryRow[]) => {
			for (const row of batch) {
				insert.run(
					row.family,
					row.start,
					row.end,
					row.countryCode,
					row.countryName,
					row.continentCode
				);
			}
		});
		run(rows);
	}

	swapCountryStaging(): void {
		const swap = this.db.transaction(() => {
			this.db.exec('DROP TABLE IF EXISTS ip_country;');
			this.db.exec('ALTER TABLE ip_country_import RENAME TO ip_country;');
			this.db.exec(
				'CREATE INDEX IF NOT EXISTS idx_ip_country_range ON ip_country(family, start);'
			);
		});
		swap();
	}

	dropCountryStaging(): void {
		this.db.exec('DROP TABLE IF EXISTS ip_country_import;');
	}

	resetAsnStaging(): void {
		this.db.exec('DROP TABLE IF EXISTS ip_asn_import;');
		this.db.exec(`
			CREATE TABLE ip_asn_import (
				family INTEGER NOT NULL,
				start BLOB NOT NULL,
				end BLOB NOT NULL,
				asn INTEGER NOT NULL,
				country_code TEXT,
				name TEXT,
				org TEXT,
				domain TEXT
			);
		`);
	}

	insertAsnBatch(rows: AsnRow[]): void {
		if (rows.length === 0) return;
		const insert = this.db.prepare(
			'INSERT INTO ip_asn_import (family, start, end, asn, country_code, name, org, domain) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
		);
		const run = this.db.transaction((batch: AsnRow[]) => {
			for (const row of batch) {
				insert.run(
					row.family,
					row.start,
					row.end,
					row.asn,
					row.countryCode,
					row.name,
					row.org,
					row.domain
				);
			}
		});
		run(rows);
	}

	swapAsnStaging(): void {
		const swap = this.db.transaction(() => {
			this.db.exec('DROP TABLE IF EXISTS ip_asn;');
			this.db.exec('ALTER TABLE ip_asn_import RENAME TO ip_asn;');
			this.db.exec('CREATE INDEX IF NOT EXISTS idx_ip_asn_range ON ip_asn(family, start);');
		});
		swap();
	}

	dropAsnStaging(): void {
		this.db.exec('DROP TABLE IF EXISTS ip_asn_import;');
	}

	// ---- stats --------------------------------------------------------------

	stats(now = epochSeconds()) {
		const badBySource = this.db
			.query<{ source: string; count: number }, [number]>(
				'SELECT source, COUNT(*) AS count FROM bad_ips WHERE expires_at > ? GROUP BY source ORDER BY source'
			)
			.all(now);
		const badActive = badBySource.reduce((sum, row) => sum + row.count, 0);
		const badTotal = this.db.query<{ count: number }, []>('SELECT COUNT(*) AS count FROM bad_ips').get()!.count;
		const torSeen =
			this.db.query<{ count: number }, []>('SELECT COUNT(*) AS count FROM tor_seen').get()!.count;
		const countryRows =
			this.db.query<{ count: number }, []>('SELECT COUNT(*) AS count FROM ip_country').get()!.count;
		const asnRows =
			this.db.query<{ count: number }, []>('SELECT COUNT(*) AS count FROM ip_asn').get()!.count;
		const sources = this.db
			.query<{ source: string }, []>('SELECT DISTINCT source FROM bad_ips ORDER BY source')
			.all()
			.map((row) => row.source);

		return {
			badIps: { active: badActive, total: badTotal, bySource: Object.fromEntries(badBySource.map((row) => [row.source, row.count])) },
			sources,
			torSeen,
			countryRows,
			asnRows,
			proxyUsageToday: this.getProxyUsage(utcDay(now * 1000)),
			meta: {
				countryImportedAt: this.getMeta('country_imported_at'),
				countryFile: this.getMeta('country_file'),
				asnImportedAt: this.getMeta('asn_imported_at'),
				asnFile: this.getMeta('asn_file')
			}
		};
	}
}

// Kept exported for tests and callers that compare stored network bounds.
export { compareBytes };
