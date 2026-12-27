// Command tgscraper scrapes public Telegram channels through t.me/s/<channel>.
//
//	tgscraper ilmsafi -n 100 -o ilmsafi.json
//	tgscraper info ilmsafi
//	tgscraper stats ilmsafi -n 300
//	tgscraper media ilmsafi -n 50 -d ./media
//	tgscraper watch ilmsafi --webhook https://example.com/hook
package main

import (
	"context"
	"encoding/json"
	"errors"
	"flag"
	"fmt"
	"os"
	"sort"
	"strconv"
	"strings"
	"time"

	"bayt-al-hikmah/scraping/tgscraper"
)

var commands = map[string]bool{
	"scrape": true, "search": true, "info": true, "stats": true, "media": true, "watch": true,
	"dataset": true, "version": true,
}

const usage = `tgscraper — scrape public Telegram channels, no API key or login.

Usage:
  tgscraper durov                          latest 20 posts, pretty in the terminal
  tgscraper durov -n 500 -o durov.csv      save as .json .jsonl .csv .md
  tgscraper durov telegram -n 100 -o all.json
  tgscraper durov --since 2026-01-01 -k ton --media-only
  tgscraper search durov "privacy" -n 30
  tgscraper info durov
  tgscraper stats durov -n 300             stats from a channel or a saved .json/.jsonl
  tgscraper media durov -n 50 -d ./media
  tgscraper watch durov --webhook https://example.com/hook
  tgscraper dataset -o datasets/books -n 500 store1 store2   # images + Label Studio files
  tgscraper durov --json | jq '.[0].text'

Flags are documented per command: tgscraper scrape -h
`

func main() { os.Exit(run(os.Args[1:])) }

func run(argv []string) int {
	if len(argv) > 0 && (argv[0] == "-h" || argv[0] == "--help") {
		fmt.Print(usage)
		return 0
	}
	if len(argv) > 0 && argv[0] == "version" {
		fmt.Println("tgscraper 2.0.0-go")
		return 0
	}
	// `tgscraper durov` == `tgscraper scrape durov`
	if len(argv) == 0 || !commands[argv[0]] {
		argv = append([]string{"scrape"}, argv...)
	}
	ctx := context.Background()
	switch argv[0] {
	case "scrape":
		return scrapeCommand(ctx, argv[1:], "")
	case "search":
		return searchCommand(ctx, argv[1:])
	case "info":
		return infoCommand(ctx, argv[1:])
	case "stats":
		return statsCommand(ctx, argv[1:])
	case "media":
		return mediaCommand(ctx, argv[1:])
	case "watch":
		return watchCommand(ctx, argv[1:])
	case "dataset":
		return datasetCommand(ctx, argv[1:])
	}
	fmt.Print(usage)
	return 2
}

// --- flag types -------------------------------------------------------------

// parseFlags parses argv with flags in any position (Go's flag package stops at
// the first positional argument, argparse does not). It returns the positionals.
func parseFlags(fs *flag.FlagSet, argv []string) ([]string, error) {
	var flags, positional []string
	for i := 0; i < len(argv); i++ {
		arg := argv[i]
		if arg == "--" {
			positional = append(positional, argv[i+1:]...)
			break
		}
		if len(arg) > 1 && arg[0] == '-' {
			name := strings.TrimLeft(arg, "-")
			if eq := strings.IndexByte(name, '='); eq >= 0 {
				flags = append(flags, arg)
				continue
			}
			f := fs.Lookup(name)
			flags = append(flags, arg)
			if f == nil {
				continue
			}
			if bf, ok := f.Value.(interface{ IsBoolFlag() bool }); ok && bf.IsBoolFlag() {
				continue
			}
			if i+1 < len(argv) {
				i++
				flags = append(flags, argv[i])
			}
			continue
		}
		positional = append(positional, arg)
	}
	if err := fs.Parse(flags); err != nil {
		return nil, err
	}
	return positional, nil
}

type multiFlag []string

func (m *multiFlag) String() string { return strings.Join(*m, ",") }
func (m *multiFlag) Set(v string) error {
	*m = append(*m, v)
	return nil
}

