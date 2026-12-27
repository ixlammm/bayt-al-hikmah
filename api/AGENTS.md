# Bayt Al Hikmah API & admin panel

Laravel backend for the بيت الحكمة storefront: a small CMS and a public content API.

## Stack

- Laravel 13 (PHP 8.4) with Blade views — no Node build step
- PostgreSQL
- Session auth for a single admin account
- Server-rendered English/LTR admin shell (Blade) with Svelte 5 screens mounted on it, styled as a
  ReUI Signal workspace: dark first, light via `html.dark`, square borders, Inter, 8px panel gaps
- Admin bundle: `resources/js/admin/` (Svelte 5 + Vite). The menu editor renders the storefront bar
  and its dropdowns as nested Svelte nodes, edited in place, with `@dnd-kit/svelte` handles; the book
  form's index editor uses `@svgrid/grid` (`treeData` over a flat `parentUid` list) with dnd-kit row
  droppables; the top bar editor uses `@vizel/svelte` and stores Markdown. Output goes to `public/build`
  and is included by Blade through `@vite`.
- Styles: `public/css/admin.css` for the shell, `resources/js/admin/admin-manager.css` for the screens
  (plus the SvGrid theme in the bundle)
- Admin interface strings: shell copy in `lang/en/admin.php`; Svelte copy in
  `resources/js/admin/i18n.ts` — never hardcode UI copy in markup

## Commands

PHP and Composer may not be installed on the host. `bin/php` and `bin/composer` use the local
binaries when present and otherwise run `bayt-al-hikmah-api-dev` (built from `Dockerfile.dev`, which adds
`pdo_pgsql` to `php:8.4-cli`).

```bash
docker build -t bayt-al-hikmah-api-dev -f Dockerfile.dev .   # once, for the Docker fallback

./bin/php artisan migrate:fresh --seed                 # reset the database + seed content
./bin/php artisan test                                 # PHPUnit (SQLite in memory)
bun run build                                          # admin bundle -> public/build
bun run dev                                            # same, in watch mode
./bin/serve                                            # http://localhost:8000
```

## Admin

- URL: `/admin` (login page at `/admin/login`)
- Credentials come from `ADMIN_EMAIL` / `ADMIN_PASSWORD` in `.env` and are (re)applied by
  `DatabaseSeeder`; defaults are `admin@bayt-al-hikmah.test` / `password`.

Sections:

- **Main menu** (`/admin/menu`) — the storefront navigation, edited as a live preview of the real bar
  and its dropdowns: hover the bar to add an item at the far left, click an item to open its dropdown,
  and hover groups and links to add, rename, reorder, hide or delete them in place. New names are
  typed into an input that appears exactly where the node will sit. The promo card is edited by
  clicking its title, description or button label in the dropdown, with the card link and removal
  in its hover toolbar. Point an item or link at a category and the storefront navigates to that
  category's `/slug` page. `GET/PUT /admin/menu/data`.
- **Top bar** (`/admin/topbar`) — rich text (Markdown via Vizel) with live preview, ordering and
  visibility. `GET/PUT /admin/topbar/data`. Markdown becomes sanitized inline HTML with CommonMark.
- **Hero cards** (`/admin/hero-slides`) — a live storefront preview of the home page carousel
  (Svelte `HeroManager`, like the menu and top bar editors): switch/add/delete/reorder slides, toggle
  visibility, pick the theme, click any copy part to edit it in place, edit the button link from its
  hover tool, and manage up to six shelf books per card. Each shelf book is a reference
  (`hero_slide_books.book_id`) to a published catalogue book: clicking a book or + opens a searchable
  picker popup showing each book's cover, title and shop name (`GET /admin/hero-slides/books?q=`);
  hovering a book reveals a draggable rotation handle, and the selected-book panel edits its fallback
  colour. Save with `GET/PUT /admin/hero-slides/data` sending `book_id`, colour and rotation.
  `GET /api/home` returns visible cards as `hero`, each shelf book carrying its id, title, cover,
  shop, `/books/{id}` link, colour and rotation; unpublished or deleted books are hidden.
