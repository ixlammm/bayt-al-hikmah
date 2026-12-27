# Base components

Shared UI primitives and book-store patterns ported from the reference Bookshop.org pages. They are the
single source of truth for new pages; page-level components in `src/lib/components` compose them.

Everything is built with Svelte 5 runes, Tailwind CSS 4 and the design tokens declared in `src/app.css`.
Import from the barrel:

```svelte
import { Button, BookCard, BookGrid, Field, Input } from '#lib/base';
```

The visual catalogue is at **`/base`** in development. It renders every component with placeholder content
from `content.baseShowcase` in `src/lib/i18n/locales/ar.ts`.

## Conventions

- **Copy lives in i18n.** Components never contain Arabic (or any language) strings. Common labels fall
  back to keys under `base.*`; callers can override them with props. Technical tokens and placeholder data
  used by the catalogue live in `content.baseShowcase`.
- **RTL first.** Use logical utilities (`start`/`end`, `ms`/`me`, `ps`/`pe`, `text-start`) instead of
  `left`/`right`. Icons that imply direction (chevrons) are mirrored in `SectionHeader` and `Pagination`.
- **Tokens, not raw hex.** Use `text-ink`, `text-muted`, `bg-surface`, `border-line`, `bg-sale`,
  `bg-primary`, `shadow-cover`, `rounded-card`, `rounded-book`. The bookshop semantic names are mapped onto
  the Bayt Al Hikmah palette in `app.css`.
- **`class` passthrough.** Every component accepts an optional `class` and appends it to its own classes,
  so page layouts can adjust spacing without forking the component.
- **Links or buttons.** `Button`, `Card` and `ProductFormatCard` render an `<a>` when given `href`,
  otherwise a `<button>` (or a `<div>` for `Card`/format card without `href`).

## Catalogue

### Foundations

| Component | Notes |
| --- | --- |
| `Container` | Page widths: `narrow`, `content`, `page`, `wide` |
| `Card` | Surface, border and padding options |
| `Divider` | Optional centred label |
| `Badge` | `neutral`, `brand`, `sale`, `success`, `warning`, `info`, `outline` |
| `Alert` | `info`, `success`, `warning`, `error` |
| `EmptyState` | Title, body, icon and action snippet |
| `Spinner` | Spinning loader with optional screen-reader label |
| `RatingStars` | Filled stars with optional count |
| `Price` | Current and compare-at price |

### Actions and navigation

| Component | Notes |
| --- | --- |
| `Button` | `primary`, `sale`, `outline`, `secondary`, `ghost`, `link`; four sizes |
| `IconButton` | Circular outline/ghost/solid icon action |
| `Chip` | Toggleable filter chip |
| `Breadcrumb` | RTL-aware trail |
| `Pagination` | Windowed page numbers, previous/next |
| `Tooltip` | Bits UI tooltip for icon actions |

### Forms

| Component | Notes |
| --- | --- |
| `Field` | Label, hint, error and required marker |
| `Input` | Leading/trailing snippets, invalid state |
| `PasswordInput` | Show/hide toggle with `base.auth.*` labels |
| `Textarea` | Resizable |
| `Select` | Native select with a chevron |
| `Checkbox` | Label and description |
| `SearchField` | Header/search-page pill field |
| `AuthCard` | Centred auth page frame with description and footer slots |

### Books and merchandising

| Component | Notes |
| --- | --- |
| `BookCover` | `tile`, `shelf` or `plain`; spine shading and optional badge |
| `BookCard` | Cover, title, authors, format, price, add-to-cart/pre-order button |
| `BookGrid` | Responsive grid; `BookCard` renders the `<li>` |
| `BookShelf` | Horizontal cover carousel with arrows |
| `SectionHeader` | Title, curator and view-all row shared by shelves |
| `ListCard` | Fanned covers, curator and count |
| `SponsoredRibbon` | Green sponsored flag with tooltip |
| `SponsoredCard` | Sponsored title/promo card |
| `FilterMenu` | Bits UI popover filter with multi-select |
| `CategoryHero` | Light category heading with optional breadcrumb |
| `ListHero` | Brand banner with cover collage and curator |
| `ProductFormatCard` | Selected/format comparison tile |
| `TrustPanel` | Delivery/returns features and payment marks |
| `CollapsibleText` | Read more/less with fade |
| `ProductDetails` | Definition-style product table |
| `Prose` | Rich text styles for descriptions |

## Types

Shared shapes (`BookSummary`, `CoverBook`, `ListSummary`, `SponsoredItem`, `FilterOption`, `DetailRow`,
`BreadcrumbItem`) live in `src/lib/base/types.ts` and are re-exported from `#lib/base`.

## Adding a component

1. Create `src/lib/base/Name.svelte` with typed `$props()` and a `class` passthrough.
2. Put any default copy under `base.*` in the locale file; do not hardcode strings.
3. Export it from `src/lib/base/index.ts`.
4. Add a demo section to `src/routes/base/+page.svelte` and sample data to `content.baseShowcase`.
5. Run `bun run check` and `bun run build`.