type scrapeOptions struct {
	limit         int
	output        string
	format        string
	jsonOut       bool
	since         string
	until         string
	keywords      multiFlag
	regex         string
	hashtag       string
	mediaOnly     bool
	mediaTypes    multiFlag
	minViews      int
	query         string
	incremental   bool
	downloadMedia string
	proxies       multiFlag
	delay         string
	workers       int
	jobs          int
	mediaWorkers  int
	verbose       bool
}

func (o *scrapeOptions) register(fs *flag.FlagSet) {
	fs.IntVar(&o.limit, "n", 20, "max messages per channel, 0 = all")
	fs.IntVar(&o.limit, "limit", 20, "max messages per channel, 0 = all (shorthand -n)")
	fs.StringVar(&o.output, "o", "", "save to file; format from extension: json, jsonl, csv, md")
	fs.StringVar(&o.output, "output", "", "save to file (shorthand -o)")
	fs.StringVar(&o.format, "f", "", "force output format: json, jsonl, csv, md")
	fs.StringVar(&o.format, "format", "", "force output format (shorthand -f)")
	fs.BoolVar(&o.jsonOut, "json", false, "print JSON to stdout")
	fs.StringVar(&o.since, "since", "", "only posts on/after this date (YYYY-MM-DD)")
	fs.StringVar(&o.until, "until", "", "only posts on/before this date (YYYY-MM-DD)")
	fs.Var(&o.keywords, "k", "keep posts containing a keyword (repeatable)")
	fs.Var(&o.keywords, "keyword", "keep posts containing a keyword (repeatable)")
	fs.StringVar(&o.regex, "regex", "", "keep posts matching a regular expression")
	fs.StringVar(&o.hashtag, "hashtag", "", "keep posts with this hashtag")
	fs.BoolVar(&o.mediaOnly, "media-only", false, "only posts with media")
	fs.Var(&o.mediaTypes, "media-type", "photo, video, voice, document, round_video, sticker, link_preview (repeatable)")
	fs.IntVar(&o.minViews, "min-views", -1, "only posts with at least N views")
	fs.StringVar(&o.query, "q", "", "Telegram server-side search")
	fs.StringVar(&o.query, "query", "", "Telegram server-side search (shorthand -q)")
	fs.BoolVar(&o.incremental, "incremental", false, "only posts newer than the last --incremental run")
	fs.StringVar(&o.downloadMedia, "download-media", "", "also download photos/videos into DIR")
	fs.Var(&o.proxies, "p", "http/socks5 proxy URL (repeat to rotate)")
	fs.Var(&o.proxies, "proxy", "http/socks5 proxy URL (repeat to rotate)")
	fs.StringVar(&o.delay, "delay", "500ms", "pause between page requests (Go duration, e.g. 0, 250ms, 1s)")
	fs.IntVar(&o.workers, "w", 4, "parallel page fetches per channel (1 = sequential)")
	fs.IntVar(&o.workers, "workers", 4, "parallel page fetches per channel (shorthand -w)")
	fs.IntVar(&o.jobs, "j", 1, "channels scraped in parallel")
	fs.IntVar(&o.jobs, "jobs", 1, "channels scraped in parallel (shorthand -j)")
	fs.IntVar(&o.mediaWorkers, "media-workers", 8, "parallel media downloads")
	fs.BoolVar(&o.verbose, "v", false, "verbose output")
	fs.BoolVar(&o.verbose, "verbose", false, "verbose output")
}

func (o *scrapeOptions) scraper() (*tgscraper.Scraper, error) {
	delay, err := time.ParseDuration(o.delay)
	if err != nil {
		return nil, fmt.Errorf("invalid --delay %q: %w", o.delay, err)
	}
	return tgscraper.NewScraper(tgscraper.WithDelay(delay), tgscraper.WithProxy(o.proxies...))
}

func (o *scrapeOptions) filter() (*tgscraper.Filter, error) {
	since, err := tgscraper.ParseDateArg(o.since, false)
	if err != nil {
		return nil, err
	}
	until, err := tgscraper.ParseDateArg(o.until, true)
	if err != nil {
		return nil, err
	}
	re, err := tgscraper.CompileRegex(o.regex)
	if err != nil {
		return nil, err
	}
	f := tgscraper.Filter{
		Since:      since,
		Until:      until,
		Keywords:   o.keywords,
		Regex:      re,
		MediaOnly:  o.mediaOnly,
		MediaTypes: o.mediaTypes,
		Hashtag:    o.hashtag,
	}
	if o.minViews >= 0 {
		v := o.minViews
		f.MinViews = &v
	}
	return tgscraper.NewFilter(f)
}

