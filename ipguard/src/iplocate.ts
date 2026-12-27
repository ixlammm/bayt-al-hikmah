import { mkdirSync, statSync } from 'node:fs';
import { dirname } from 'node:path';
import type { Config } from './config';
import { epochSeconds, type AsnRow, type CountryRow, type IpGuardDb } from './db';
import { cidrRangeBytes, parseCidr } from './ip';
import type { Logger } from './logger';

export interface ImportDeps {
	fetchImpl?: typeof fetch;
	logger: Logger;
	now?: () => number;
}

export interface ImportSummary {
	countryRows: number;
	asnRows: number;
	countryFile: string | null;
	asnFile: string | null;
}

/** Minimal RFC 4180-style line splitter for the iplocate CSV files. */
export function parseCsvLine(line: string): string[] {
	const fields: string[] = [];
	let current = '';
	let inQuotes = false;

	for (let i = 0; i < line.length; i++) {
		const char = line[i];
		if (inQuotes) {
			if (char === '"') {
				if (line[i + 1] === '"') {
					current += '"';
					i++;
				} else {
					inQuotes = false;
				}
			} else {
				current += char;
			}
		} else if (char === '"') {
			inQuotes = true;
		} else if (char === ',') {
			fields.push(current);
			current = '';
		} else {
			current += char;
		}
	}
	fields.push(current);
	return fields;
}

export async function* readLines(stream: ReadableStream<Uint8Array>): AsyncGenerator<string> {
	const reader = stream.getReader();
	const decoder = new TextDecoder();
	let buffer = '';

	try {
		while (true) {
			const { done, value } = await reader.read();
			if (done) break;
			buffer += decoder.decode(value, { stream: true });
			let newline: number;
			while ((newline = buffer.indexOf('\n')) !== -1) {
				let line = buffer.slice(0, newline);
				buffer = buffer.slice(newline + 1);
				if (line.endsWith('\r')) line = line.slice(0, -1);
				yield line;
			}
		}
		buffer += decoder.decode();
		if (buffer.length > 0) yield buffer.replace(/\r$/, '');
	} finally {
		reader.releaseLock();
	}
}

function columnIndex(header: string[], name: string): number {
	const index = header.indexOf(name);
	if (index === -1) throw new Error(`missing CSV column: ${name}`);
	return index;
}

export async function importCountryFromStream(
	stream: ReadableStream<Uint8Array>,
	db: IpGuardDb,
	logger: Logger
): Promise<number> {
	db.resetCountryStaging();
	let total = 0;

	try {
		const lines = readLines(stream);
		const headerLine = await lines.next();
		if (headerLine.done) throw new Error('empty country CSV');
		const header = parseCsvLine(headerLine.value);
		const iNetwork = columnIndex(header, 'network');
		const iCountryCode = columnIndex(header, 'country_code');
		const iCountryName = header.indexOf('country_name');
		const iContinent = header.indexOf('continent_code');

		let batch: CountryRow[] = [];
		for await (const line of lines) {
			if (!line) continue;
			const fields = parseCsvLine(line);
			const range = parseCidr(fields[iNetwork] ?? '');
			const countryCode = (fields[iCountryCode] ?? '').trim().toUpperCase();
			if (!range || !countryCode) continue;
			const { family, start, end } = cidrRangeBytes(range);
			batch.push({
				family,
				start,
				end,
				countryCode,
				countryName: iCountryName >= 0 ? (fields[iCountryName] ?? '').trim() || null : null,
				continentCode: iContinent >= 0 ? (fields[iContinent] ?? '').trim() || null : null
			});
			total++;
			if (batch.length >= 20_000) {
				db.insertCountryBatch(batch);
				batch = [];
				logger.info(`iplocate country import progress rows=${total}`);
			}
		}
		db.insertCountryBatch(batch);
		if (total < 100) throw new Error(`country CSV has only ${total} usable rows`);
		db.swapCountryStaging();
		return total;
	} catch (error) {
		db.dropCountryStaging();
		throw error;
	}
}

