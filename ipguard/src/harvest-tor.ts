import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import type { Config } from './config';
import type { IpGuardDb } from './db';
import { formatIp, parseIp } from './ip';
import type { Logger } from './logger';
import { errorMessage, sleep } from './util';

export interface TorRecordResult {
	isNew: boolean;
	inserted: boolean;
	expiresAt: number;
}

/**
 * Records one Tor exit IP: adds it to the permanent don't-use list and to the
 * bad-IP table with a TTL (refreshing the TTL if it was already seen).
 */
export function recordTorExit(
	db: IpGuardDb,
	ip: string,
	config: Config,
	nowSec: number
): TorRecordResult {
	const isNew = db.markTorSeen(ip, nowSec);
	const recorded = db.recordBadIp(ip, 'tor', config.torTtlSeconds, nowSec);
	return { isNew, inserted: recorded.inserted, expiresAt: recorded.expiresAt };
}

interface ManagedTor {
	ensure(): void;
	stop(): void;
	readonly logFile: string;
}

function createManagedTor(config: Config, logger: Logger): ManagedTor {
	const baseDir = mkdtempSync(join(tmpdir(), 'ipguard-tor-'));
	const dataDir = join(baseDir, 'data');
	const logFile = join(baseDir, 'tor.log');
	const torrcPath = join(baseDir, 'torrc');
	mkdirSync(dataDir, { recursive: true });

	const country = config.torExitCountry;
	const exitLines = country
		? `ExitNodes {${country}}\nStrictNodes 1\n`
		: '';
	const torrc = [
		'SocksPort 0',
		`HTTPTunnelPort 127.0.0.1:${config.torHttpPort}`,
		`DataDirectory ${dataDir}`,
		exitLines.trim(),
		'ClientUseIPv6 0',
		`Log notice file ${logFile}`,
		''
	]
		.filter((line, index) => line !== '' || index === 0)
		.join('\n');
	writeFileSync(torrcPath, torrc, { mode: 0o600 });

	let child: Bun.Subprocess | null = null;
	let stopped = false;
	let lastSpawnAt = 0;

	const isAlive = () => child !== null && child.exitCode === null;

	return {
		logFile,
		ensure() {
			if (stopped) return;
			if (isAlive()) return;
			const now = Date.now();
			if (now - lastSpawnAt < 2000) return;
			lastSpawnAt = now;
			logger.info(
				`starting tor country=${country || 'any'} http_tunnel_port=${config.torHttpPort}`
			);
			child = Bun.spawn({
				cmd: [config.torBinary, '-f', torrcPath],
				stdout: 'ignore',
				stderr: 'ignore'
			});
			void child.exited.then((code) => {
				if (!stopped) logger.warn(`tor exited code=${code}`);
			});
		},
		stop() {
			if (stopped) return;
			stopped = true;
			try {
				child?.kill();
			} catch {
				// already gone
			}
			try {
				rmSync(baseDir, { recursive: true, force: true });
			} catch {
				// best effort cleanup
			}
		}
	};
}

function tailLog(logFile: string): string | null {
	if (!existsSync(logFile)) return null;
	try {
		const lines = readFileSync(logFile, 'utf8')
			.split(/\r?\n/)
			.map((line) => line.trim())
			.filter(Boolean);
		return lines.at(-1) ?? null;
	} catch {
		return null;
	}
}

function torProxyUrl(config: Config, sequence: number): string {
	const username = `ipguard${sequence}`;
	if (config.torHttpProxy) {
		const url = new URL(config.torHttpProxy);
		url.username = username;
		url.password = 'x';
		return url.toString();
	}
	return `http://${username}:x@127.0.0.1:${config.torHttpPort}`;
}

async function fetchTorExitIp(
	config: Config,
	sequence: number,
	fetchImpl: typeof fetch
): Promise<string> {
	const response = await fetchImpl(config.torIpifyUrl, {
		proxy: torProxyUrl(config, sequence),
		headers: {
			accept: 'text/plain',
			'user-agent': 'bayt-al-hikmah-ipguard/0.1'
		},
		signal: AbortSignal.timeout(config.torRequestTimeoutMs)
	} as RequestInit);
	if (!response.ok) throw new Error(`ipify returned HTTP ${response.status}`);
	const text = (await response.text()).trim();
	const parsed = parseIp(text);
	if (!parsed) throw new Error(`unexpected ipify response: ${text.slice(0, 80)}`);
	return formatIp(parsed);
}

