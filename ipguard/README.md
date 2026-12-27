# bayt-al-hikmah ipguard

IP reputation and access-control service for Bayt Al Hikmah. It builds and maintains the
bad-IP lists and the offline IP databases, then answers "is this IP good?" for the
storefront and API.

## What runs

- **HTTP check API** (port `8100`, `serve` command) — evaluates a request using
  Cloudflare's `CF-Connecting-IP` and `CF-IPCountry` headers (or an explicit
  `?ip=`), the offline iplocate databases and the active bad-IP lists.
- **Proxy harvester** (`harvest:proxy`, also started inside `serve` when
  `PROXY_HARVEST_ENABLED=true`) — continuously rotates requests through the
  configured proxy provider endpoints (currently FlashProxy Lite residential,
  `country-DZ`), reads the exit IP from Cloudflare's `/cdn-cgi/trace`, and stores
  each exit IP in `bad_ips` with a TTL. Re-seeing an IP refreshes its TTL.
- **Tor harvester** (`harvest:tor`, separate process/container because it runs a
  managed `tor`) — starts Tor with `ExitNodes {dz}` + `StrictNodes 1`, rotates
  circuits by using a unique HTTP tunnel proxy username per request, reads the
  exit IP from `api.ipify.org`, and stores it in `bad_ips` (source `tor`) and in
  the permanent `tor_seen` **don't-use list** so an already discovered exit is
  never counted/added twice. When the same exits keep coming back it assumes the
  pool is exhausted and sleeps (`TOR_EXHAUSTED_DELAY_MS`).
- **iplocate importer** (inside `serve` on a daily schedule, or `import` to force
  it) — downloads the daily `ip-to-country.csv` and `ip-to-asn.csv` zips from
  iplocate.io using `IPLOCATE_API_KEY`, streams them through `unzip`, loads into
  staging tables and atomically swaps them in. Old data stays queryable while the
  import runs.

Storage is one SQLite file (WAL mode) shared by all processes (`IPGUARD_DB`,
default `./data/ipguard.sqlite` in dev, `/data/ipguard.sqlite` in Docker).
`bad_ips` rows past `expires_at` are ignored and cleaned up hourly.

## Decision logic

`GET /v1/check` returns `{ allowed, ip, reasons, country, asn, bad, ... }`.

An IP is **allowed** when it is not from a blocked ASN, not in any non-expired
bad-IP source, and either:

1. it is on **the same network** as this service — loopback, RFC1918, CGNAT /
   Tailscale (`100.64.0.0/10`), link-local, IPv6 ULA/link-local, or an extra
   `IPGUARD_ALLOWED_CIDRS` / `IPGUARD_ALLOWED_ASNS` match; or
2. it is from an **allowed country** (`IPGUARD_ALLOWED_COUNTRIES`, default `DZ`).

No country = same-network required. Blocked ASNs are always denied, even when
the country looks allowed. The defaults cover Cloudflare's ASNs (including
`AS13335`, so WARP/Gateway exits are blocked) and dedicated Algerian hosting
providers HOSTARTS (`AS329667`) and AYRADE (`AS329494`). Major Algerian
consumer/mobile ISPs (Telecom Algeria, Optimum/Djezzy, Wataniya/Ooredoo,
Icosnet, CERIST/ARN) stay allowed — block their individual bad IPs via the
harvesters instead of collateral-blocking all their customers. Every bad-IP
match is a denial even for Algerian/same-network addresses. Country comes from Cloudflare's `CF-IPCountry`
header, with the offline iplocate `ip-to-country` database as fallback (when the
header is missing or `XX`) and cross-check: when both know the country they must
agree, otherwise the request is denied (`country_mismatch`). Cloudflare's `T1`
(Tor) is always denied. An unknown country (neither header nor database) denies
public IPs unless they are same-network or configured in `IPGUARD_ALLOWED_CIDRS`
/ `IPGUARD_ALLOWED_ASNS`.

`reasons` contains prefixed factors: `deny:blocked_asn:<asn>`, `deny:bad_ip:<source>`,
`allow:same_network:private|cidr:<cidr>|asn:<asn>`, `allow:country:<cc>`,
`deny:country_not_allowed:<cc>`, `deny:db_country_not_allowed:<cc>`,
`deny:country_mismatch:<cf>/<db>`, `deny:country_unknown`, `deny:cf_country:T1`,
`deny:missing_ip`, `deny:invalid_ip`.

Functions of the Cloudflare headers: because the tunnel connects to localhost,
never use the socket address to identify a Cloudflare visitor. `ipguard` takes
`CF-Connecting-IP` as the visitor IP and `CF-IPCountry` as the visitor country;
`X-Client-IP` is only used as the fallback when the app/API calls ipguard
directly on localhost without Cloudflare headers. Only expose the app/API through
Cloudflare (or keep ipguard on loopback / the internal compose network), since
those headers can be spoofed on a directly reachable origin.

## API

| Route | Description |
| --- | --- |
| `GET /health` | Liveness: `{ ok, service, now }` |
| `GET /v1/check` | Check the calling request's IP (CF headers) or `?ip=1.2.3.4&country=DZ` for diagnostics |
| `GET /v1/ips` | Paginated bad-IP list: `q` (search), `source`, `status` (`all`/`active`/`expired`), `sort` (`last_seen`/`first_seen`/`expires_at`/`ip`), `dir`, `page`, `per_page`; items include per-source records, ASN, Tor flag and active state |
| `GET /v1/ip/:ip` | Lookup an IP's country (DB + optional CF header), ASN, reputation records (active + expired) and verdict (`?country=DZ` to simulate CF-IPCountry) |
| `GET /v1/stats` | Active bad-IP counts by source, `tor_seen` count, country/ASN row counts and import metadata |

