package tgscraper

import (
	"context"
	"errors"
	"fmt"
	"io"
	"math"
	"math/rand/v2"
	"net"
	"net/http"
	"net/url"
	"strconv"
	"strings"
	"sync"
	"time"

	"golang.org/x/net/proxy"
)

const (
	// BaseURL is the public web preview of a channel.
	BaseURL = "https://t.me/s/"
	// DefaultUserAgent matches a normal desktop browser.
	DefaultUserAgent = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0 Safari/537.36"
)

var retryStatuses = map[int]bool{429: true, 500: true, 502: true, 503: true, 504: true}

// ScraperError is the base error of this package.
type ScraperError struct{ Msg string }

func (e *ScraperError) Error() string { return e.Msg }

// ChannelNotFound means the channel does not exist, is private, or has no
// public web preview.
type ChannelNotFound struct{ Channel string }

func (e *ChannelNotFound) Error() string {
	return fmt.Sprintf("channel %q not found or has no public preview (https://t.me/s/%s)", e.Channel, e.Channel)
}

// Option configures a Scraper.
type Option func(*Scraper) error

// WithDelay sets the pause between page requests (default 500ms).
func WithDelay(d time.Duration) Option { return func(s *Scraper) error { s.Delay = d; return nil } }

// WithTimeout sets the per-request timeout (default 20s).
func WithTimeout(d time.Duration) Option { return func(s *Scraper) error { s.Timeout = d; return nil } }

// WithRetries sets how many times a failed page request is retried (default 3).
func WithRetries(n int) Option { return func(s *Scraper) error { s.Retries = n; return nil } }

// WithProxy adds one or more http(s) or socks5 proxy URLs, rotated per request.
func WithProxy(proxies ...string) Option {
	return func(s *Scraper) error {
		for _, p := range proxies {
			if strings.TrimSpace(p) == "" {
				continue
			}
			if _, err := url.Parse(p); err != nil {
				return fmt.Errorf("invalid proxy %q: %w", p, err)
			}
		}
		s.Proxies = append(s.Proxies, proxies...)
		return nil
	}
}

// WithBaseURL points the scraper at another host (tests, mirrors).
func WithBaseURL(base string) Option {
	return func(s *Scraper) error {
		if base == "" {
			return errors.New("base URL is empty")
		}
		s.BaseURL = base
		return nil
	}
}

// WithUserAgent overrides the User-Agent header.
func WithUserAgent(ua string) Option {
	return func(s *Scraper) error { s.UserAgent = ua; return nil }
}

// WithHTTPClients uses your own clients (one per proxy slot) instead of the
// defaults; useful for tests and custom transports.
func WithHTTPClients(clients ...*http.Client) Option {
	return func(s *Scraper) error {
		if len(clients) == 0 {
			return errors.New("WithHTTPClients needs at least one client")
		}
		s.clients = clients
		return nil
	}
}

// Scraper walks t.me/s/<channel> pages and parses them.
type Scraper struct {
	Delay     time.Duration
	Timeout   time.Duration
	Retries   int
	Proxies   []string
	UserAgent string
	BaseURL   string

	clients []*http.Client

	mu          sync.Mutex
	next        int
	lastRequest time.Time
}

// NewScraper builds a scraper with the same defaults as the Python package:
// 20s timeout, 3 retries, 500ms between pages.
func NewScraper(opts ...Option) (*Scraper, error) {
	s := &Scraper{
		Delay:     500 * time.Millisecond,
		Timeout:   20 * time.Second,
		Retries:   3,
		UserAgent: DefaultUserAgent,
		BaseURL:   BaseURL,
	}
	for _, opt := range opts {
		if err := opt(s); err != nil {
			return nil, err
		}
	}
	if s.clients == nil {
		proxies := s.Proxies
		if len(proxies) == 0 {
			proxies = []string{""}
		}
		for _, p := range proxies {
			client, err := newHTTPClient(p, s.Timeout)
			if err != nil {
				s.Close()
				return nil, err
			}
			s.clients = append(s.clients, client)
		}
	}
	return s, nil
}