// --- commands ---------------------------------------------------------------

func scrapeCommand(ctx context.Context, argv []string, searchQuery string) int {
	fs := flag.NewFlagSet("scrape", flag.ContinueOnError)
	opts := &scrapeOptions{}
	opts.register(fs)
	channels, err := parseFlags(fs, argv)
	if err != nil {
		return 2
	}
	if len(channels) == 0 {
		fmt.Fprintln(os.Stderr, "❌ no channel given")
		return 2
	}
	return doScrape(ctx, opts, channels, searchQuery)
}

func searchCommand(ctx context.Context, argv []string) int {
	fs := flag.NewFlagSet("search", flag.ContinueOnError)
	opts := &scrapeOptions{}
	opts.register(fs)
	args, err := parseFlags(fs, argv)
	if err != nil {
		return 2
	}
	if len(args) < 2 {
		fmt.Fprintln(os.Stderr, `usage: tgscraper search <channel> "<query>" [flags]`)
		return 2
	}
	return doScrape(ctx, opts, args[:1], args[1])
}

func doScrape(ctx context.Context, opts *scrapeOptions, channels []string, searchQuery string) int {
	flt, err := opts.filter()
	if err != nil {
		fmt.Fprintf(os.Stderr, "❌ %v\n", err)
		return 2
	}
	scraper, err := opts.scraper()
	if err != nil {
		fmt.Fprintf(os.Stderr, "❌ %v\n", err)
		return 2
	}
	defer scraper.Close()

	query := searchQuery
	if query == "" {
		query = opts.query
	}

	var all []tgscraper.Message
	msgOpts := tgscraper.MessageOptions{Limit: opts.limit, Filter: flt, Query: query, Workers: opts.workers}

	if opts.jobs > 1 && len(channels) > 1 && !opts.incremental {
		for _, result := range scraper.ScrapeMany(ctx, channels, msgOpts, opts.jobs) {
			if result.Err != nil {
				fmt.Fprintf(os.Stderr, "❌ %s: %v\n", result.Channel, result.Err)
				return 1
			}
			all = append(all, result.Messages...)
		}
	} else {
		for _, channel := range channels {
			name, err := tgscraper.NormalizeChannel(channel)
			if err != nil {
				fmt.Fprintf(os.Stderr, "❌ %v\n", err)
				return 1
			}
			channelOpts := msgOpts
			var state *tgscraper.State
			if opts.incremental {
				state = tgscraper.NewState("")
				if last := state.LastID(name); last > 0 {
					channelOpts.MinID = last
				}
			}
			messages, err := scraper.Messages(ctx, name, channelOpts)
			if err != nil {
				fmt.Fprintf(os.Stderr, "❌ %v\n", err)
				return 1
			}
			if state != nil {
				for _, m := range messages {
					state.Update(name, m.ID)
				}
				if err := state.Save(); err != nil {
					fmt.Fprintf(os.Stderr, "❌ saving state: %v\n", err)
				}
			}
			all = append(all, messages...)
		}
	}

	if err := emit(ctx, all, opts); err != nil {
		fmt.Fprintf(os.Stderr, "❌ %v\n", err)
		return 1
	}
	return 0
}

