#!/usr/bin/env bun
import { checkIp } from './check';
import { loadConfig } from './config';
import { IpGuardDb } from './db';
import { runProxyHarvester } from './harvest-proxy';
import { runTorHarvester } from './harvest-tor';
import { startHttpServer } from './http';
import { runIplocateImport, startImportScheduler } from './iplocate';
import { createLogger } from './logger';
import { errorMessage } from './util';

try {
	process.loadEnvFile();
} catch {
	// No .env file (e.g. tests or env-only deployment); use process.env.
}

const command = process.argv[2] ?? 'serve';
const logger = createLogger(`ipguard:${command}`);
const config = loadConfig();

function usage(): void {
	console.log(`Usage: bun run src/cli.ts <command>

Commands:
  serve           HTTP API + daily iplocate import + proxy harvester + TTL cleanup
  harvest:proxy   Continuously rotate proxy provider exit IPs into the bad-IP table
  harvest:tor     Rotate Tor circuits (ExitNodes {country}) into the bad-IP table
  import          Force-download and import the iplocate country/ASN databases
  check <ip> [cfCountry]   Check an IP against the local database
  stats           Show database stats`);
}

async function main(): Promise<void> {
	switch (command) {
		case 'serve': {
			const db = new IpGuardDb(config.dbPath);
			const server = startHttpServer(db, config, logger);
			const stopScheduler = startImportScheduler(db, config, logger);
			const abort = new AbortController();
			const proxyLoop = config.proxyHarvestEnabled
				? runProxyHarvester(db, config, logger, { signal: abort.signal }).catch((error) => {
						logger.error(`proxy harvester stopped: ${errorMessage(error)}`);
					})
				: Promise.resolve();

			const cleanupTimer = setInterval(() => {
				try {
					const removed = db.cleanupExpired();
					if (removed > 0) logger.info(`cleanup removed expired bad IPs=${removed}`);
				} catch (error) {
					logger.error(`cleanup failed: ${errorMessage(error)}`);
				}
			}, config.cleanupIntervalSeconds * 1000);
			cleanupTimer.unref?.();

			let stopping = false;
			const shutdown = async (signal: string) => {
				if (stopping) return;
				stopping = true;
				logger.info(`received ${signal}, shutting down`);
				abort.abort();
				stopScheduler();
				clearInterval(cleanupTimer);
				await server.stop(true);
				await proxyLoop;
				db.close();
				process.exit(0);
			};
			process.on('SIGINT', () => void shutdown('SIGINT'));
			process.on('SIGTERM', () => void shutdown('SIGTERM'));
			break;
		}

		case 'harvest:proxy': {
			const db = new IpGuardDb(config.dbPath);
			const abort = new AbortController();
			const stop = () => abort.abort();
			process.on('SIGINT', stop);
			process.on('SIGTERM', stop);
			await runProxyHarvester(db, config, logger, { signal: abort.signal });
			db.close();
			break;
		}

		case 'harvest:tor': {
			const db = new IpGuardDb(config.dbPath);
			const abort = new AbortController();
			const stop = () => abort.abort();
			process.on('SIGINT', stop);
			process.on('SIGTERM', stop);
			await runTorHarvester(db, config, logger, { signal: abort.signal });
			db.close();
			break;
		}

		case 'import': {
			const db = new IpGuardDb(config.dbPath);
			const summary = await runIplocateImport(db, config, { logger });
			console.log(JSON.stringify(summary, null, 2));
			db.close();
			break;
		}

		case 'check': {
			const ip = process.argv[3];
			const country = process.argv[4] ?? null;
			if (!ip) {
				console.error('check requires an IP address');
				process.exitCode = 2;
				return;
			}
			const db = new IpGuardDb(config.dbPath);
			const result = checkIp(db, config, {
				headers: new Headers(),
				ipOverride: ip,
				cfCountryOverride: country
			});
			console.log(JSON.stringify(result, null, 2));
			db.close();
			break;
		}

		case 'stats': {
			const db = new IpGuardDb(config.dbPath);
			console.log(
				JSON.stringify({ ...db.stats(), proxyDailyLimitMb: config.proxyDailyLimitMb }, null, 2)
			);
			db.close();
			break;
		}

		case 'help':
		case '--help':
		case '-h':
			usage();
			break;

		default:
			console.error(`Unknown command: ${command}\n`);
			usage();
			process.exitCode = 2;
	}
}

main().catch((error) => {
	logger.error(`fatal: ${errorMessage(error)}`);
	process.exit(1);
});