func newHTTPClient(proxyURL string, timeout time.Duration) (*http.Client, error) {
	transport, ok := http.DefaultTransport.(*http.Transport)
	var t *http.Transport
	if ok {
		t = transport.Clone()
	} else {
		t = &http.Transport{Proxy: http.ProxyFromEnvironment}
	}
	t.MaxIdleConnsPerHost = 4
	if proxyURL != "" {
		u, err := url.Parse(proxyURL)
		if err != nil {
			return nil, fmt.Errorf("invalid proxy %q: %w", proxyURL, err)
		}
		switch strings.ToLower(u.Scheme) {
		case "http", "https":
			t.Proxy = http.ProxyURL(u)
		case "socks5", "socks5h":
			dialer, err := proxy.SOCKS5("tcp", u.Host, nil, proxy.Direct)
			if err != nil {
				return nil, fmt.Errorf("invalid socks5 proxy %q: %w", proxyURL, err)
			}
			if cd, ok := dialer.(proxy.ContextDialer); ok {
				t.DialContext = func(ctx context.Context, network, addr string) (net.Conn, error) {
					return cd.DialContext(ctx, network, addr)
				}
			} else {
				t.DialContext = func(_ context.Context, network, addr string) (net.Conn, error) {
					return dialer.Dial(network, addr)
				}
			}
		default:
			return nil, fmt.Errorf("unsupported proxy scheme %q (use http, https or socks5)", u.Scheme)
		}
	}
	return &http.Client{
		Transport: t,
		Timeout:   timeout,
		CheckRedirect: func(*http.Request, []*http.Request) error {
			return http.ErrUseLastResponse
		},
	}, nil
}

// Close releases idle connections.
func (s *Scraper) Close() {
	for _, c := range s.clients {
		c.CloseIdleConnections()
	}
}

func (s *Scraper) client() *http.Client {
	s.mu.Lock()
	defer s.mu.Unlock()
	c := s.clients[s.next%len(s.clients)]
	s.next++
	return c
}

func (s *Scraper) pace(ctx context.Context, interval time.Duration) error {
	if interval <= 0 {
		return nil
	}
	s.mu.Lock()
	wait := interval - time.Since(s.lastRequest)
	s.mu.Unlock()
	if wait > 0 {
		if err := sleepCtx(ctx, wait); err != nil {
			return err
		}
	}
	s.mu.Lock()
	s.lastRequest = time.Now()
	s.mu.Unlock()
	return nil
}

func (s *Scraper) backoff(attempt int, response *http.Response) time.Duration {
	if response != nil {
		if v := response.Header.Get("Retry-After"); v != "" {
			if secs, err := strconv.Atoi(strings.TrimSpace(v)); err == nil {
				return time.Duration(secs) * time.Second
			}
		}
	}
	base := math.Max(float64(s.Delay), float64(500*time.Millisecond))
	seconds := math.Min(30, math.Pow(2, float64(attempt))*base/float64(time.Second))
	return time.Duration(seconds*float64(time.Second)) + time.Duration(rand.Float64()*0.3*float64(time.Second))
}

func sleepCtx(ctx context.Context, d time.Duration) error {
	timer := time.NewTimer(d)
	defer timer.Stop()
	select {
	case <-ctx.Done():
		return ctx.Err()
	case <-timer.C:
		return nil
	}
}

