# Deploying Bayt Al Hikmah with nginx + CrowdSec

This is the VPS topology: Cloudflare in front, host nginx at the edge, and the
storefront, API, database, queue worker, Telegram scraper, Model2Vec embedding
service and CrowdSec engine in Docker Compose. It assumes the `api/`,
`scraping/`, `embeddings/` and `covers/` checkouts sit next to `app/` (the
bayt-al-hikmah repo layout), because the Compose file builds them from `../../api`,
`../../scraping`, `../../embeddings` and `../../covers`.

The database image is `pgvector/pgvector:pg17`: author matching uses the vector
extension. The `worker` service runs the queue, which performs the imports. The
`scraper` is an internal, token-authenticated Go service; `embeddings` is an
internal Model2Vec service that runs on CPU and needs no external API; `covers`
is an internal OpenCV service that matches searched store covers against
imported Telegram photos.

```
Cloudflare (TLS, bot fight, caching)
        │  origin only reachable from Cloudflare ranges
        ▼
host nginx :80/:443
  ├─ real_ip from CF-Connecting-IP
  ├─ crowdsec-nginx-bouncer (Lua, stream mode)
  ├─ 127.0.0.1:3000 ── app  (SvelteKit, rate limits + LAPI bouncer)
  └─ 127.0.0.1:8000 ── api  (Laravel + admin)
CrowdSec engine (Compose) ── reads /var/log/nginx, serves LAPI on 127.0.0.1:8080
```

Defence is layered:

| Layer | What it stops |
| --- | --- |
| Cloudflare | DDoS, known bad IPs, basic bot scoring |
| nginx + CrowdSec | aggressive crawlers, path scanning, repeated 429s, CVE probes |
| SvelteKit hooks | per-IP request budget, writes to `/api/store`, decisions from LAPI |
| Firebase App Check | scripted account creation (sign-up goes straight to Firebase) |

## 1. Configure

```bash
cd deploy
cp .env.example .env
```

Fill in:

- `APP_ORIGIN` — the public `https://` origin.
- `APP_KEY` — `docker run --rm php:8.4-cli php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"`
- `POSTGRES_PASSWORD`, `ADMIN_PASSWORD`
- `CROWDSEC_APP_BOUNCER_KEY` — `openssl rand -hex 32`
- `SESSION_SECRET` — `openssl rand -hex 32`
- `INTERNAL_API_SECRET` — `openssl rand -hex 32` (same value for the app and API)
- `CROWDSEC_MONITOR_USERNAME` / `CROWDSEC_MONITOR_PASSWORD` — machine credentials for the Laravel
  CrowdSec dashboard (generate with `openssl rand -hex 24`)
- `TGSCRAPER_TOKEN` — `openssl rand -hex 32`
- `MODEL2VEC_TOKEN` — `openssl rand -hex 32`, protects the internal embedding endpoint
- `COVER_MATCHER_TOKEN` — `openssl rand -hex 32`, protects the internal cover matching endpoint
- `GEMINI_API_KEY` — from Google AI Studio, used for extraction and author verification
- `DEEPSEEK_API_KEY` — optional fallback AI provider used when Gemini fails or is over quota (`DEEPSEEK_MODEL` defaults to `deepseek-flash`)
- Firebase web values and `FIREBASE_APP_CHECK_SITE_KEY` (step 5)

`CROWDSEC_GID` must be the group that owns `/var/log/nginx/access.log`:

```bash
stat -c '%g' /var/log/nginx/access.log   # usually 4 (adm)
```

## 2. Start the stack

```bash
docker compose up -d --build
docker compose ps
docker compose logs -f api worker scraper embeddings app crowdsec
```

The first API boot runs `php artisan migrate --force` and seeds the admin account.
The app listens on `127.0.0.1:3000`, the API on `127.0.0.1:8000`, and CrowdSec's
LAPI on `127.0.0.1:8080`; none of those ports should be public. The scraper has
no published port and is only reachable on the internal network.