- **Categories** (`/admin/categories`) — the primary book categories, each with an Arabic display
  name, a slug used for its storefront page, description and order.
- **Libraries** (`/admin/libraries`) — bookshops, publishers and sellers: picture, banner, physical
  location, contact details with a show/hide toggle, social and website links (the platform is
  detected from the address), and the verified/partner/trusted flags. A trusted store skips review.
- **Books** (`/admin/books`) — a library's copies: book name, author/compiler names, one primary
  category plus any additional categories, volumes, paper quality, verifier, publisher, price in
  Algerian dinars, status, extra details, index and images. The first image is the cover.
- **Reviews** (`/admin/reviews`) — the moderation queue of `under_review` books, filtered by title,
  library and category and sorted oldest/newest/title. Accepting publishes the book; rejecting returns
  it to the seller as a draft with an optional message. The focus view at `/admin/reviews/{book}` shows
  one book full screen with its description, index, images and previous/next navigation; a decision
there opens the next queued book.
- **Authors** (`/admin/authors`) — the authors and compilers behind the books, with display name,
  source and source ID, searchable and paginated. Authors added by hand can be edited; imported
  ones are read-only because their source owns the record. The shamela.ws index is imported with
  `./bin/php artisan authors:import-shamela`.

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
plain link; an item without a promo gets `"promo": null`. When an item or link has a category, its
`href` is the category path (`/tafsir-kamil`); otherwise the stored href is used.

`GET /api/categories/{slug}` is public and read-only. It returns the category, the page of books
filtered by it (primary category or an additional category), and pagination meta. Book objects are
shared with `/api/books/{id}`, `/api/libraries/{slug}`, `/api/search` and `/api/home` through
`App\Support\PublicBookPresenter` (including `quantity`):

```json
{
  "category": { "name": "التفسير الكامل", "slug": "tafsir-kamil", "description": null, "books_count": 1 },
  "books": [
    {
      "id": 1,
      "title": "تفسير القرآن العظيم",
      "volumes_count": 4,
      "paper_quality": "شاموا فاخر",
      "verifier": "سامي السلامة",
      "price": 6500,
      "quantity": 4,
      "details": "…",
      "details_html": "<p>…</p>",
      "index": [{ "title": "المجلد الأول", "children": [] }],
      "cover": "https://…",
      "cover_blur": "data:image/webp;base64,…",
      "images": ["https://…"],
      "authors": ["ابن كثير"],
      "categories": [{ "name": "التفسير الكامل", "slug": "tafsir-kamil" }],
      "library": { "name": "مكتبة المعارف", "slug": "al-maarif-library", "is_verified": true, "is_partner": true }
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 24, "total": 1 }
}
```

### Storefront catalogue, stores, search and orders

Public, read-only storefront endpoints:

- `GET /api/home` — visible hero carousel cards (`hero`), newest published books (`books`) and a
  shelf per category (`shelves`) that has published primary-category books. Shelves with fewer than
  five books carry `suggestions` from other categories, each labelled with the source `shelf`
  (`name`, `slug`), distributed by least-used book across the page.
- `GET /api/books/{id}` — one published book; drafts and books under review are `404`.
- `GET /api/libraries` — paginated stores directory with published `books_count`;
  `GET /api/libraries/{slug}` adds the store's published books, links and contact details when
  `show_contact_details` is on.
- `GET /api/search?q=` — smarter search across book titles, descriptions, authors, publisher,
  verifier, categories, store names/descriptions and categories. `App\Support\ArabicSearch`
  normalises hamza/alef/ya/taa-marbuta variants and diacritics, requires all query words, ranks
  matches and tolerates small typos. Returns `{ query, books, libraries, categories, meta }`.
  `GET /api/search/suggestions?q=` returns the top five matching published books as
  `{ query, suggestions }` (each with `id`, `title`, `cover`, `cover_blur`, `authors` and `library`)
  for the header search bar's autocomplete.
- `POST /api/orders` — guest checkout. Body: `book_id`, `quantity`, `customer_name`,
  `customer_phone`. It is a sensitive action behind `ipguard` (plus the global CrowdSec middleware).
  Inside a transaction it locks the published book, rejects a missing price (422) or insufficient
  stock (422), decrements `books.quantity` and stores the order with a price/title snapshot.
  `201` returns `{ order, remaining_quantity }`.