func (s *Scraper) get(ctx context.Context, channel string, before int64, query string, interval time.Duration) (string, error) {
	params := url.Values{}
	if before > 0 {
		params.Set("before", strconv.FormatInt(before, 10))
	}
	if query != "" {
		params.Set("q", query)
	}
	target := s.BaseURL + channel
	if encoded := params.Encode(); encoded != "" {
		target += "?" + encoded
	}

	var lastErr error
	for attempt := 0; attempt <= s.Retries; attempt++ {
		if err := s.pace(ctx, interval); err != nil {
			return "", err
		}
		req, err := http.NewRequestWithContext(ctx, http.MethodGet, target, nil)
		if err != nil {
			return "", &ScraperError{Msg: err.Error()}
		}
		req.Header.Set("User-Agent", s.UserAgent)
		req.Header.Set("Accept-Language", "en-US,en;q=0.9")

		resp, err := s.client().Do(req)
		if err != nil {
			lastErr = err
			if attempt >= s.Retries {
				return "", &ScraperError{Msg: fmt.Sprintf("network error for %s: %v", target, err)}
			}
			if err := sleepCtx(ctx, s.backoff(attempt, nil)); err != nil {
				return "", err
			}
			continue
		}
		body, readErr := io.ReadAll(resp.Body)
		resp.Body.Close()
		if readErr != nil {
			lastErr = readErr
			if attempt >= s.Retries {
				return "", &ScraperError{Msg: fmt.Sprintf("reading %s: %v", target, readErr)}
			}
			continue
		}

		if resp.StatusCode == http.StatusNotFound || (resp.StatusCode >= 300 && resp.StatusCode < 400) {
			return "", &ChannelNotFound{Channel: channel}
		}
		if retryStatuses[resp.StatusCode] && attempt < s.Retries {
			lastErr = fmt.Errorf("HTTP %d", resp.StatusCode)
			if err := sleepCtx(ctx, s.backoff(attempt, resp)); err != nil {
				return "", err
			}
			continue
		}
		if resp.StatusCode != http.StatusOK {
			return "", &ScraperError{Msg: fmt.Sprintf("HTTP %d for %s", resp.StatusCode, target)}
		}
		return string(body), nil
	}
	return "", &ScraperError{Msg: fmt.Sprintf("giving up on %s: %v", target, lastErr)}
}

// Page fetches and parses one page. before=0 starts at the newest posts.
func (s *Scraper) Page(ctx context.Context, channel string, before int64, query string) (*Page, error) {
	name, err := NormalizeChannel(channel)
	if err != nil {
		return nil, err
	}
	return s.page(ctx, name, before, query, s.Delay)
}

// page is Page with an explicit pacing interval (delay/workers for parallel walks).
func (s *Scraper) page(ctx context.Context, name string, before int64, query string, interval time.Duration) (*Page, error) {
	document, err := s.get(ctx, name, before, query, interval)
	if err != nil {
		return nil, err
	}
	return ParsePage(document, name)
}

// MessageOptions controls Messages and EachMessage.
type MessageOptions struct {
	Limit    int    // 0 = whole history
	Query    string // Telegram server-side search
	MinID    int64  // stop at ids <= MinID (incremental scraping)
	Before   int64  // start older than this id
	MaxPages int    // safety cap, 0 = none
	Filter   *Filter
	Workers  int // parallel page fetches for finite limits (0/1 = sequential)
}

// Messages returns up to Limit messages, newest first. With Workers > 1 a
// finite Limits scrape fetches pages in parallel by probing older post ids;
// filtered, incremental and whole-history scrapes stay sequential.
func (s *Scraper) Messages(ctx context.Context, channel string, opts MessageOptions) ([]Message, error) {
	name, err := NormalizeChannel(channel)
	if err != nil {
		return nil, err
	}
	workers := opts.Workers
	if workers < 1 {
		workers = 1
	}
	if workers > 1 && opts.Limit > 0 && opts.Filter.Empty() && opts.MinID == 0 {
		return s.seekMessages(ctx, name, opts, workers)
	}
	return s.walkMessages(ctx, name, opts)
}

