package tgscraper

import (
	"context"
	"encoding/json"
	"fmt"
	"net/http"
	"strings"
	"time"
)

// Handler is called for every newly seen message.
type Handler func(Message) error

// WatchOptions configures Watch.
type WatchOptions struct {
	Interval time.Duration
	Keywords []string
	Scraper  *Scraper
	Backfill int // how many existing posts to emit on start
}

// Watch polls channels and calls every handler for each new message.
// It returns when ctx is cancelled or a channel keeps failing (the error is
// only returned if no poll succeeded before).
func Watch(ctx context.Context, channels []string, handlers []Handler, opts WatchOptions) error {
	interval := opts.Interval
	if interval <= 0 {
		interval = 60 * time.Second
	}
	own := false
	scraper := opts.Scraper
	if scraper == nil {
		var err error
		scraper, err = NewScraper()
		if err != nil {
			return err
		}
		own = true
	}
	if own {
		defer scraper.Close()
	}

	names := make([]string, 0, len(channels))
	for _, c := range channels {
		name, err := NormalizeChannel(c)
		if err != nil {
			return err
		}
		names = append(names, name)
	}

	last := map[string]int64{}
	for _, ch := range names {
		limit := max(opts.Backfill, 1)
		recent, err := scraper.Messages(ctx, ch, MessageOptions{Limit: limit})
		if err != nil {
			return err
		}
		for _, m := range recent {
			if m.ID > last[ch] {
				last[ch] = m.ID
			}
		}
		if opts.Backfill > 0 {
			// recent is newest-first; emit the newest N oldest-first.
			end := min(opts.Backfill, len(recent))
			for i := end - 1; i >= 0; i-- {
				if err := dispatch(recent[i], handlers, opts.Keywords); err != nil {
					return err
				}
			}
		}
	}

	ticker := time.NewTicker(interval)
	defer ticker.Stop()
	for {
		select {
		case <-ctx.Done():
			return ctx.Err()
		case <-ticker.C:
		}
		for _, ch := range names {
			newMessages, err := scraper.Messages(ctx, ch, MessageOptions{Limit: 0, MinID: last[ch], MaxPages: 5})
			if err != nil {
				continue
			}
			for i := len(newMessages) - 1; i >= 0; i-- {
				msg := newMessages[i]
				if err := dispatch(msg, handlers, opts.Keywords); err != nil {
					return err
				}
				if msg.ID > last[ch] {
					last[ch] = msg.ID
				}
			}
		}
	}
}

func dispatch(msg Message, handlers []Handler, keywords []string) error {
	if len(keywords) > 0 {
		text := strings.ToLower(msg.Text)
		found := false
		for _, k := range keywords {
			if strings.Contains(text, strings.ToLower(k)) {
				found = true
				break
			}
		}
		if !found {
			return nil
		}
	}
	for _, handler := range handlers {
		if handler == nil {
			continue
		}
		if err := handler(msg); err != nil {
			return err
		}
	}
	return nil
}

// WebhookNotifier POSTs every new message as JSON to url
// (Slack, Discord, n8n, your own API...).
func WebhookNotifier(url string, timeout time.Duration) Handler {
	if timeout <= 0 {
		timeout = 15 * time.Second
	}
	client := &http.Client{Timeout: timeout}
	return func(msg Message) error {
		payload, err := json.Marshal(msg)
		if err != nil {
			return err
		}
		req, err := http.NewRequest(http.MethodPost, url, strings.NewReader(string(payload)))
		if err != nil {
			return err
		}
		req.Header.Set("Content-Type", "application/json")
		resp, err := client.Do(req)
		if err != nil {
			return err
		}
		defer resp.Body.Close()
		if resp.StatusCode >= 300 {
			return fmt.Errorf("webhook returned HTTP %d", resp.StatusCode)
		}
		return nil
	}
}

// TelegramNotifier forwards new posts through a Telegram bot
// (create one with @BotFather).
func TelegramNotifier(botToken, chatID string, timeout time.Duration) Handler {
	if timeout <= 0 {
		timeout = 15 * time.Second
	}
	api := fmt.Sprintf("https://api.telegram.org/bot%s/sendMessage", botToken)
	client := &http.Client{Timeout: timeout}
	return func(msg Message) error {
		text := fmt.Sprintf("📢 %s\n\n%s\n\n%s", msg.Channel, msg.Text, msg.URL)
		if len([]rune(text)) > 4096 {
			text = string([]rune(text)[:4096])
		}
		body, err := json.Marshal(map[string]string{"chat_id": chatID, "text": text})
		if err != nil {
			return err
		}
		req, err := http.NewRequest(http.MethodPost, api, strings.NewReader(string(body)))
		if err != nil {
			return err
		}
		req.Header.Set("Content-Type", "application/json")
		resp, err := client.Do(req)
		if err != nil {
			return err
		}
		defer resp.Body.Close()
		if resp.StatusCode >= 300 {
			return fmt.Errorf("telegram bot notification returned HTTP %d", resp.StatusCode)
		}
		return nil
	}
}