- `GET /api/store/orders` (Firebase bearer token) — the signed-in store owner's received orders,
  scoped to their library.

Books carry `quantity` (unsigned integer, default `1`) from the seller/admin forms and the API.

### Seller store

`GET /api/store` and `POST /api/store` are for the signed-in seller. Both require
`Authorization: Bearer <Firebase ID token>`; `App\Http\Middleware\VerifyFirebaseToken` verifies the
token against the `FIREBASE_PROJECT_ID` project (RS256, Google's published certificates) and exposes
the uid and email on the request.

`GET` returns `{ "store": null }` or the store owned by that uid. `POST` creates the `libraries` row
(name, owner name, phone, city → physical location, description, email from the token) and returns it
with `201`; a second store for the same account is `409`, missing fields `422`, a bad token `401`.
Browsers call these through the frontend's same-origin proxy (`app/src/routes/api/store`), so CORS
stays read-only.

### Seller books

`/api/store/books` (also behind `firebase`) manages the books inside the caller's library:
`GET` lists them, `GET meta` returns the menu sections with their leaf categories (the form's
section → group → category selector) plus paper qualities, `GET /api/store/authors?q=` searches the
author index for the form's author picker, `POST` creates,
`GET|PUT|DELETE /api/store/books/{book}` reads, updates or deletes one. Every query is scoped to the
owner's library, so another store's book is a `404`. Creation and updates accept multipart form data
with `title`, `category_id`, `volumes_count`, optional `status` (`draft`/`published`), `authors[]`,
`paper_quality`, `verifier`, `publisher`, `price` (whole Algerian dinars), `details`, `images[]`
(max 5, first is the cover) and `remove_images[]`.
Uploads go to the public disk under `books/`; deleting a book deletes its files. Authors are sent as
names; a name that matches an author's `display_name` is linked to that author, otherwise the line
keeps just the typed text.

Books are `draft`, `under_review` or `published`; only published books appear on the storefront.
Saving a draft keeps it private; publishing a new book or an edit of a published book sends an
untrusted store's book to `under_review`, while a trusted store keeps the requested status. `POST /api/store/books/{book}/status` toggles `draft`/`published` (publishing goes to review
when the store is untrusted). The review message is returned on the book so the seller can read it.

## Points and Telegram imports

Stores have a points balance (`libraries.points_balance`) backed by the
`point_transactions` ledger; every change goes through `App\Services\PointLedger`.
New stores receive `POINTS_INITIAL` (500) once. The Telegram import spends
`POINTS_TELEGRAM_BOOK` (25) for each extracted book, charged when the candidate is
created, not when it is confirmed. Failed or non-book posts are not charged.
`php artisan points:grant {library} {points}` is the support adjustment.

A store owner starts an import at `/account/import`; the selector is a target
book count (`requested_limit`). `POST /api/store/imports` queues
`App\Jobs\ProcessTelegramImport`, which pages through the internal Go scraper
(`scraping/cmd/tgscraperd`, `TGSCRAPER_URL`, `before` cursor + `has_more` /
`next_before`) in batches (`TELEGRAM_SCRAPE_BATCH`) until it collects the target
number of books (capped by points capacity and `TELEGRAM_MAX_POSTS_SCANNED`),
sanitizes phones and the bookstore footer, extracts books with Gemini (including
the price) with DeepSeek fallback, verifies authors, and matches store covers.
Extraction batches are completed fully (authors matched, Telegram photo
downloaded, store cover matched) before a candidate row is created, so the
import page only streams books that are ready. The owner reviews them at
`/account/import/{id}` and confirms; the books are created as private drafts with
`source=telegram`, `source_id`, `source_url` and the extracted `price`.

Privacy rule: raw post text must never be stored or logged. `PostSanitizer` runs
before the AI prompt and storage, and again on model details. Phones include
local/international forms, Arabic-Indic and Persian digits, and WhatsApp links.