// walkMessages is the sequential pagination walk.
func (s *Scraper) walkMessages(ctx context.Context, name string, opts MessageOptions) ([]Message, error) {
	var out []Message
	seen := map[int64]struct{}{}
	before := opts.Before

	for pageNo := 1; ; pageNo++ {
		page, err := s.Page(ctx, name, before, opts.Query)
		if err != nil {
			return out, err
		}
		done := false
		for i := len(page.Messages) - 1; i >= 0; i-- {
			m := page.Messages[i]
			if _, ok := seen[m.ID]; ok {
				continue
			}
			seen[m.ID] = struct{}{}
			if opts.MinID > 0 && m.ID <= opts.MinID {
				done = true
				break
			}
			if opts.Filter != nil && opts.Filter.Since != nil && m.Date != nil && m.Date.Before(*opts.Filter.Since) {
				done = true
				break
			}
			if opts.Filter != nil && !opts.Filter.Matches(m) {
				continue
			}
			out = append(out, m)
			if opts.Limit > 0 && len(out) >= opts.Limit {
				done = true
				break
			}
		}
		before = page.Before
		if done || before == 0 || (opts.MaxPages > 0 && pageNo >= opts.MaxPages) {
			return out, nil
		}
	}
}

// EachMessage streams messages newest first to fn; returning false from fn stops.
func (s *Scraper) EachMessage(ctx context.Context, channel string, opts MessageOptions, fn func(Message) bool) error {
	name, err := NormalizeChannel(channel)
	if err != nil {
		return err
	}
	seen := map[int64]struct{}{}
	before := opts.Before
	count := 0
	for pageNo := 1; ; pageNo++ {
		page, err := s.Page(ctx, name, before, opts.Query)
		if err != nil {
			return err
		}
		done := false
		for i := len(page.Messages) - 1; i >= 0; i-- {
			m := page.Messages[i]
			if _, ok := seen[m.ID]; ok {
				continue
			}
			seen[m.ID] = struct{}{}
			if opts.MinID > 0 && m.ID <= opts.MinID {
				done = true
				break
			}
			if opts.Filter != nil && opts.Filter.Since != nil && m.Date != nil && m.Date.Before(*opts.Filter.Since) {
				done = true
				break
			}
			if opts.Filter != nil && !opts.Filter.Matches(m) {
				continue
			}
			count++
			if !fn(m) {
				return nil
			}
			if opts.Limit > 0 && count >= opts.Limit {
				done = true
				break
			}
		}
		before = page.Before
		if done || before == 0 || (opts.MaxPages > 0 && pageNo >= opts.MaxPages) {
			return nil
		}
	}
}

// ChannelInfo returns the title, description, subscriber count and photo.
func (s *Scraper) ChannelInfo(ctx context.Context, channel string) (Channel, error) {
	page, err := s.Page(ctx, channel, 0, "")
	if err != nil {
		return Channel{}, err
	}
	return page.Channel, nil
}

// GetMessage fetches one message by id; nil when it was deleted.
func (s *Scraper) GetMessage(ctx context.Context, channel string, id int64) (*Message, error) {
	page, err := s.Page(ctx, channel, id+1, "")
	if err != nil {
		return nil, err
	}
	for _, m := range page.Messages {
		if m.ID == id {
			copied := m
			return &copied, nil
		}
	}
	return nil, nil
}

// Scrape is the one-shot convenience wrapper: newest Limit messages.
func Scrape(ctx context.Context, channel string, limit int, opts ...Option) ([]Message, error) {
	s, err := NewScraper(opts...)
	if err != nil {
		return nil, err
	}
	defer s.Close()
	return s.Messages(ctx, channel, MessageOptions{Limit: limit})
}

// ChannelInfo is the one-shot convenience wrapper around Scraper.ChannelInfo.
func ChannelInfo(ctx context.Context, channel string, opts ...Option) (Channel, error) {
	s, err := NewScraper(opts...)
	if err != nil {
		return Channel{}, err
	}
	defer s.Close()
	return s.ChannelInfo(ctx, channel)
}
