# Kitabok · كتابك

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
  category, volumes, paper quality, verifier and description. First image is the cover.

Firebase only handles identity. Store details live in the Laravel backend as `libraries` rows owned by
the Firebase uid. The browser sends its ID token to the same-origin proxy at
`src/routes/api/store/+server.ts`, which forwards it to `GET`/`POST /api/store` on the backend; the API
verifies the token against `FIREBASE_PROJECT_ID` and creates the store. Run the backend migration before
using registration.

In the Firebase console, enable the **Email/Password** and **Google** sign-in providers. Add the
production domain to **Authentication → Settings → Authorized domains** so the Google popup works there.

The auth session lives in `src/lib/auth/session.svelte.ts` (`session`, `watchSession()`); the header,
mobile menu and account page read from it. Firebase is imported lazily, after the first paint.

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
from `../api` with `./bin/serve`; the admin panel is at <http://localhost:8000/admin>. If the API is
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

`bun run check` runs `svelte-check` with zero errors/warnings.

## What is implemented

- Store owner authentication (email/password + Google), store registration and an account page
- Base component library (`src/lib/base`) with a browsable catalogue at `/base`
- Category pages at `/<slug>`: the menu reads categories from the Laravel API and each book leaf
  navigates to its category, which filters the catalogue (with pagination and an empty state)
- Rotating top banner and desktop mega-menu fed by the Laravel CMS, with local fallback content
- Sticky header with search, bookstore/sign-in/cart actions
- Full-screen mobile menu (Bits UI `Dialog` + `Accordion`)
- Autoplaying hero carousel with dots and pause control
- Featured list cards, sponsored slots, a seller call-to-action banner, and horizontally scrollable
  book-list shelves with working scroll arrows and a "Load More" reveal
- Mission dialog (Bits UI `Dialog`), footer with expandable link columns, newsletter, placeholder
  badges and cookie consent bar

Links are placeholders (`#`) because this phase has no catalogue yet.
