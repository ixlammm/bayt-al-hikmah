import { checkIp, type CheckResult } from './check';
import type { Config } from './config';
import { epochSeconds, type IpGuardDb } from './db';
import type { Logger } from './logger';

function json(body: unknown, status = 200): Response {
	return new Response(JSON.stringify(body), {
		status,
		headers: {
			'content-type': 'application/json; charset=utf-8',
			'cache-control': 'no-store'
		}
	});
}

export function startHttpServer(db: IpGuardDb, config: Config, logger: Logger) {
	const server = Bun.serve({
		hostname: config.host,
		port: config.port,
		async fetch(request) {
			const url = new URL(request.url);
			const pathname = url.pathname.replace(/\/+$/, '') || '/';

			if (request.method !== 'GET' && request.method !== 'HEAD') {
				return json({ error: 'method_not_allowed' }, 405);
			}

			if (pathname === '/health') {
				return json({ ok: true, service: 'ipguard', now: epochSeconds() * 1000 });
			}

			if (pathname === '/v1/stats') {
				const stats = db.stats();
				const limitBytes = config.proxyDailyLimitBytes;
				const usedBytes = stats.proxyUsageToday.bytes;
				return json({
					ok: true,
					stats: {
						...stats,
						proxyDailyLimit: {
							limitBytes,
							remainingBytes: limitBytes > 0 ? Math.max(0, limitBytes - usedBytes) : null,
							reached: limitBytes > 0 && usedBytes >= limitBytes
						}
					}
				});
			}

			if (pathname === '/v1/check') {
				const result = checkIp(db, config, {
					headers: request.headers,
					ipOverride: url.searchParams.get('ip'),
					cfCountryOverride: url.searchParams.get('country')
				});
				if (config.logChecks) {
					logger.info(
						`check ip=${result.ip ?? '-'} allowed=${result.allowed} reasons=${result.reasons.join(',') || '-'}`
					);
				}
				return json(result);
			}

			if (pathname === '/v1/ips') {
				const q = (url.searchParams.get('q') ?? '').trim().slice(0, 100);
				const sourceRaw = (url.searchParams.get('source') ?? '').trim().slice(0, 100);
				const source = sourceRaw === 'all' ? '' : sourceRaw;
				const statusRaw = (url.searchParams.get('status') ?? 'all').toLowerCase();
				const status = (
					['all', 'active', 'expired'].includes(statusRaw) ? statusRaw : 'all'
				) as 'all' | 'active' | 'expired';
				const sortRaw = (url.searchParams.get('sort') ?? 'last_seen').toLowerCase();
				const sort = (
					['last_seen', 'first_seen', 'expires_at', 'ip'].includes(sortRaw)
						? sortRaw
						: 'last_seen'
				) as 'last_seen' | 'first_seen' | 'expires_at' | 'ip';
				const dir =
					(url.searchParams.get('dir') ?? (sort === 'ip' ? 'asc' : 'desc')).toLowerCase() === 'asc'
						? 'asc'
						: 'desc';
				const page = Math.max(1, Number.parseInt(url.searchParams.get('page') ?? '1', 10) || 1);
				const perPageRaw =
					Number.parseInt(url.searchParams.get('per_page') ?? '25', 10) || 25;
				const perPage = Math.min(100, Math.max(1, perPageRaw));
				const nowMs = Date.now();
				const { items, total } = db.listBadIps({
					q,
					source,
					status,
					sort,
					dir,
					limit: perPage,
					offset: (page - 1) * perPage,
					now: Math.floor(nowMs / 1000)
				});
				return json({
					items,
					total,
					page,
					per_page: perPage,
					pages: Math.max(1, Math.ceil(total / perPage)),
					now: nowMs,
					filters: { q, source, status, sort, dir }
				});
			}

			const lookupMatch = /^\/v1\/ip\/(.+)$/.exec(pathname);
			if (lookupMatch) {
				let candidate: string;
				try {
					candidate = decodeURIComponent(lookupMatch[1]);
				} catch {
					return json({ error: 'invalid_ip' }, 400);
				}
				const result: CheckResult = checkIp(db, config, {
					headers: new Headers(),
					ipOverride: candidate,
					cfCountryOverride: url.searchParams.get('country')
				});
				if (result.ip === null || result.reasons.includes('deny:invalid_ip')) {
					return json({ error: 'invalid_ip', ip: candidate }, 400);
				}
				return json(result);
			}

			return json({ error: 'not_found' }, 404);
		},
		error(error) {
			logger.error(`http error: ${error instanceof Error ? error.message : String(error)}`);
			return json({ error: 'internal_error' }, 500);
		}
	});

	logger.info(`http listening on http://${config.host}:${server.port}`);
	return server;
}
