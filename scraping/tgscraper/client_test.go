package tgscraper

import (
	"context"
	"errors"
	"fmt"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"
)

func pageHTML(ids []int64, before int64) string {
	var b strings.Builder
	b.WriteString(`<html><body><div class="tgme_channel_info"><div class="tgme_channel_info_header_title">Test channel</div>`)
	b.WriteString(`<div class="tgme_channel_info_counter"><span class="counter_value">1 234</span><span class="counter_type">subscribers</span></div>`)
	b.WriteString(`</div>`)
	for _, id := range ids {
		fmt.Fprintf(&b, `<div class="tgme_widget_message" data-post="test/%d">
			<div class="tgme_widget_message_text" dir="auto">post %d<br/>line two</div>
			<div class="tgme_widget_message_footer">
				<span class="tgme_widget_message_views">1.2K</span>
				<a class="tgme_widget_message_date" href="https://t.me/test/%d"><time datetime="2026-11-24T13:11:09+00:00">13:11</time></a>
			</div>
		</div>`, id, id, id)
	}
	if before > 0 {
		fmt.Fprintf(&b, `<a class="tme_messages_more" data-before="%d" href="?before=%d">more</a>`, before, before)
	}
	b.WriteString(`</body></html>`)
	return b.String()
}

func TestMessagesPagination(t *testing.T) {
	var requests int
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		requests++
		switch r.URL.Query().Get("before") {
		case "":
			fmt.Fprint(w, pageHTML([]int64{4, 5}, 5))
		case "5":
			fmt.Fprint(w, pageHTML([]int64{2, 3}, 3))
		case "3":
			fmt.Fprint(w, pageHTML([]int64{1}, 0))
		default:
			http.NotFound(w, r)
		}
	}))
	defer server.Close()

	s, err := NewScraper(WithBaseURL(server.URL+"/s/"), WithDelay(0))
	if err != nil {
		t.Fatal(err)
	}
	defer s.Close()

	messages, err := s.Messages(context.Background(), "test", MessageOptions{Limit: 0})
	if err != nil {
		t.Fatal(err)
	}
	var got []int64
	for _, m := range messages {
		got = append(got, m.ID)
	}
	want := []int64{5, 4, 3, 2, 1}
	if fmt.Sprint(got) != fmt.Sprint(want) {
		t.Errorf("ids = %v, want %v", got, want)
	}
	if requests != 3 {
		t.Errorf("requests = %d, want 3", requests)
	}
	if messages[0].Channel != "test" || messages[0].URL != "https://t.me/test/5" {
		t.Errorf("unexpected message: %+v", messages[0])
	}
	if messages[0].Views == nil || *messages[0].Views != 1200 {
		t.Errorf("views = %v, want 1200", messages[0].Views)
	}
	if !strings.Contains(messages[0].Text, "line two") {
		t.Errorf("text = %q", messages[0].Text)
	}
}

func TestMessagesLimitAndIncremental(t *testing.T) {
	calls := 0
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		calls++
		switch r.URL.Query().Get("before") {
		case "":
			fmt.Fprint(w, pageHTML([]int64{4, 5}, 5))
		default:
			fmt.Fprint(w, pageHTML([]int64{2, 3}, 0))
		}
	}))
	defer server.Close()
	s, _ := NewScraper(WithBaseURL(server.URL+"/s/"), WithDelay(0))
	defer s.Close()

	limited, err := s.Messages(context.Background(), "test", MessageOptions{Limit: 3})
	if err != nil {
		t.Fatal(err)
	}
	if len(limited) != 3 || calls != 2 {
		t.Errorf("limit: %d messages, %d calls; want 3, 2", len(limited), calls)
	}

	fresh, err := s.Messages(context.Background(), "test", MessageOptions{MinID: 4})
	if err != nil {
		t.Fatal(err)
	}
	if len(fresh) != 1 || fresh[0].ID != 5 {
		t.Errorf("incremental: %+v", fresh)
	}

	lastPage, err := s.Messages(context.Background(), "test", MessageOptions{Limit: 0, MaxPages: 1})
	if err != nil {
		t.Fatal(err)
	}
	if len(lastPage) != 2 {
		t.Errorf("MaxPages: got %d messages, want 2", len(lastPage))
	}
}

func TestRetryOnRateLimit(t *testing.T) {
	attempts := 0
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		attempts++
		if attempts == 1 {
			w.Header().Set("Retry-After", "0")
			http.Error(w, "slow down", http.StatusTooManyRequests)
			return
		}
		fmt.Fprint(w, pageHTML([]int64{1}, 0))
	}))
	defer server.Close()
	s, _ := NewScraper(WithBaseURL(server.URL+"/s/"), WithDelay(0))
	defer s.Close()

	messages, err := s.Messages(context.Background(), "test", MessageOptions{Limit: 10})
	if err != nil {
		t.Fatal(err)
	}
	if attempts != 2 || len(messages) != 1 {
		t.Errorf("attempts = %d, messages = %d; want 2, 1", attempts, len(messages))
	}
}

func TestChannelNotFound(t *testing.T) {
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		http.NotFound(w, r)
	}))
	defer server.Close()
	s, _ := NewScraper(WithBaseURL(server.URL+"/s/"), WithDelay(0))
	defer s.Close()

	_, err := s.ChannelInfo(context.Background(), "missing")
	var notFound *ChannelNotFound
	if !errors.As(err, &notFound) {
		t.Fatalf("err = %v, want ChannelNotFound", err)
	}
}

func TestDelayPacing(t *testing.T) {
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		fmt.Fprint(w, pageHTML([]int64{2, 1}, 0))
	}))
	defer server.Close()
	s, _ := NewScraper(WithBaseURL(server.URL+"/s/"), WithDelay(50*time.Millisecond))
	defer s.Close()

	start := time.Now()
	if _, err := s.Messages(context.Background(), "test", MessageOptions{Limit: 1}); err != nil {
		t.Fatal(err)
	}
	if elapsed := time.Since(start); elapsed > 2*time.Second {
		t.Errorf("unexpectedly slow: %s", elapsed)
	}
}