func emit(ctx context.Context, messages []tgscraper.Message, opts *scrapeOptions) error {
	if opts.output != "" {
		path, err := tgscraper.Export(messages, opts.output, opts.format)
		if err != nil {
			return err
		}
		fmt.Fprintf(os.Stderr, "✅ Saved %d messages to %s\n", len(messages), path)
	} else {
		switch {
		case opts.jsonOut || opts.format == "json":
			raw, err := tgscraper.ToJSON(messages)
			if err != nil {
				return err
			}
			fmt.Println(string(raw))
		case opts.format == "md":
			fmt.Println(tgscraper.ToMarkdown(messages))
		case opts.format != "":
			return fmt.Errorf("use -o FILE with --format %s", opts.format)
		default:
			printMessages(messages)
			fmt.Fprintf(os.Stderr, "— %d messages\n", len(messages))
		}
	}
	if opts.downloadMedia != "" {
		proxy := ""
		if len(opts.proxies) > 0 {
			proxy = opts.proxies[0]
		}
		files, err := tgscraper.DownloadMedia(ctx, messages, opts.downloadMedia, tgscraper.MediaOptions{
			Types: opts.mediaTypes, Proxy: proxy, Workers: opts.mediaWorkers,
		})
		if err != nil {
			return err
		}
		fmt.Fprintf(os.Stderr, "🖼  Downloaded %d files to %s\n", len(files), opts.downloadMedia)
	}
	return nil
}

func printMessages(messages []tgscraper.Message) {
	for _, m := range messages {
		meta := []string{}
		if m.Date != nil {
			meta = append(meta, m.Date.Format("2006-01-02 15:04"))
		}
		if m.Views != nil {
			meta = append(meta, "👁 "+formatInt(*m.Views))
		}
		if len(m.Media) > 0 {
			meta = append(meta, "📎 "+strings.Join(m.MediaTypes(), ","))
		}
		if m.ForwardedFrom != nil {
			meta = append(meta, "↪ "+*m.ForwardedFrom)
		}
		fmt.Printf("\x1b[1m%s\x1b[0m  %s\n", m.URL, strings.Join(meta, "  "))
		text := m.Text
		if text == "" {
			text = "(no text)"
		}
		fmt.Printf("%s\n\n", text)
	}
}

func infoCommand(ctx context.Context, argv []string) int {
	fs := flag.NewFlagSet("info", flag.ContinueOnError)
	jsonOut := fs.Bool("json", false, "print JSON")
	verbose := fs.Bool("verbose", false, "verbose output")
	fs.BoolVar(verbose, "v", false, "verbose output (shorthand)")
	proxies := &multiFlag{}
	fs.Var(proxies, "p", "proxy URL (repeatable)")
	fs.Var(proxies, "proxy", "proxy URL (repeatable)")
	delay := fs.String("delay", "500ms", "pause between requests")
	channels, err := parseFlags(fs, argv)
	if err != nil {
		return 2
	}
	if len(channels) == 0 {
		fmt.Fprintln(os.Stderr, "usage: tgscraper info <channel...>")
		return 2
	}
	d, _ := time.ParseDuration(*delay)
	scraper, err := tgscraper.NewScraper(tgscraper.WithDelay(d), tgscraper.WithProxy((*proxies)...))
	if err != nil {
		fmt.Fprintf(os.Stderr, "❌ %v\n", err)
		return 2
	}
	defer scraper.Close()

	var infos []tgscraper.Channel
	for _, ch := range channels {
		info, err := scraper.ChannelInfo(ctx, ch)
		if err != nil {
			fmt.Fprintf(os.Stderr, "❌ %v\n", err)
			return 1
		}
		infos = append(infos, info)
	}
	if *jsonOut {
		raw, _ := json.MarshalIndent(infos, "", "  ")
		fmt.Println(string(raw))
		return 0
	}
	for _, i := range infos {
		title := ""
		if i.Title != nil {
			title = *i.Title
		}
		verified := ""
		if i.Verified {
			verified = "  ✔"
		}
		fmt.Printf("\x1b[1m%s\x1b[0m  (%s)%s\n", title, i.URL, verified)
		if i.Subscribers != nil {
			fmt.Printf("👥 %s subscribers\n", formatInt(*i.Subscribers))
		} else {
			fmt.Println("👥 ?")
		}
		if len(i.Counters) > 0 {
			keys := make([]string, 0, len(i.Counters))
			for k := range i.Counters {
				keys = append(keys, k)
			}
			sort.Strings(keys)
			parts := make([]string, 0, len(keys))
			for _, k := range keys {
				parts = append(parts, fmt.Sprintf("%s: %s", k, formatInt(i.Counters[k])))
			}
			fmt.Println("   " + strings.Join(parts, " · "))
		}
		if i.Description != nil {
			fmt.Println(*i.Description)
		}
		fmt.Println()
	}
	return 0
}