After the first boot, build the author embeddings once (the command is
idempotent and skips authors that are already on the current model):

```bash
docker compose exec api php artisan authors:prepare --embed
```

The local Model2Vec service has no API quota, so the first backfill is quick.
New authors are embedded when the import encounters them.

Install the acquisition files (nginx logs, dev-file, AppSec), the AppSec overlay config and the
custom 429 scenario into the config volume:

```bash
./scripts/install-crowdsec-config.sh
```

The CrowdSec service also installs `crowdsecurity/appsec-virtual-patching`,
`crowdsecurity/appsec-generic-rules` and `crowdsecurity/appsec-bot-challenge` from `COLLECTIONS` and
exposes AppSec on port `7422` (published on `127.0.0.1:7422`; the `api` and `app` containers reach it
at `http://crowdsec:7422`). Bot detection runs in the background via the SvelteKit hidden iframe
(`/__crowdsec/check`); the overlay config's `admin-or-health`/background exemptions still run all
WAF rules. If a script without JS hits the fallback, the SvelteKit relay restyles CrowdSec's
challenge HTML as the store's branded loader. `NO_HUB_UPGRADE=true` keeps container restarts fast and deterministic; run
`docker compose exec crowdsec cscli hub upgrade` manually when you want hub data updates.

The app bouncer key is created from `BOUNCER_KEY_app` on first boot. Confirm:

```bash
docker compose exec crowdsec cscli bouncers list
```

## 3. Put nginx in front

From the repository root (`cd ..` if you are still in `deploy`):