Author matching uses `App\Support\Telegram\AuthorNameNormalizer`, trigram and
lineage candidates, and the Model2Vec embedding top five; the model chooses one
candidate or null. Build the index with:

```bash
./bin/php artisan authors:prepare --embed
```

Embeddings come from the local `embeddings/` service
(`minishlab/potion-multilingual-128M`, 256 dimensions, CPU-only, no external
quota) through `App\Services\Embeddings\EmbeddingClient`. The command is
idempotent and re-embeds authors from another model. Run
`docker compose -f embeddings/compose.dev.yml up` in development; the API uses
`MODEL2VEC_URL`, `MODEL2VEC_TOKEN` and `MODEL2VEC_MODEL`. The queue
needs a worker (`php artisan queue:work --tries=2 --timeout=300`); the deploy
compose has a `worker` service. Add `GEMINI_API_KEY`, `TGSCRAPER_URL` and
`TGSCRAPER_TOKEN`, plus `COVER_MATCHER_TOKEN` for the cover matcher, to `.env`.

Cover matching: after downloading a book's Telegram photo, `ProcessTelegramImport`
calls `App\Services\Covers\StoreCoverFinder`. `PartnerStoreSearch` queries the
Salla storefronts (`almohadith.com`, `ibnaljawzi.com`, `alrawybookstore.com`,
`suotuor.com`) through the shared `api.salla.dev/store/v1/products` endpoint
(distinguished by the `store-identifier` header), `maisondennour.com` through
its `/recherche` HTML results page, `zakariyyabooks.com` through its
WooCommerce `zb_suggest` AJAX endpoint (with thumbnail size suffixes removed to
fetch full-resolution images), and `ziydia.com` through its Livewire
`/livewire/update` books filter (CSRF token, snapshot and session cookies from
`/books`). Search queries are stripped of punctuation/parentheses by
`TitleMatcher::searchQuery()`. Salla results follow `cursor.next` pagination up
to `COVER_SEARCH_RESULTS_PER_STORE` (30) results per store, then normalized
Arabic title similarity (`App\Support\TitleMatcher`) ranks them and keeps the
top `COVER_CANDIDATES_PER_STORE` (8) per store for image matching. It
downloads all photos of the Telegram post (up to
`TELEGRAM_MAX_PHOTOS_PER_POST`, retrying transient download failures up to
`TELEGRAM_COVER_DOWNLOAD_ATTEMPTS` times) and asks the internal OpenCV service `covers/`
to find one of those covers inside any photo in order (deterministic grayscale
SIFT + RANSAC homography, robust to perspective, rotation, colour changes and
multi-book photos) through `App\Services\Covers\CoverMatcher`. When the same book matches in several
stores, the service scores cover quality (resolution, book-cover aspect ratio
and clean border) and the matcher picks the best-quality matched cover,
weighting match strength so weak false positives do not win. Salla product
pages are also inspected for their `data-images` gallery so multi-image
products can match or upgrade to a better gallery image than the search
thumbnail. On a match
the searched store cover replaces the Telegram photo and the chosen product
metadata is stored in `telegram_import_books.source_match`; otherwise the
Telegram photo stays. Imported covers are then brightness-normalized by the
same covers service (`POST /normalize`: smooth illumination flattening so the
whole cover has even brightness, percentile tone stretching, a mild
saturation lift, and palette reconstruction for detected low-colour graphic
covers: huge connected background areas of close colours are merged into one
colour keeping its real hue and only shifting luminance when text contrast is
too low (neutral grey backgrounds deepen to near-black behind light text,
coloured backgrounds stay rich), foreground colours are pushed 1.5x away from
the background luminance and kept vivid/palette-clean, same-hue foreground
shades merge into one clean text/ink colour per hue group (the most chromatic
interior cluster, so highlights/edge blends don't wash gold to cream/peach), isolated small specks far from text/
ornament cores are absorbed into the background, up to 2x/1600px with
anti-aliased edges) through
`App\Services\Covers\HttpCoverNormalizer` when the owner confirms the import. Brightness normalization is on by default
(`COVER_NORMALIZE_ENABLED=true`); set it to `false` to skip normalization
entirely. Palette/background/text reconstruction and noise cleanup are opt-in
via `COVER_RECONSTRUCT_ENABLED=true` (off by default; sent to the covers
service as `reconstruct_palette`). The original cover stays untouched when
disabled or when the service is unavailable. Backfill existing imported covers with
`./bin/php artisan covers:normalize --source=telegram` (supports `--book=ID`
and `--dry-run`). Run `docker compose -f covers/compose.dev.yml up --build`;
the API uses `COVER_MATCHER_URL` and `COVER_MATCHER_TOKEN` (optionally
`COVER_NORMALIZER_URL` / `COVER_NORMALIZER_TOKEN`).

AI fallback: `App\Services\Ai\FallbackAiClient` runs DeepSeek first
(`DEEPSEEK_API_KEY`, `DEEPSEEK_MODEL`, default `deepseek-flash`) and retries
failed requests against Gemini (`GEMINI_API_KEY`) through `GeminiClient`;
successful DeepSeek results still stream immediately. Import speed: AI extraction batches and
author-verification batches are
sent concurrently (`AI_CONCURRENCY`, sliding-window rate limit from
`AI_REQUESTS_PER_MINUTE`). Telegram photo downloads run in one pool, and store
search, candidate image downloads and cover matching run in parallel chunks
(`COVER_PARALLEL_BOOKS`, `COVER_SEARCH_CONCURRENCY`,
`COVER_DOWNLOAD_CONCURRENCY`, `COVER_MATCHER_CONCURRENCY`,
`TELEGRAM_COVER_CONCURRENCY`).

## Layout

- `app/Models/{NavItem,NavGroup,NavLink,TopBarMessage,HeroSlide,HeroSlideBook}.php` — ordered via a
  `position` column; hero shelf rows reference real `books` (cascade delete) plus colour and rotation
- `app/Models/{Category,Book,BookImage,BookAuthor,BookIndexNode,Author,Library,LibraryLink}.php` — the
  catalogue; a book belongs to one library, has one primary category (`category_id`), a
  `book_category` pivot for additional categories, a `book_authors` table of author lines (each a
  reference to an author when matched, otherwise just the typed name), and a `book_index_nodes`
  tree for the table of contents. Authors store `display_name`, `source` and `source_id`, unique
  together for imported records. Paper qualities are the list in `config/catalogue.php`.
- `app/Support/RichText.php` — turns the book's Markdown details into safe HTML for the API
- `app/Support/ShamelaAuthors.php` + `app/Console/Commands/ImportShamelaAuthors.php` — parse the
  shamela.ws author index and upsert it by (`source`, `source_id`); entries without a real name are
  skipped. Run `./bin/php artisan authors:import-shamela --fresh` to refresh
- `app/Console/Commands/LinkBookAuthors.php` — point existing book author lines at imported authors,
  using `config/catalogue.php` aliases for shortened names; `--delete-manual` removes the hand-made
  authors afterwards and leaves unmatched names as text
- `app/Services/SiteContent.php` — builds the API payload
- `app/Services/Covers/{CoverNormalizer,HttpCoverNormalizer}.php` — brightness/illumination normalization through the covers service; `app/Console/Commands/NormalizeCovers.php` backfills existing covers
- `app/Http/Controllers/Api/CategoryController.php` — the `/api/categories/{slug}` payload
- `app/Http/Controllers/Admin/*` — dashboard, menu, top bar, category, library and book CRUD
- `resources/views/admin/*` — Blade UI (`layouts/app.blade.php` holds the sidebar shell)
- `database/seeders/SiteContentSeeder.php` — the storefront's original navigation and messages
- `database/seeders/CatalogueSeeder.php` — categories for every catalogue leaf, menu backfill and a
  small demo catalogue. Idempotent: categories match by slug, books only seed while the table is empty
- `app/Support/{Media,LibraryLinkPlatform}.php` — media URLs/file cleanup and social/maps link detection

Uploaded images go to the `public` disk; run `php artisan storage:link` once so `/storage/...` resolves.

Menu saves replace the item's groups and links inside a transaction (simpler than diffing), so group
and link IDs are not stable between saves. Reordering always rewrites `position` 0..n so ordering
self-heals.