func statsCommand(ctx context.Context, argv []string) int {
	fs := flag.NewFlagSet("stats", flag.ContinueOnError)
	limit := fs.Int("n", 200, "messages to scrape per channel")
	fs.IntVar(limit, "limit", 200, "messages to scrape per channel (shorthand)")
	jsonOut := fs.Bool("json", false, "print JSON")
	proxies := &multiFlag{}
	fs.Var(proxies, "p", "proxy URL (repeatable)")
	fs.Var(proxies, "proxy", "proxy URL (repeatable)")
	delay := fs.String("delay", "500ms", "pause between requests")
	sources, err := parseFlags(fs, argv)
	if err != nil {
		return 2
	}
	if len(sources) == 0 {
		fmt.Fprintln(os.Stderr, "usage: tgscraper stats <channel|file...>")
		return 2
	}
	d, _ := time.ParseDuration(*delay)
	scraper, err := tgscraper.NewScraper(tgscraper.WithDelay(d), tgscraper.WithProxy((*proxies)...))
	if err != nil {
		fmt.Fprintf(os.Stderr, "❌ %v\n", err)
		return 2
	}
	defer scraper.Close()

	var messages []tgscraper.Message
	for _, source := range sources {
		if info, err := os.Stat(source); err == nil && !info.IsDir() {
			loaded, err := tgscraper.Load(source, "")
			if err != nil {
				fmt.Fprintf(os.Stderr, "❌ %v\n", err)
				return 1
			}
			messages = append(messages, loaded...)
			continue
		}
		scraped, err := scraper.Messages(ctx, source, tgscraper.MessageOptions{Limit: *limit})
		if err != nil {
			fmt.Fprintf(os.Stderr, "❌ %v\n", err)
			return 1
		}
		messages = append(messages, scraped...)
	}

	stats := tgscraper.Summarize(messages, 5)
	if *jsonOut {
		raw, err := json.MarshalIndent(stats, "", "  ")
		if err != nil {
			fmt.Fprintf(os.Stderr, "❌ %v\n", err)
			return 1
		}
		fmt.Println(string(raw))
		return 0
	}
	fmt.Println(tgscraper.FormatSummary(stats))
	return 0
}

func mediaCommand(ctx context.Context, argv []string) int {
	fs := flag.NewFlagSet("media", flag.ContinueOnError)
	limit := fs.Int("n", 20, "messages to inspect")
	fs.IntVar(limit, "limit", 20, "messages to inspect (shorthand)")
	dir := fs.String("d", "media", "destination folder")
	fs.StringVar(dir, "dir", "media", "destination folder (shorthand)")
	types := &multiFlag{}
	mediaWorkers := fs.Int("media-workers", 8, "parallel media downloads")
	fs.Var(types, "t", "photo, video, voice... (repeatable)")
	fs.Var(types, "type", "photo, video, voice... (repeatable)")
	proxies := &multiFlag{}
	fs.Var(proxies, "p", "proxy URL (repeatable)")
	fs.Var(proxies, "proxy", "proxy URL (repeatable)")
	delay := fs.String("delay", "500ms", "pause between page requests")
	channels, err := parseFlags(fs, argv)
	if err != nil {
		return 2
	}
	if len(channels) == 0 {
		fmt.Fprintln(os.Stderr, "usage: tgscraper media <channel...> [-n N] [-d DIR]")
		return 2
	}
	d, _ := time.ParseDuration(*delay)
	scraper, err := tgscraper.NewScraper(tgscraper.WithDelay(d), tgscraper.WithProxy((*proxies)...))
	if err != nil {
		fmt.Fprintf(os.Stderr, "❌ %v\n", err)
		return 2
	}
	defer scraper.Close()

	proxy := ""
	if len(*proxies) > 0 {
		proxy = (*proxies)[0]
	}
	total := 0
	for _, ch := range channels {
		flt, _ := tgscraper.NewFilter(tgscraper.Filter{MediaOnly: true})
		messages, err := scraper.Messages(ctx, ch, tgscraper.MessageOptions{Limit: *limit, Filter: flt})
		if err != nil {
			fmt.Fprintf(os.Stderr, "❌ %v\n", err)
			return 1
		}
		files, err := tgscraper.DownloadMedia(ctx, messages, *dir, tgscraper.MediaOptions{
			Types: *types, Proxy: proxy, Workers: *mediaWorkers,
		})
		if err != nil {
			fmt.Fprintf(os.Stderr, "❌ %v\n", err)
			return 1
		}
		total += len(files)
	}
	fmt.Printf("🖼  %d files in %s\n", total, *dir)
	return 0
}

