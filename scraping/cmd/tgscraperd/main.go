// Command tgscraperd exposes the Telegram web-preview scraper over a small
// internal HTTP API. It is deployed next to the Laravel API and called from a
// queued import job, so the PHP image does not need a Go toolchain.
package main

import (
	"context"
	"crypto/subtle"
	"encoding/json"
	"errors"
	"fmt"
	"log"
	"net/http"
	"os"
	"os/signal"
	"strings"
	"syscall"
	"time"

	"bayt-al-hikmah/scraping/tgscraper"
)

const (
	maxBodyBytes = 4 << 10
	maxPosts     = 100
)

type scrapeRequest struct {
	Channel string `json:"channel"`
	Limit   int    `json:"limit"`
	Before  int64  `json:"before"`
}

type post struct {
	ID      int64             `json:"id"`
	Channel string            `json:"channel"`
	URL     string            `json:"url"`
	Date    *string           `json:"date"`
	Text    string            `json:"text"`
	Media   []tgscraper.Media `json:"media"`
}

type scrapeResponse struct {
	Channel    string `json:"channel"`
	Count      int    `json:"count"`
	Posts      []post `json:"posts"`
	HasMore    bool   `json:"has_more"`
	NextBefore *int64 `json:"next_before"`
}

type errorResponse struct {
	Code    string `json:"code"`
	Message string `json:"message"`
}

type fetchFunc func(context.Context, string, int, int64) ([]tgscraper.Message, error)

type server struct {
	token string
	fetch fetchFunc
	log   *log.Logger
}

func main() {
	token := strings.TrimSpace(os.Getenv("TGSCRAPER_TOKEN"))
	if token == "" {
		log.Fatal("TGSCRAPER_TOKEN is required")
	}

	addr := strings.TrimSpace(os.Getenv("TGSCRAPER_ADDR"))
	if addr == "" {
		addr = ":8090"
	}

	srv := &server{
		token: token,
		fetch: fetchChannel,
		log:   log.New(os.Stderr, "tgscraperd ", log.LstdFlags|log.LUTC),
	}

	mux := http.NewServeMux()
	mux.HandleFunc("GET /healthz", srv.health)
	mux.HandleFunc("POST /scrape", srv.scrape)

	httpServer := &http.Server{
		Addr:              addr,
		Handler:           requestLogger(srv.log, mux),
		ReadHeaderTimeout: 5 * time.Second,
		ReadTimeout:       10 * time.Second,
		WriteTimeout:      120 * time.Second,
		IdleTimeout:       60 * time.Second,
	}

	ctx, stop := signal.NotifyContext(context.Background(), syscall.SIGINT, syscall.SIGTERM)
	defer stop()

	go func() {
		srv.log.Printf("listening on %s", addr)
		if err := httpServer.ListenAndServe(); err != nil && !errors.Is(err, http.ErrServerClosed) {
			srv.log.Fatalf("listen: %v", err)
		}
	}()

	<-ctx.Done()
	srv.log.Print("shutting down")

	shutdownCtx, cancel := context.WithTimeout(context.Background(), 10*time.Second)
	defer cancel()

	if err := httpServer.Shutdown(shutdownCtx); err != nil {
		srv.log.Printf("shutdown: %v", err)
	}
}

func (s *server) health(w http.ResponseWriter, _ *http.Request) {
	writeJSON(w, http.StatusOK, map[string]bool{"ok": true})
}

func (s *server) scrape(w http.ResponseWriter, r *http.Request) {
	if !s.authorized(r) {
		writeJSON(w, http.StatusUnauthorized, errorResponse{Code: "unauthorized", Message: "Invalid or missing scraper token."})
		return
	}

	r.Body = http.MaxBytesReader(w, r.Body, maxBodyBytes)
	var input scrapeRequest
	if err := json.NewDecoder(r.Body).Decode(&input); err != nil {
		writeJSON(w, http.StatusBadRequest, errorResponse{Code: "invalid_json", Message: "Body must be JSON with channel and limit."})
		return
	}

	channel, err := tgscraper.NormalizeChannel(input.Channel)
	if err != nil {
		writeJSON(w, http.StatusBadRequest, errorResponse{Code: "invalid_channel", Message: err.Error()})
		return
	}

	limit := input.Limit
	if limit <= 0 {
		limit = 20
	}
	if limit > maxPosts {
		limit = maxPosts
	}

	ctx, cancel := context.WithTimeout(r.Context(), 90*time.Second)
	defer cancel()

	messages, err := s.fetch(ctx, channel, limit+1, input.Before)
	if err != nil {
		var notFound *tgscraper.ChannelNotFound
		if errors.As(err, &notFound) {
			writeJSON(w, http.StatusNotFound, errorResponse{Code: "channel_not_found", Message: notFound.Error()})
			return
		}

		writeJSON(w, http.StatusBadGateway, errorResponse{Code: "telegram_error", Message: "Telegram could not be read right now."})
		s.log.Printf("scrape %s failed: %v", channel, err)
		return
	}

	hasMore := len(messages) > limit
	if hasMore {
		messages = messages[:limit]
	}

	var nextBefore *int64
	if hasMore && len(messages) > 0 {
		oldest := messages[len(messages)-1].ID
		nextBefore = &oldest
	}

	posts := make([]post, 0, len(messages))
	for _, message := range messages {
		if strings.TrimSpace(message.Text) == "" {
			continue
		}

		var date *string
		if message.Date != nil {
			formatted := message.Date.Format(tgscraper.DateLayout)
			date = &formatted
		}

		posts = append(posts, post{
			ID:      message.ID,
			Channel: message.Channel,
			URL:     message.URL,
			Date:    date,
			Text:    message.Text,
			Media:   message.Media,
		})
	}

	writeJSON(w, http.StatusOK, scrapeResponse{
		Channel:    channel,
		Count:      len(posts),
		Posts:      posts,
		HasMore:    hasMore,
		NextBefore: nextBefore,
	})
}

func (s *server) authorized(r *http.Request) bool {
	header := r.Header.Get("Authorization")
	const prefix = "Bearer "
	if !strings.HasPrefix(header, prefix) {
		return false
	}

	got := strings.TrimSpace(strings.TrimPrefix(header, prefix))

	return subtle.ConstantTimeCompare([]byte(got), []byte(s.token)) == 1
}

func fetchChannel(ctx context.Context, channel string, limit int, before int64) ([]tgscraper.Message, error) {
	scraper, err := tgscraper.NewScraper(
		tgscraper.WithDelay(500*time.Millisecond),
		tgscraper.WithTimeout(20*time.Second),
		tgscraper.WithRetries(3),
	)
	if err != nil {
		return nil, fmt.Errorf("creating scraper: %w", err)
	}
	defer scraper.Close()

	return scraper.Messages(ctx, channel, tgscraper.MessageOptions{
		Limit:   limit,
		Before:  before,
		Workers: 2,
	})
}

func writeJSON(w http.ResponseWriter, status int, value any) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.WriteHeader(status)
	if err := json.NewEncoder(w).Encode(value); err != nil {
		log.Printf("write response: %v", err)
	}
}

type statusRecorder struct {
	http.ResponseWriter
	status int
}

func (r *statusRecorder) WriteHeader(status int) {
	r.status = status
	r.ResponseWriter.WriteHeader(status)
}

func requestLogger(logger *log.Logger, next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		start := time.Now()
		recorder := &statusRecorder{ResponseWriter: w, status: http.StatusOK}
		next.ServeHTTP(recorder, r)
		logger.Printf("%s %s %d %s", r.Method, r.URL.Path, recorder.status, time.Since(start).Round(time.Millisecond))
	})
}