export interface TorHarvestOptions {
	fetchImpl?: typeof fetch;
	now?: () => number;
	signal?: AbortSignal;
	/** Test/one-shot helper: stop after this many requests. */
	maxAttempts?: number;
}

/**
 * Rotates Tor circuits (one isolated HTTP tunnel username per request) and
 * records every newly discovered exit IP. A permanent `tor_seen` table keeps
 * already discovered IPs out of the new-discovery path.
 */
export async function runTorHarvester(
	db: IpGuardDb,
	config: Config,
	logger: Logger,
	options: TorHarvestOptions = {}
): Promise<void> {
	const fetchImpl = options.fetchImpl ?? fetch;
	const now = options.now ?? Date.now;
	const managedTor = config.torHttpProxy ? null : createManagedTor(config, logger);
	const deadline = config.torRunSeconds > 0 ? Date.now() + config.torRunSeconds * 1000 : null;

	logger.info(
		`tor harvester starting country=${config.torExitCountry || 'any'} proxy=${config.torHttpProxy ? config.torHttpProxy.replace(/\/\/[^@]*@/, '//***@') : `managed:${config.torHttpPort}`} ttl_s=${config.torTtlSeconds}`
	);

	let attempts = 0;
	let newDiscoveries = 0;
	let duplicatesConsecutive = 0;
	let failureStreak = 0;
	let sequence = 0;

	try {
		managedTor?.ensure();

		while (!options.signal?.aborted) {
			if (deadline !== null && Date.now() >= deadline) {
				logger.info(`tor harvester reached TOR_RUN_SECONDS=${config.torRunSeconds}, stopping`);
				break;
			}
			if (options.maxAttempts !== undefined && attempts >= options.maxAttempts) break;

			managedTor?.ensure();
			attempts++;
			sequence++;

			try {
				const ip = await fetchTorExitIp(config, sequence, fetchImpl);
				failureStreak = 0;
				const result = recordTorExit(db, ip, config, Math.floor(now() / 1000));

				if (result.isNew) {
					newDiscoveries++;
					duplicatesConsecutive = 0;
					logger.info(
						`tor harvest new ip=${ip} source=tor new_total=${newDiscoveries} expires_at=${result.expiresAt}`
					);
					await sleep(config.torDelayMs, options.signal);
				} else {
					duplicatesConsecutive++;
					if (duplicatesConsecutive === 1 || duplicatesConsecutive % 10 === 0) {
						logger.info(
							`tor harvest duplicate ip=${ip} streak=${duplicatesConsecutive} (already in don't-use list)`
						);
					}
					if (config.torMaxDuplicates > 0 && duplicatesConsecutive >= config.torMaxDuplicates) {
						logger.warn(
							`tor harvest: ${duplicatesConsecutive} duplicate exits in a row, assuming the ${config.torExitCountry.toUpperCase() || 'selected'} pool is exhausted; sleeping ${Math.round(config.torExhaustedDelayMs / 1000)}s`
						);
						duplicatesConsecutive = 0;
						await sleep(config.torExhaustedDelayMs, options.signal);
					} else {
						await sleep(config.torDelayMs, options.signal);
					}
				}
			} catch (error) {
				failureStreak++;
				const logTail = managedTor ? tailLog(managedTor.logFile) : null;
				if (failureStreak === 1 || failureStreak % 5 === 0) {
					logger.warn(
						`tor harvest failed streak=${failureStreak}: ${errorMessage(error)}${failureStreak === 1 && logTail ? ` (tor: ${logTail})` : ''}`
					);
				}
				const delay = Math.min(
					config.torFailureDelayMs,
					2000 * 2 ** Math.min(failureStreak - 1, 4)
				);
				await sleep(delay, options.signal);
			}
		}
	} finally {
		managedTor?.stop();
		logger.info(
			`tor harvester stopped attempts=${attempts} new=${newDiscoveries} tor_seen=${db.stats().torSeen}`
		);
	}
}