func watchCommand(ctx context.Context, argv []string) int {
	fs := flag.NewFlagSet("watch", flag.ContinueOnError)
	interval := fs.Duration("i", 60*time.Second, "time between checks")
	fs.DurationVar(interval, "interval", 60*time.Second, "time between checks (shorthand)")
	keywords := &multiFlag{}
	fs.Var(keywords, "k", "only notify on these keywords (repeatable)")
	fs.Var(keywords, "keyword", "only notify on these keywords (repeatable)")
	webhook := fs.String("webhook", "", "POST each new post as JSON to this URL")
	botToken := fs.String("bot-token", "", "Telegram bot token for notifications")
	chatID := fs.String("chat-id", "", "chat id that receives bot notifications")
	save := fs.String("save", "", "append new posts to this .jsonl file")
	backfill := fs.Int("backfill", 0, "emit N existing posts on start")
	proxies := &multiFlag{}
	fs.Var(proxies, "p", "proxy URL (repeatable)")
	fs.Var(proxies, "proxy", "proxy URL (repeatable)")
	delay := fs.String("delay", "500ms", "pause between page requests")
	channels, err := parseFlags(fs, argv)
	if err != nil {
		return 2
	}
	if len(channels) == 0 {
		fmt.Fprintln(os.Stderr, "usage: tgscraper watch <channel...> [--webhook URL]")
		return 2
	}
	if *save != "" && strings.HasSuffix(*save, ".db") {
		fmt.Fprintln(os.Stderr, "❌ SQLite saving is not ported; use a .jsonl file")
		return 2
	}

	d, _ := time.ParseDuration(*delay)
	scraper, err := tgscraper.NewScraper(tgscraper.WithDelay(d), tgscraper.WithProxy((*proxies)...))
	if err != nil {
		fmt.Fprintf(os.Stderr, "❌ %v\n", err)
		return 2
	}
	defer scraper.Close()

	handlers := []tgscraper.Handler{func(m tgscraper.Message) error {
		printMessages([]tgscraper.Message{m})
		return nil
	}}
	if *webhook != "" {
		handlers = append(handlers, tgscraper.WebhookNotifier(*webhook, 15*time.Second))
	}
	if *botToken != "" && *chatID != "" {
		handlers = append(handlers, tgscraper.TelegramNotifier(*botToken, *chatID, 15*time.Second))
	}
	if *save != "" {
		handlers = append(handlers, func(m tgscraper.Message) error {
			raw, err := json.Marshal(m)
			if err != nil {
				return err
			}
			f, err := os.OpenFile(*save, os.O_APPEND|os.O_CREATE|os.O_WRONLY, 0o644)
			if err != nil {
				return err
			}
			defer f.Close()
			_, err = f.Write(append(raw, '\n'))
			return err
		})
	}
	fmt.Fprintf(os.Stderr, "👀 Watching %s every %s — Ctrl+C to stop\n", strings.Join(channels, ", "), interval.String())
	err = tgscraper.Watch(ctx, channels, handlers, tgscraper.WatchOptions{
		Interval: *interval,
		Keywords: *keywords,
		Scraper:  scraper,
		Backfill: *backfill,
	})
	if err != nil && !errors.Is(err, context.Canceled) {
		fmt.Fprintf(os.Stderr, "❌ %v\n", err)
		return 1
	}
	return 0
}

func formatInt(n int) string {
	neg := n < 0
	if neg {
		n = -n
	}
	s := strconv.Itoa(n)
	var parts []string
	for len(s) > 3 {
		parts = append([]string{s[len(s)-3:]}, parts...)
		s = s[:len(s)-3]
	}
	parts = append([]string{s}, parts...)
	out := strings.Join(parts, ",")
	if neg {
		return "-" + out
	}
	return out
}