export async function importAsnFromStream(
	stream: ReadableStream<Uint8Array>,
	db: IpGuardDb,
	logger: Logger
): Promise<number> {
	db.resetAsnStaging();
	let total = 0;

	try {
		const lines = readLines(stream);
		const headerLine = await lines.next();
		if (headerLine.done) throw new Error('empty ASN CSV');
		const header = parseCsvLine(headerLine.value);
		const iNetwork = columnIndex(header, 'network');
		const iAsn = columnIndex(header, 'asn');
		const iCountryCode = header.indexOf('country_code');
		const iName = header.indexOf('name');
		const iOrg = header.indexOf('org');
		const iDomain = header.indexOf('domain');

		let batch: AsnRow[] = [];
		for await (const line of lines) {
			if (!line) continue;
			const fields = parseCsvLine(line);
			const range = parseCidr(fields[iNetwork] ?? '');
			const asn = Number((fields[iAsn] ?? '').trim());
			if (!range || !Number.isInteger(asn) || asn <= 0) continue;
			const { family, start, end } = cidrRangeBytes(range);
			batch.push({
				family,
				start,
				end,
				asn,
				countryCode: iCountryCode >= 0 ? (fields[iCountryCode] ?? '').trim().toUpperCase() || null : null,
				name: iName >= 0 ? (fields[iName] ?? '').trim() || null : null,
				org: iOrg >= 0 ? (fields[iOrg] ?? '').trim() || null : null,
				domain: iDomain >= 0 ? (fields[iDomain] ?? '').trim() || null : null
			});
			total++;
			if (batch.length >= 20_000) {
				db.insertAsnBatch(batch);
				batch = [];
				logger.info(`iplocate asn import progress rows=${total}`);
			}
		}
		db.insertAsnBatch(batch);
		if (total < 100) throw new Error(`ASN CSV has only ${total} usable rows`);
		db.swapAsnStaging();
		return total;
	} catch (error) {
		db.dropAsnStaging();
		throw error;
	}
}

async function downloadZip(
	url: string,
	path: string,
	fetchImpl: typeof fetch,
	logger: Logger
): Promise<number> {
	mkdirSync(dirname(path), { recursive: true });
	logger.info(`iplocate downloading ${url.replace(/apikey=[^&]+/, 'apikey=***')}`);
	const response = await fetchImpl(url, {
		redirect: 'follow',
		headers: { accept: 'application/zip,application/octet-stream,*/*' },
		signal: AbortSignal.timeout(5 * 60_000)
	});
	if (!response.ok) {
		throw new Error(`download failed: HTTP ${response.status} ${response.statusText}`);
	}
	const bytes = new Uint8Array(await response.arrayBuffer());
	if (bytes.byteLength < 10_000) throw new Error(`download too small (${bytes.byteLength} bytes)`);
	await Bun.write(path, bytes);
	return statSync(path).size;
}

function zipEntryName(zipPath: string): string | null {
	const result = Bun.spawnSync({ cmd: ['unzip', '-Z1', zipPath], stdout: 'pipe', stderr: 'pipe' });
	if (result.exitCode !== 0) return null;
	const first = result.stdout.toString().split('\n').map((line) => line.trim()).find(Boolean);
	return first ?? null;
}

async function unzipStream(
	zipPath: string,
	db: IpGuardDb,
	kind: 'country' | 'asn',
	logger: Logger
): Promise<number> {
	const proc = Bun.spawn({
		cmd: ['unzip', '-p', zipPath],
		stdout: 'pipe',
		stderr: 'pipe'
	});
	const stdout = proc.stdout as ReadableStream<Uint8Array>;
	try {
		const count =
			kind === 'country'
				? await importCountryFromStream(stdout, db, logger)
				: await importAsnFromStream(stdout, db, logger);
		const exitCode = await proc.exited;
		if (exitCode !== 0) {
			const stderr = await new Response(proc.stderr as ReadableStream).text();
			throw new Error(`unzip failed (${exitCode}): ${stderr.slice(0, 300)}`);
		}
		return count;
	} catch (error) {
		try {
			proc.kill();
		} catch {
			// already exited
		}
		throw error;
	}
}