## Run

```bash
cp .env.example .env    # fill IPLOCATE_API_KEY and FLASHPROXY_LITE_PROXIES
docker compose -f compose.dev.yml up -d --build
curl -s http://127.0.0.1:8100/health
curl -s http://127.0.0.1:8100/v1/stats
```

Or without Docker (Bun + `unzip`; Tor harvesting needs `tor` or use the compose
container):

```bash
bun run serve
bun test
bun run src/cli.ts stats
bun run src/cli.ts check 105.100.0.1 DZ
bun run src/cli.ts import
```

`bun run serve` starts the HTTP API, the daily import schedule (immediate when the
DB is missing or older than `IPLOCATE_REFRESH_SECONDS`), TTL cleanup and the
proxy harvester. `compose.dev.yml` runs `ipguard` and `tor-harvester` sharing the
`ipguard-data` volume; in the Bayt Al Hikmah root, `bun run dev:ipguard` starts it.

### Proxy daily traffic cap

`PROXY_DAILY_LIMIT_MB` caps proxy traffic per UTC day (`0` = unlimited; the bundled
`.env` sets `100` MiB). Usage is persisted in the `proxy_usage` table, so restarts
inside the same day keep counting, and the counter resets automatically at UTC
midnight. Each request is charged its approximate wire traffic — the fixed
CONNECT/TLS overhead (~7 KB, measured against FlashProxy Lite) plus request,
response header and body bytes — because the provider quota includes the TLS
handshake, not just the ~230-byte trace body. Failures are charged conservatively
too. When the cap is reached the harvester logs it, stops making requests and
checks once a minute until the next UTC day; `/v1/stats` exposes today's usage and
the remaining budget under `stats.proxyUsageToday` and `stats.proxyDailyLimit`.

## Configuration

See `.env.example` for all variables. The ones that matter most:

| Variable | Default | Purpose |
| --- | --- | --- |
| `IPGUARD_HOST` / `IPGUARD_PORT` | `127.0.0.1` / `8100` | HTTP bind address |
| `IPGUARD_ALLOWED_COUNTRIES` | `DZ` | Allowed country codes |
| `IPGUARD_ALLOWED_CIDRS`, `IPGUARD_ALLOWED_ASNS` | empty | Extra trusted networks/ASNs |
| `IPGUARD_BLOCKED_ASNS` | Cloudflare ASNs + HOSTARTS `329667`, AYRADE `329494` | ASNs always denied regardless of country |
| `FLASHPROXY_LITE_PROXIES` | — | `host:port:user:pass`, comma-separated endpoints (source `flashproxy-lite`) |
| `IPGUARD_PROXY_PROVIDERS` | — | Extra proxy providers as JSON `[{"name":"provider","proxies":["host:port:user:pass"]}]` |
| `PROXY_REQUIRE_COUNTRY` | `DZ` | Skip exit IPs whose Cloudflare `loc` differs |
| `PROXY_IP_TTL_SECONDS` | `604800` (7 days) | Bad-IP TTL for proxy exits |
| `PROXY_HARVEST_DELAY_MS` | `1000` | Pause between proxy requests |
| `PROXY_DAILY_LIMIT_MB` | `0` (no cap) | Daily proxy traffic cap in MiB per UTC day; `.env` sets `100` |
| `TOR_EXIT_COUNTRY` | `dz` | Tor `ExitNodes` country |
| `TOR_IP_TTL_SECONDS` | `2592000` (30 days) | Bad-IP TTL for Tor exits |
| `IPLOCATE_API_KEY` | — | iplocate.io download key |
| `IPLOCATE_REFRESH_SECONDS` | `86400` | Re-import interval |
| `IPGUARD_ALLOWED_CIDRS` | — | comma-separated trust list |

## Notes and limits

- **Tor + Algeria**: Onionoo currently lists **zero running relays (and therefore
  zero exits) in Algeria**. Tor with `ExitNodes {dz}` + `StrictNodes 1` will not be
  able to build circuits until an Algerian Tor relay exists; the Tor harvester
  logs the failures, backs off (`TOR_FAILURE_DELAY_MS`), and keeps trying. The
  harvesting loop is verified against other exit countries in tests/temp DBs.
- **Residential proxy IPs are shared**: a proxy exit can later be reassigned to a
  normal subscriber, hence the TTL. Tune `PROXY_IP_TTL_SECONDS` to the provider's
  rotation behaviour.
- The Laravel admin panel consumes `/v1/stats`, `/v1/ips` and `/v1/ip/:ip` for the IP reputation dashboard (`/admin/ipguard`).
- **iplocate.io data** (IP-to-country and IP-to-ASN) is licensed CC BY-SA 4.0. Bayt Al Hikmah's UI/docs must
  credit it: "IP address data powered by [IPLocate.io](https://www.iplocate.io)".
- `bad_ips` expiry is enforced at read time (`expires_at > now`) and rows are
  removed by an hourly cleanup; the Tor `tor_seen` table is intentionally never
  expired.
