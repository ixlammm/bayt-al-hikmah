# Kitabok API & admin panel

Laravel backend for the كتابك storefront: a small CMS and a public content API.

## Stack

- Laravel 13 (PHP 8.4) with Blade views — no Node build step
- PostgreSQL
- Session auth for a single admin account
- Server-rendered English/LTR admin panel styled with the storefront palette
  (`public/css/admin.css`, fonts in `public/fonts/`; Droid Arabic Kufi is used only for Arabic previews)
- Admin interface strings live in `lang/en/admin.php` — never hardcode UI copy in Blade

## Commands

PHP and Composer may not be installed on the host. `bin/php` and `bin/composer` use the local
binaries when present and otherwise run `kitabok-api-dev` (built from `Dockerfile.dev`, which adds
`pdo_pgsql` to `php:8.4-cli`).

```bash
docker build -t kitabok-api-dev -f Dockerfile.dev .   # once, for the Docker fallback

./bin/php artisan migrate:fresh --seed                 # reset the database + seed content
./bin/php artisan test                                 # PHPUnit (SQLite in memory)
./bin/serve                                            # http://localhost:8000
```

## Admin

- URL: `/admin` (login page at `/admin/login`)
- Credentials come from `ADMIN_EMAIL` / `ADMIN_PASSWORD` in `.env` and are (re)applied by
  `DatabaseSeeder`; defaults are `admin@kitabok.test` / `password`.

Sections:

- **القائمة الرئيسية** (`/admin/menu`) — top-level navigation items: label, link, visibility, order,
  dropdown groups and links, optional promo card.
- **الشريط العلوي** (`/admin/topbar`) — rotating top bar messages with live preview, visibility and
  order. Inline HTML is limited to `strong/b/em/i/u/span/br/a` by `App\Support\InlineHtml`; other
  tags and attributes are stripped, and link targets must be http(s), mailto, `/` or `#`.

## API

`GET /api/site` is public and read-only. Origins allowed to call it come from `FRONTEND_URLS`
(comma-separated, see `config/cors.php`).

```json
{
  "nav": [
    {
      "label": "القرآن وعلومه",
      "href": "#",
      "groups": [{ "title": "التفسير", "links": [{ "label": "التفسير الكامل", "href": "#" }] }],
      "promo": { "title": "المصحف الشريف", "text": "…", "cta": "تصفّح المصاحف", "href": "#" }
    }
  ],
  "topBar": ["<strong>خصم 15%</strong> على <a href=\"#\">مختارات طلاب العلم</a> هذا الأسبوع"]
}
```

Only visible navigation items and active top bar messages are returned. An item without groups is a
plain link; an item without a promo gets `"promo": null`.

## Layout

- `app/Models/{NavItem,NavGroup,NavLink,TopBarMessage}.php` — ordered via a `position` column
- `app/Services/SiteContent.php` — builds the API payload
- `app/Http/Controllers/Admin/*` — dashboard, menu and top bar CRUD
- `resources/views/admin/*` — Blade UI (`layouts/app.blade.php` holds the sidebar shell)
- `database/seeders/SiteContentSeeder.php` — the storefront's original navigation and messages

Menu saves replace the item's groups and links inside a transaction (simpler than diffing), so group
and link IDs are not stable between saves. Reordering always rewrites `position` 0..n so ordering
self-heals.