/** Downloads both iplocate CSV databases and swaps them into the live tables. */
export async function runIplocateImport(
	db: IpGuardDb,
	config: Config,
	deps: ImportDeps
): Promise<ImportSummary> {
	const logger = deps.logger;
	const fetchImpl = deps.fetchImpl ?? fetch;
	const now = deps.now ?? Date.now;

	if (!config.iplocateApiKey) throw new Error('IPLOCATE_API_KEY is not set');

	const downloadsDir = `${config.dataDir.replace(/\/$/, '')}/downloads`;
	const datasets: Array<{ kind: 'country' | 'asn'; download: string }> = [
		{ kind: 'country', download: 'ip-to-country.csv' },
		{ kind: 'asn', download: 'ip-to-asn.csv' }
	];

	const result: ImportSummary = {
		countryRows: 0,
		asnRows: 0,
		countryFile: null,
		asnFile: null
	};

	for (const dataset of datasets) {
		const zipPath = `${downloadsDir}/${dataset.kind}.zip`;
		const url = `${config.iplocateBaseUrl}/download/${dataset.download}?variant=daily&apikey=${encodeURIComponent(config.iplocateApiKey)}`;

		const startedAt = now();
		const bytes = await downloadZip(url, zipPath, fetchImpl, logger);
		const entryName = zipEntryName(zipPath);
		logger.info(
			`iplocate downloaded ${dataset.kind} bytes=${bytes} entry=${entryName ?? 'unknown'}`
		);

		const count = await unzipStream(zipPath, db, dataset.kind, logger);
		const finishedAt = epochSeconds(now());
		db.setMeta(`${dataset.kind}_imported_at`, finishedAt);
		db.setMeta(`${dataset.kind}_file`, entryName ?? dataset.download);
		db.setMeta(`${dataset.kind}_rows`, count);
		db.setMeta(`${dataset.kind}_import_duration_ms`, now() - startedAt);

		if (dataset.kind === 'country') {
			result.countryRows = count;
			result.countryFile = entryName;
		} else {
			result.asnRows = count;
			result.asnFile = entryName;
		}
		logger.info(
			`iplocate imported ${dataset.kind} rows=${count} duration_ms=${now() - startedAt}`
		);
	}

	return result;
}

/** Runs the import when either database is older than the refresh interval. */
export async function importIfStale(
	db: IpGuardDb,
	config: Config,
	deps: ImportDeps
): Promise<ImportSummary | null> {
	const nowMs = (deps.now ?? Date.now)();
	const nowSec = epochSeconds(nowMs);
	const lastCountry = Number(db.getMeta('country_imported_at') ?? 0);
	const lastAsn = Number(db.getMeta('asn_imported_at') ?? 0);
	const refresh = config.iplocateRefreshSeconds;
	const countryStale = lastCountry === 0 || nowSec - lastCountry >= refresh;
	const asnStale = lastAsn === 0 || nowSec - lastAsn >= refresh;
	if (!countryStale && !asnStale) return null;
	return runIplocateImport(db, config, deps);
}

/** Starts the daily import schedule. Returns a stop function. */
export function startImportScheduler(db: IpGuardDb, config: Config, logger: Logger): () => void {
	let stopped = false;
	let running = false;

	const tick = async () => {
		if (stopped || running) return;
		running = true;
		try {
			await importIfStale(db, config, { logger });
		} catch (error) {
			logger.error(`iplocate import failed: ${error instanceof Error ? error.message : String(error)}`);
		} finally {
			running = false;
		}
	};

	if (config.iplocateImportOnStart) void tick();
	const intervalMs = 15 * 60_000;
	const timer = setInterval(() => void tick(), intervalMs);
	timer.unref?.();

	return () => {
		stopped = true;
		clearInterval(timer);
	};
}
