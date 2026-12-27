# bayt-al-hikmah scrapers

Go port of [specialteam/TelegramScraper](https://github.com/specialteam/TelegramScraper)
(the PyPI package `telegram-channel-scraper`). It reads public Telegram channels
through the logged-out web preview `https://t.me/s/<channel>` — no API key, no
login, no phone number, no bot token.

Everything lives in this `scraping/` directory (Go module `bayt-al-hikmah/scraping`);
run the commands below from here.

## Install / build

```bash
go build -o tgscraper ./cmd/tgscraper
```

No dependencies beyond the Go standard library and `golang.org/x/net` (HTML
parser and SOCKS5 dialer).

## CLI

```bash
./tgscraper ilmsafi                          # latest 20 posts in the terminal
./tgscraper ilmsafi -n 1000 -o ilmsafi.json  # .json .jsonl .csv .md
./tgscraper durov telegram -n 100 -o all.jsonl
./tgscraper ilmsafi --since 2026-01-01 -k كتاب --media-only
./tgscraper search ilmsafi "تفسير" -n 30
./tgscraper info ilmsafi
./tgscraper stats ilmsafi -n 300            # or stats ilmsafi.json
./tgscraper media ilmsafi -n 50 -d ./media
./tgscraper watch ilmsafi --webhook https://example.com/hook
./tgscraper dataset -o datasets/books -n 500 store1 store2   # images + Label Studio files
./tgscraper ilmsafi --json | jq '.[0].text'
```

Flags may come before or after the channel, like the Python CLI. `-n 0` scrapes
the whole history. `--incremental` remembers the newest post per channel in
`~/.tgscraper/state.json` (override with `TGSCRAPER_STATE`). `--delay` accepts a
Go duration (`0`, `250ms`, `1s`) and defaults to `500ms`; with parallel workers
the pause between request starts is `delay / workers`.

### Parallelism

- `-w, --workers N` (default 4) fetches pages of one channel in parallel. The
  web preview only paginates with `?before=<id>`, so the scraper probes
  estimated older ids, then fills any holes between the fetched ranges until the
  newest `N` posts are covered without gaps. `-w 1` restores the sequential
  walk; scrapes with `--since`/`-k`/other filters, `--incremental` and `-n 0`
  stay sequential.
- `-j, --jobs N` scrapes several channels concurrently (default 1 = one after
  another).
- `--media-workers N` (default 8) downloads photos/videos concurrently.

### Image datasets

`tgscraper dataset` builds a Label Studio-ready image set from one or more
channels: it takes the first photo of each post (or `--photos-per-post 0` for
all of them), balances a per-channel quota, downloads in parallel, drops
scanned pages (`--max-white`, default 55% near-white pixels), de-duplicates by
SHA-256, and writes `manifest.csv`, `manifest.json`, `labelstudio.json` and a
`labeling-config.xml` with a `book_cover` rectangle label.

```bash
./tgscraper dataset -o datasets/islamic-book-covers -n 500 \
  -w 6 --media-workers 10 --delay 200ms \
  ilmsafi rawdhatalib01 kstn4 chihabkitab masdar_ilm
```

See `datasets/islamic-book-covers/README.md` for a finished set of 500 images
from nine Islamic bookstores and the Label Studio import steps.

## Library

```go
import (
    "context"
    "bayt-al-hikmah/scraping/tgscraper"
)

s, _ := tgscraper.NewScraper(tgscraper.WithDelay(0))
defer s.Close()

posts, err := s.Messages(ctx, "ilmsafi", tgscraper.MessageOptions{
    Limit: 1000,
    Filter: &tgscraper.Filter{MediaOnly: true, Keywords: []string{"تفسير"}},
})

info, _ := s.ChannelInfo(ctx, "ilmsafi")
tgscraper.Export(posts, "ilmsafi.json", "")
```

`Message` matches the Python dataclass field for field: `id, channel, url, date,
text, html, views, author, edited, forwarded_from, reply_to, media, reactions,
hashtags, mentions, links`. `media` carries full `cdn4.telesco.pe` URLs, so
photos can be downloaded (`DownloadMedia`) or rendered directly.

Parallel fetches are opt-in per call:

```go
posts, _ := s.Messages(ctx, "ilmsafi", tgscraper.MessageOptions{Limit: 1000, Workers: 8})
results := s.ScrapeMany(ctx, []string{"ilmsafi", "durov"}, tgscraper.MessageOptions{Limit: 100}, 2)
files, _ := tgscraper.DownloadMedia(ctx, posts, "media", tgscraper.MediaOptions{Workers: 8})
```

Also available: `Messages`, `EachMessage` (streaming), `GetMessage`,
`ParsePage`, `ParseCount`, `NormalizeChannel`, `Filter`, `Export`/`Load`,
`DownloadMedia`, `State`, `Summarize`/`FormatSummary`, `Watch`,
`WebhookNotifier`, `TelegramNotifier`.

## Parity with the Python package

Checked on `ilmsafi`, `durov` and `telegram` (150 posts) and on a 1000-post
archive of `ilmsafi`: every field, including HTML and media URLs, is identical.
Whitespace matches too — the parser reproduces BeautifulSoup's rule that a
whitespace-only text node becomes one space (or one newline), except inside
`<pre>`/`<textarea>`.

Differences:

- `--delay` exists in the Go CLI (the Python CLI hardcodes 500 ms).
- On one `durov` post the forward name came back empty from Go and filled from
  Python: Telegram serves different markup for that post depending on the
  pagination page, and both parsers agree on identical HTML.

Not ported: Excel (`.xlsx`) and SQLite exports, the MCP server, the Streamlit
dashboard. Use JSON/JSONL/CSV/Markdown; SQLite can be added with
`modernc.org/sqlite` if needed.

## Performance (1000 posts of `ilmsafi`, ~111 pages)

| Run | Time |
|---|---|
| Python (delay 0) | 49.6 s |
| Go, sequential, delay 0 | 35–42 s |
| Go, `-w 8`, delay 0 | 8.9 s |
| Go, `-w 12`, delay 0 | 7.0 s |
| Go, `-w 4`, default 500 ms delay | 25.3 s |

Peak RSS 44–64 MB. Downloading 49 photos: 5.5 s with one worker, 2.1 s with eight.

## Tests

```bash
go test ./...
TGSCRAPER_LIVE=1 go test ./tgscraper -run TestLiveScrape -v
```

Offline tests parse a saved page (`tgscraper/testdata/ilmsafi.html`), check the
pagination walk and retries against `httptest` servers, and exercise filters and
all export formats.


## HTTP service for the API

`cmd/tgscraperd` wraps the same library in a small internal HTTP API used by the
Laravel import job. It never exposes Telegram pages; it returns message id, url,
date, text and media, and drops posts without text.

```bash
docker build -t bayt-al-hikmah-scraper .
docker run --rm --network host \
  -e TGSCRAPER_ADDR=127.0.0.1:8099 \
  -e TGSCRAPER_TOKEN=dev-token \
  bayt-al-hikmah-scraper
```

```bash
curl -X POST http://127.0.0.1:8099/scrape \
  -H 'Authorization: Bearer dev-token' \
  -H 'Content-Type: application/json' \
  -d '{"channel":"https://t.me/ilmsafi","limit":30}'
```

`GET /healthz` is unauthenticated. The token is required for `/scrape`. For local
development, `docker compose -f compose.dev.yml up` binds `127.0.0.1:8099`; the
Laravel dev container uses host networking and defaults to that URL.
