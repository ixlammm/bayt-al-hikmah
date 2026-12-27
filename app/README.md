# Bayt Al Hikmah · بيت الحكمة

Frontend for an Islamic books marketplace. Sellers — bookstores, publishers and independent booksellers —
open stores and list their books; readers and students of knowledge search that catalogue and buy
directly from the stores. The home page is built with SvelteKit and ships with placeholder branding,
copy and imagery.

## Stack

- [SvelteKit](https://svelte.dev/docs/kit) + Svelte 5 (runes)
- [Bits UI](https://bits-ui.com) for accessible primitives — navigation menu, dialogs, accordion
- [Tailwind CSS 4](https://tailwindcss.com)
- Bun for development, Node for production (`@sveltejs/adapter-node`)

## Arabic / RTL

The interface is Arabic and right-to-left (`<html lang="ar" dir="rtl">`). It uses **Droid Arabic Kufi**,
the font served by [shamela.ws](https://shamela.ws), everywhere in the UI and for long-form copy. The
font files live in `static/fonts/`.

All artwork — covers, avatars, badges, payment marks and social icons — comes from
[placehold.co](https://placehold.co). Brand, copy and catalogue data are placeholders and can be
replaced without touching the layout.

## Localisation

Every user-facing string — UI labels, accessibility text, SEO metadata, the navigation fallback and the
placeholder catalogue — lives in `src/lib/i18n/locales/ar.ts`. Components read it through `t()` from
`src/lib/i18n`; `content` exposes structured catalogue/navigation data from the same file. Never hardcode
Arabic (or any other language) in markup or data files. To add a language, create a sibling locale file
with the same shape and select it in `src/lib/i18n/index.ts`.

## Authentication and store registration

Sign-in and store registration run on [Firebase](https://firebase.google.com) (project `ta3alam-dz`):
email/password plus Google. The client SDK is initialised in `src/lib/firebase/client.ts`; the values in
`src/env.ts` default to the project's public web config and can be overridden with the `FIREBASE_*`
variables from `.env.example`.

- `/login` — email/password sign-in, Google sign-in and password reset.
- `/register` — opens a store: store name, owner, phone, city and description, then creates the account
  with email/password or Google. A signed-in account without a store completes its profile here.
- `/account` — the signed-in owner's store details and sign-out.
- `/account/books` — the owner's catalogue: add, edit and delete books, with covers, authors,
  category, volumes, paper quality, verifier, publisher, price and description. First image is the cover. Sellers can
  switch a book between draft and published, or save/publish from the form; untrusted stores send a
  published book to the admin review queue, while drafts stay private. Trusted stores publish directly. Rejected books show the reviewer's note.

Firebase only handles identity. Store details live in the Laravel backend as `libraries` rows owned by
the Firebase uid. The browser sends its ID token to the same-origin proxy at
`src/routes/api/store/+server.ts`, which forwards it to `GET`/`POST /api/store` on the backend; the API
verifies the token against `FIREBASE_PROJECT_ID` and creates the store. Run the backend migration before
using registration.

In the Firebase console, enable the **Email/Password** and **Google** sign-in providers. Add the
production domain to **Authentication → Settings → Authorized domains** so the Google popup works there.

The auth session lives in `src/lib/auth/session.svelte.ts` (`session`, `watchSession()`); the header,
mobile menu and account page read from it. Firebase is imported lazily, after the first paint.

## Abuse protection

`src/hooks.server.ts` runs security checks before any route: the CrowdSec ban list when
`CROWDSEC_LAPI_URL` and `CROWDSEC_BOUNCER_KEY` are set, the ipguard IP reputation/country guard on
**sensitive actions only**, and a token-bucket rate limit per client IP. The local dev stack includes
CrowdSec (`bun run dev:crowdsec`, `compose.crowdsec.dev.yml`): its LAPI listens on
`127.0.0.1:18080`, the `app` bouncer key is `dev-crowdsec-bouncer-key`, and the security hook appends
nginx-combined access lines to `SECURITY_ACCESS_LOG=.dev-logs/access.log` so the same CrowdSec
parsers and the `bayt-al-hikmah/rate-limit-abuse` scenario run without nginx. Production uses the nginx log
path and the deploy compose stack instead; both write alerts/decisions shown in the Laravel
CrowdSec monitoring dashboard (`/admin/advanced/crowdsec`). CrowdSec's AppSec component (WAF +
bot detection) is also wired in: the hook forwards every request to `CROWDSEC_APPSEC_URL` with the
bouncer key and relays `challenge` envelopes. Bot detection runs **in the background**: the first
page without a challenge cookie loads normally with a hidden same-origin iframe pointing at
`/__crowdsec/check`, which solves the proof-of-work + fpscanner device-fingerprint challenge and
sets the `__crowdsec_challenge` cookie (CSP headers and `/crowdsec-internal/challenge/*` endpoints are
relayed by the hook). Normal browsers never leave the page: page navigations (including ones with a
stale or expired cookie) get a 90-second / 12-request grace window while the hidden iframe
re-solves the challenge, so the visitor keeps browsing. Only scripts that ignore the iframe or
exhaust that window see the fallback page, and its UI is restyled to the store's own branded loader
(`brandedChallengeBody` in `src/lib/server/security/appsec.ts` using the `ui.loader` i18n keys)
rather than mentioning a security check. `/api/*`, static assets, verified crawlers and `/admin*` +
`/up` (via `bayt-al-hikmah-appsec-overlay`) skip the challenge but still pass through the WAF rules.
Automation/headless browsers are rejected by the fingerprint and produce `bot-detection` alerts;
repeated challenge abuse is banned. Browsing and read APIs stay
open to every IP; ipguard is enforced on `/register`, `POST /api/store` (seller registration) and
`POST /api/orders` (guest checkout) via `isSensitiveRequest` in
`src/lib/server/security/ipguard.ts`. The Laravel order route also has the
`ipguard` middleware, and CrowdSec's bouncer, WAF and write rate limit run on
the checkout request as well; the same-origin proxy forwards Cloudflare's client
headers so the backend sees the real visitor. ipguard allows private/same-network clients and Algerian IPs
(via Cloudflare's `CF-Connecting-IP`/`CF-IPCountry` and the ip-to-country database) that are not in
the harvested proxy/Tor bad-IP lists; blocked sensitive requests answer `403` and `GET /api/ip-check`
returns the verdict. The limits are 600 requests/minute overall, 180 for pages, 60 for `/login` and
`/register` (page loads), 120 for API reads and 30 for API writes, with assets under `/_app/` and
`/fonts/` excluded. Rate-limit rejections answer `429` with `Retry-After`. Each rejection is logged as
a `bayt-al-hikmah-security ip=... status=... reason=...` line for log shippers.

- `SECURITY_ENABLED=false` turns the hooks off for a local run.
- `IPGUARD_ENABLED=false` or an empty `IPGUARD_URL` turns off the IP guard. `IPGUARD_FAIL_OPEN`
  (default `true`) lets traffic through when the ipguard service is unreachable; set it to `false`
  to fail closed.
- `TRUST_PROXY=true` makes the hooks read `X-Real-IP`, `CF-Connecting-IP` and `X-Forwarded-For`.
  Only enable it behind your own nginx/Cloudflare; otherwise the headers are spoofable.
- `CROWDSEC_LAPI_URL` / `CROWDSEC_BOUNCER_KEY` enable the app-level bouncer. Without them the rate
  limits still run.
- Sign-up and login go straight from the browser to Firebase, so no server hook can see them. Set
  `FIREBASE_APP_CHECK_SITE_KEY` to a reCAPTCHA v3 site key to turn on App Check; then enable
  enforcement for Authentication in the Firebase console. Local development uses the App Check debug
  token, which must be registered in the console. Enabling enforcement also protects the Firebase
  API from scripted account creation.

The full VPS setup — nginx real IP from Cloudflare, the CrowdSec engine, the nginx bouncer, and the
custom rate-limit scenario — is in [`deploy/README.md`](deploy/README.md).

The hooks are covered by `bun run test` (`bun:test`): IP/CIDR parsing, bucket refill and expiry,
the bouncer's decision cache, and the 429/JSON responses.

## Base component library

`src/lib/base/` holds the shared Tailwind + Svelte 5 components ported from the reference store pages
(home, list, search, category, book detail and auth). New pages should compose these instead of copying
markup. The barrel export is `#lib/base`, and the visual catalogue runs at **`/base`**.

Semantic tokens (`ink`, `muted`, `line`, `surface`, `info-soft`, `shadow-cover`, `rounded-card`,
`rounded-book`) live in `src/app.css`. All component copy comes from `base.*` and `content.baseShowcase`
in the locale file. See `src/lib/base/README.md` for the full catalogue and conventions.

## Run it

```bash
bun install
cp .env.example .env   # API_URL points at the Laravel backend
bun run dev            # http://localhost:5173
```

The top bar and main navigation come from the Laravel admin panel (`GET /api/site`). Start the backend
from `../api` with `./bin/serve`; the admin panel is at <http://harpoon:8000/admin>. If the API is
unreachable the storefront falls back to the content in `src/lib/data/nav.ts` and
`src/lib/data/site.ts`, so the frontend still renders on its own.

To expose the dev server on your tailnet (prints the `http://<machine>.<tailnet>.ts.net:5173` URL):

```bash
bun run dev:tailscale
```

Production:

```bash
bun run build
API_URL=https://api.example.com node build   # PORT=3000 by default
```

The production image builds the same output:

```bash
docker build -t bayt-al-hikmah-app .
docker run --rm -p 3000:3000 --env-file .env bayt-al-hikmah-app
```

Set `ORIGIN`, `PROTOCOL_HEADER=x-forwarded-proto` and `HOST_HEADER=x-forwarded-host` when the container
sits behind a proxy, so SvelteKit sees the public origin. Book uploads go through the app, so raise
adapter-node's default body limit too (`BODY_SIZE_LIMIT=50M`).

`bun run check` runs `svelte-check` with zero errors/warnings.

## What is implemented

- Store owner authentication (email/password + Google), store registration and an account page
- Stores directory at `/stores` and store pages at `/stores/{slug}` with their published books
- Book pages at `/books/{id}` with guest checkout (quantity, full name, phone) and stock tracking;
  orders appear for the store owner at `/account/orders`
- Smart top bar search at `/search` across books (title, description, authors, publisher, verifier,
  categories), stores and categories, with Arabic letter/diacritic normalisation and typo tolerance
- Home page shelves filled from the newest published books and categories that have books
- Base component library (`src/lib/base`) with a browsable catalogue at `/base`
- Category pages at `/<slug>`: the menu reads categories from the Laravel API and each book leaf
  navigates to its category, which filters the catalogue (with pagination and an empty state)
- Rotating top banner and desktop mega-menu fed by the Laravel CMS, with local fallback content
- Sticky header with search, bookstore/sign-in/cart actions
- Full-screen mobile menu (Bits UI `Dialog` + `Accordion`)
- Autoplaying hero carousel with dots and pause control, managed from the admin **Hero cards**
  live editor (text, theme, link and shelf books referencing real catalogue books that link to their
  `/books/{id}` pages, with cover, title, shop, colour and rotation)
- Catalogue-driven home shelves filled from the newest published books and categories that have
  published books, plus a seller call-to-action banner and an empty state when no books are published
- Mission dialog (Bits UI `Dialog`), footer with expandable link columns, newsletter, placeholder
  badges and cookie consent bar

Links are placeholders (`#`) because this phase has no catalogue yet.
