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

## Run it

```bash
bun install
bun run dev        # http://localhost:5173
```

To expose the dev server on your tailnet (prints the `http://<machine>.<tailnet>.ts.net:5173` URL):

```bash
bun run dev:tailscale
```

Production:

```bash
bun run build
node build         # PORT=3000 by default
```

`bun run check` runs `svelte-check` with zero errors/warnings.

## What is implemented

- Rotating top banner, sticky header with search, bookstore/sign-in/cart actions
- Desktop mega-menu navigation (Bits UI `NavigationMenu`) with all top-level departments
- Full-screen mobile menu (Bits UI `Dialog` + `Accordion`)
- Autoplaying hero carousel with dots and pause control
- Featured list cards, sponsored slots, a seller call-to-action banner, and horizontally scrollable
  book-list shelves with working scroll arrows and a "Load More" reveal
- Mission dialog (Bits UI `Dialog`), footer with expandable link columns, newsletter, placeholder
  badges and cookie consent bar

All links are placeholders (`#`) because this phase is frontend only.
