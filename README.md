# Kitabok API · كتابك

Laravel backend for the كتابك storefront. It serves the public site content the SvelteKit frontend
reads and an Arabic admin panel where the team edits the main navigation and the rotating top bar
message.

## Requirements

- PHP 8.4 with `pdo_pgsql`, or Docker (the helper scripts fall back to it)
- PostgreSQL
- Composer, or Docker

## Setup

```bash
cp .env.example .env
# edit DB_* (PostgreSQL) and FRONTEND_URL
docker build -t kitabok-api-dev -f Dockerfile.dev .   # only needed without local PHP

./bin/php artisan key:generate
./bin/php artisan migrate --seed
```

`bin/php`, `bin/composer` and `bin/serve` use the host binaries when available and otherwise run the
`kitabok-api-dev` image built from `Dockerfile.dev` (PHP 8.4 + `pdo_pgsql`). The image runs with
`--network host`, so `DB_HOST=127.0.0.1` reaches a database running on the host.

Create the database first, for example:

```bash
createdb kitabok
# or, from inside a Postgres container:
# psql -U postgres -d postgres -c 'CREATE DATABASE kitabok'
```

## Run

```bash
./bin/serve        # http://localhost:8000
```

- Admin panel: <http://localhost:8000/admin>
- Public content API: <http://localhost:8000/api/site>

The seeded admin account is `admin@kitabok.test` / `password` (from `ADMIN_EMAIL` / `ADMIN_PASSWORD`
in `.env`). Change it before deploying.

## What you can manage

**القائمة الرئيسية** — top-level items of the storefront navigation: label, link, visibility, order,
dropdown groups and links, and an optional promo card shown beside the dropdown.

**الشريط العلوي** — the messages above the header. They rotate every six seconds; each message can be
active or hidden, reordered, edited with a live preview.

Inline HTML is restricted to `strong`, `b`, `em`, `i`, `u`, `span`, `br` and `a` by
`App\Support\InlineHtml`. Link targets must start with `http://`, `https://`, `mailto:`, `/` or `#`.

## API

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
origins may call the endpoint from a browser.

## Tests

```bash
./bin/php artisan test
```

Tests run against SQLite in memory (`phpunit.xml`); development and production use PostgreSQL.
