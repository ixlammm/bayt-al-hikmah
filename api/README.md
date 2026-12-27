# Bayt Al Hikmah API · بيت الحكمة

Laravel backend for the بيت الحكمة storefront. It serves the public site content the SvelteKit frontend
reads and an English, left-to-right admin panel where the team edits the main navigation and the
rotating top bar message. The content itself stays Arabic and its previews render right-to-left.

The admin follows the ReUI **Signal** surface: dark first with a light theme toggle, square panels held
together by one-pixel borders, Inter, and color used only as signal. The theme choice is stored in
`localStorage` as `bayt-al-hikmah-admin-theme`. Screens are Svelte 5 components mounted on Blade pages: a
storefront-shaped menu editor with in-place editing and drag-to-reorder from
[@dnd-kit/svelte](https://dndkit.com/svelte), the book form's tree index built with
[@svgrid/grid](https://svgrid.com), and a Markdown editor built with
[@vizel/svelte](https://github.com/seijikohara/vizel). Vite bundles them into `public/build`.

## Requirements

- PHP 8.4 with `pdo_pgsql`, or Docker (the helper scripts fall back to it)
- PostgreSQL
- Composer, or Docker
- Bun, for the admin bundle

## Setup

```bash
cp .env.example .env
# edit DB_* (PostgreSQL) and FRONTEND_URL
docker build -t bayt-al-hikmah-api-dev -f Dockerfile.dev .   # only needed without local PHP

./bin/php artisan key:generate
./bin/php artisan migrate --seed
./bin/php artisan storage:link   # serves uploaded book and library images
bun install
bun run build          # writes public/build; rerun after any admin UI change
```

`bin/php`, `bin/composer` and `bin/serve` use the host binaries when available and otherwise run the
`bayt-al-hikmah-api-dev` image built from `Dockerfile.dev` (PHP 8.4 + `pdo_pgsql`). The image runs with
`--network host`, so `DB_HOST=127.0.0.1` reaches a database running on the host.

Create the database first, for example:

```bash
createdb bayt_al_hikmah
# or, from inside a Postgres container:
# psql -U postgres -d postgres -c 'CREATE DATABASE bayt_al_hikmah'
```

## Run

```bash
./bin/serve        # http://localhost:8000
```

- Admin panel: <http://localhost:8000/admin> (needs `bun run build` once; `bun run dev` watches)
- Public content API: <http://localhost:8000/api/site>
- Category pages API: <http://localhost:8000/api/categories/tafsir-kamil>

The seeded admin account is `admin@bayt-al-hikmah.test` / `password` (from `ADMIN_EMAIL` / `ADMIN_PASSWORD`
in `.env`). Change it before deploying.

## Localization

The admin UI is English and LTR. Every interface string lives in `lang/en/admin.php`; views call it
through `__()` and `trans_choice()`, so another language can be added with a second locale file.
Arabic content entered in the panel is marked `dir="auto"` in inputs and `dir="rtl"` inside the
storefront previews, so it keeps its natural direction in an English shell.

## What you can manage

**القائمة الرئيسية** — top-level items of the storefront navigation: label, link, visibility, order,
dropdown groups and links, and an optional promo card shown beside the dropdown.

**الشريط العلوي** — the messages above the header. They rotate every six seconds; each message can be
active or hidden, reordered, edited with a live preview.

**بطاقات الواجهة** — the home page hero carousel cards at `/admin/hero-slides`, edited live on a
storefront-shaped preview: switch, add, reorder, hide or delete slides, pick the theme, click any text
part to edit it in place and edit the button link from its hover tool. Up to six shelf books per card
can be added with +; each shelf book references a real published catalogue book. Clicking a book opens
a searchable picker showing each book's cover, title and shop name; the cover, title and `/books/{id}`
link on the storefront come from that book. Hover a book to drag its floating rotation handle, and use
the selected-book panel to change its fallback colour.

**التصنيفات** — the book categories behind the storefront's `/<slug>` pages: Arabic display name,
slug, description and order.

**المكتبات** — bookshops, publishers and sellers: picture, banner, optional physical address,
email/phone with a show-contact-details toggle, social and website links (Facebook, Instagram, X,
YouTube, TikTok, Snapchat, Telegram, WhatsApp, LinkedIn and Google Maps are detected from the URL),
and the verified/partner trust flags.

**الكتب** — each copy a library lists: book name, author/compiler lines (a reference to an imported
author when the name matches, otherwise the typed text is kept), one primary category plus
additional categories, volume count, paper quality from `config/catalogue.php`, verifier, publisher,
price in Algerian dinars, rich-text details (Markdown, rendered safely by the API), a tree index and
up to ten images. The first image is the cover. A book belongs to exactly one library, so two stores
selling the same title are two records.

**المؤلفون** — authors and compilers with display name, source and source ID. Only authors added by
hand can be edited; imported records are read-only. The shamela.ws index is imported with:

```bash
./bin/php artisan authors:import-shamela           # upsert by source + source ID
./bin/php artisan authors:import-shamela --fresh   # remove this source's authors first
./bin/php artisan authors:link-books --delete-manual  # point book lines at imported authors
```

**المستخدمون** — admin accounts at `/admin/advanced/users`: name, email, password, role (`Administrator`
or `Member`), active flag and section permissions. Administrators always have every section;
members only open the sections ticked on their account (main menu, top bar, hero cards, categories,
libraries, books, reviews, authors, users, IP reputation). Routes enforce the same permissions server-side
via the `permission:<section>` middleware, and the sidebar hides links the account cannot open.
Inactive accounts cannot sign in, and the panel refuses to delete/deactivate the signed-in account
or remove the last active administrator. Permissions are defined in `App\Support\AdminPermissions`.

**Advanced dashboard** — the storefront content dashboard (`/admin`) is kept separate from the
advanced tools. A button in the content dashboard header and the sidebar of the advanced area open
`/admin/advanced`, a distinct shell listing only the tools the account can use:

- **Users & permissions** at `/admin/advanced/users` — admin accounts, roles, active status and
  section permissions (requires the `users` permission).
- **IP reputation** at `/admin/advanced/ipguard` — KPI cards for active bad IPs, the Tor don't-use
  list, today's proxy traffic budget and the IP-to-country/ASN databases, plus a searchable/filterable table
  of every tracked bad IP (search by IP, source, active/expired status, sorting, pagination). Each IP
  opens `/admin/advanced/ipguard/ip/{ip}` with its verdict and reasons, ASN/network info, all
  reputation records with TTLs and a CF-IPCountry preview; the lookup box checks any IP (requires the
  `ipguard` permission).
- **CrowdSec** at `/admin/advanced/crowdsec` — live LAPI status, the active ban decisions returned to
  bouncers, and recent alerts with their source IP, scenario, message and decisions, with search and
  refresh (requires the `crowdsec` permission). Laravel also enforces the same ban list globally via
  `EnsureNotCrowdSecBanned` (cached decision list, fail-open on LAPI outage), configured by
  `CROWDSEC_LAPI_URL`, `CROWDSEC_BOUNCER_KEY`, and the machine credentials
  `CROWDSEC_MONITOR_USERNAME` / `CROWDSEC_MONITOR_PASSWORD`; dev defaults match
  `app/compose.crowdsec.dev.yml` (LAPI on `127.0.0.1:18080`).

CrowdSec AppSec forwarding is enabled by `CROWDSEC_APPSEC_URL` (dev
`http://127.0.0.1:17422`, deploy `http://crowdsec:7422`) and uses the same bouncer key
(`CROWDSEC_BOUNCER_KEY`) as `X-Crowdsec-Appsec-Api-Key`; `CROWDSEC_APPSEC_FAIL_OPEN` (default true)
controls outage behaviour. `EnsureAppSec` forwards each request with the `X-Crowdsec-Appsec-*`
headers (real IP, URI, host, verb, user agent, HTTP version, cookie/body), relays challenge
responses (status, headers, cookies) and internal `/crowdsec-internal/challenge/*` paths, and blocks
`ban`/invalid envelopes. The AppSec bot-detection collection provides the proof-of-work +
device-fingerprint challenge; API paths are excluded from the challenge by CrowdSec's default
config, while the overlay in `app/deploy/crowdsec/appsec-configs/` exempts `/admin*`, `/up` and
normal page requests without a challenge cookie (the SvelteKit frontend solves the challenge in a
hidden iframe so browsing is never blocked).
The monitoring page displays each alert's `score_reasons` (e.g. `cdp=100,headless_screen_resolution=50`).

Administrators always have all advanced permissions.

Inline HTML is restricted to `strong`, `b`, `em`, `i`, `u`, `span`, `br` and `a` by
`App\Support\InlineHtml`. Link targets must start with `http://`, `https://`, `mailto:`, `/` or `#`.

## API

CrowdSec bans are enforced on every API/web request by `EnsureNotCrowdSecBanned` (using the
bouncer decision list cached for ~30s; fails open when LAPI is unreachable).

Sensitive actions go through `App\Http\Middleware\EnsureIpIsAllowed` (alias `ipguard`), which asks
the ipguard service (`IPGUARD_URL`, see `../ipguard/`) using the request's Cloudflare headers
(`CF-Connecting-IP`, `CF-IPCountry`). Only private/same-network IPs and Algerian IPs that are not in
blocked ASNs (Cloudflare and dedicated Algerian hosting providers HOSTARTS/AYRADE by default) or the harvested proxy/Tor bad-IP lists are allowed. In local
dev (`APP_ENV=local` with `IPGUARD_ALLOW_BLOCKED_IN_DEV=true`) denied IPs are let through so the
dashboard can be inspected, but the current-connection panel still shows the Denied verdict and
reasons; production keeps blocking. Right now this covers the whole `/admin` area and
seller registration (`POST /api/store`, guarded before Firebase auth); public reads
(`GET /api/site`, categories) and the other seller routes stay open. Future buying/checkout routes
should add the `ipguard` middleware. `GET /api/ip-check` returns the current request's verdict
(`?ip=` / `?country=` override for diagnostics). If ipguard is unreachable the request is allowed
unless `IPGUARD_FAIL_OPEN=false`; set `IPGUARD_ENABLED=false` or leave `IPGUARD_URL` empty to disable
the guard. Origins allowed to call the API come from `FRONTEND_URLS` (comma-separated, see
`config/cors.php`).

`GET /api/site`

```json
{
  "nav": [
    {
      "label": "القرآن وعلومه",
      "href": "#",
      "groups": [
        { "title": "التفسير", "links": [{ "label": "التفسير الكامل", "href": "#" }] }
      ],
      "promo": {
        "title": "المصحف الشريف",
        "text": "نسخ معتمدة بخط واضح وأحكام تجويد.",
        "cta": "تصفّح المصاحف",
        "href": "#"
      }
    }
  ],
  "topBar": ["<strong>خصم 15%</strong> على <a href=\"#\">مختارات طلاب العلم</a> هذا الأسبوع"]
}
```

Only visible items and active messages are included. `FRONTEND_URLS` (comma-separated) controls which
origins may call the endpoint from a browser. A menu entry pointed at a category returns its
`/<slug>` path as `href`.

`GET /api/categories/{slug}` returns the category, 24 books per page filtered by it (primary or
additional category), and pagination meta. A book carries its authors, library, categories, price,
cover and images.

## Tests

```bash
./bin/php artisan test
```

Tests run against SQLite in memory (`phpunit.xml`); development and production use PostgreSQL.