```bash
sudo apt install nginx
sudo mkdir -p /etc/nginx/snippets
sudo cp deploy/nginx/bayt-al-hikmah-proxy.conf      /etc/nginx/snippets/
sudo cp deploy/nginx/cloudflare-real-ip.conf /etc/nginx/snippets/cloudflare-real-ip.conf
sudo cp deploy/nginx/bayt-al-hikmah.conf            /etc/nginx/sites-available/bayt-al-hikmah
sudo ln -sf /etc/nginx/sites-available/bayt-al-hikmah /etc/nginx/sites-enabled/bayt-al-hikmah
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

Add TLS before serving real traffic. With Cloudflare **Full (strict)**, request a
Cloudflare Origin Certificate, install it on the host, and uncomment the 443
server in `bayt-al-hikmah.conf`. Do not run Cloudflare in Flexible mode: the origin would
receive plain HTTP.

Refresh the Cloudflare ranges occasionally (Cloudflare announces changes on its
IPs page):

```bash
./deploy/scripts/update-cloudflare-ips.sh
sudo cp deploy/nginx/cloudflare-real-ip.conf /etc/nginx/snippets/cloudflare-real-ip.conf
sudo nginx -t && sudo systemctl reload nginx
```

Lock the origin firewall to Cloudflare so nobody can bypass the edge and spoof
`CF-Connecting-IP`:

```bash
# generate rules from the same lists
for ip in $(curl -fsS https://www.cloudflare.com/ips-v4); do sudo ufw allow from "$ip" to any port 443 proto tcp; done
for ip in $(curl -fsS https://www.cloudflare.com/ips-v6); do sudo ufw allow from "$ip" to any port 443 proto tcp; done
sudo ufw allow 22/tcp
sudo ufw --force enable
```

## 4. Install the CrowdSec nginx bouncer

From `deploy/` (`cd deploy`). The engine is in Docker; the bouncer is a host nginx
package.

```bash
curl -s https://packagecloud.io/install/repositories/crowdsec/crowdsec/script.deb.sh | sudo bash
sudo apt install crowdsec-nginx-bouncer
```

Use Debian 12+ or Ubuntu 24.04+; older Ubuntu nginx packages ship without the Lua module
(see the CrowdSec nginx bouncer FAQ).

Create a key for this nginx and put it in the bouncer config:

```bash
docker compose exec crowdsec cscli bouncers add bayt-al-hikmah-nginx -o raw
sudo nano /etc/crowdsec/bouncers/crowdsec-nginx-bouncer.conf
```

```ini
API_URL=http://127.0.0.1:8080
API_KEY=<the key printed above>
MODE=stream
UPDATE_FREQUENCY=10
RET_CODE=403
```

```bash
sudo systemctl restart nginx
docker compose exec crowdsec cscli bouncers list
```

The package adds `/etc/nginx/conf.d/crowdsec_nginx.conf`, which applies the Lua
check to every server block, including the Bayt Al Hikmah site.

### Cloudflare settings

In the Cloudflare dashboard:

- **SSL/TLS** → Full (strict), Always Use HTTPS.
- **Security** → Bot Fight Mode, and the managed WAF ruleset.
- **WAF → Rate limiting** — add a rule for `http.request.uri.path contains "/api/store"` with a
  generous threshold as a second edge layer (the app limit is 30 writes/minute per IP).
- Keep the origin locked to Cloudflare's ranges; otherwise scanners can bypass nginx and present a
  forged `CF-Connecting-IP`.

## 5. Turn on Firebase App Check

Sign-up and login never touch this server: the browser calls Firebase directly.
CrowdSec cannot see that traffic, so scripted account creation needs App Check.

1. Create a **reCAPTCHA v3** site key for the production domain (and `localhost`).
2. Put the site key in `deploy/.env` as `FIREBASE_APP_CHECK_SITE_KEY` and restart
   the app: `docker compose up -d app`.
3. Firebase Console → **App Check** → register the web app with the reCAPTCHA v3
   provider and that site key.
4. For local development the app enables the App Check debug token; register the
   token Firebase prints in the browser console under **App Check → Debug tokens**.
5. After real traffic works, enable **Enforcement** for Authentication
   (Identity Toolkit). This is the step that rejects requests without attestation.

## Verify

From `deploy/`:

```bash
# edge is up
curl -I https://your-domain/

# CrowdSec is parsing nginx logs
docker compose exec crowdsec cscli metrics
docker compose exec crowdsec cscli alerts list

# manual ban, then a request from that IP gets 403
docker compose exec crowdsec cscli decisions add --ip 203.0.113.10 --duration 5m --reason test
curl -sk -H 'CF-Connecting-IP: 203.0.113.10' https://your-domain/        # 403 from the bouncer
docker compose exec crowdsec cscli decisions delete --ip 203.0.113.10

# app-level limit (default 180 page requests/minute per IP)
for i in $(seq 1 200); do curl -s -o /dev/null -w '%{http_code}\n' https://your-domain/; done | sort | uniq -c
```

`bayt-al-hikmah-security ip=... status=429 ...` lines in `docker compose logs app` are
the app limiter firing; nginx logs the same request as 429, which the
`bayt-al-hikmah/rate-limit-abuse` scenario turns into a ban after five hits.

## Tuning and limits

- Limits live in `app/src/lib/server/security/index.ts` (`DEFAULT_LIMITS`) and can
  be overridden per request class in code. They are per-process; a single app
  container is assumed. With several replicas, move the bucket to Redis or let
  nginx enforce it.
- nginx only rate-limits non-GET `/api/` traffic (30/min). Read limits are in the
  app so they can exclude fingerprinted assets and `/_app/` requests.
- `crowdsecurity/whitelist-good-actors` keeps verified search-engine crawlers out
  of the crawl ban. Adjust it if legitimate partners get caught.
- A NAT/CGNAT can share an IP between many readers; keep the page budget generous
  (it is) and watch `cscli alerts list` before shortening bans.
- Do not expose `:3000`, `:8000` or `:8080` publicly. If the origin is reachable
  directly, `TRUST_PROXY` headers can be spoofed.
