package main

import (
	"context"
	"encoding/json"
	"errors"
	"io"
	"log"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"

	"bayt-al-hikmah/scraping/tgscraper"
)

func testServer(fetch fetchFunc) *server {
	return &server{
		token: "secret",
		fetch: fetch,
		log:   log.New(io.Discard, "", 0),
	}
}

func request(t *testing.T, srv *server, body string, token string) *httptest.ResponseRecorder {
	t.Helper()

	req := httptest.NewRequest(http.MethodPost, "/scrape", strings.NewReader(body))
	req.Header.Set("Content-Type", "application/json")
	if token != "" {
		req.Header.Set("Authorization", "Bearer "+token)
	}

	recorder := httptest.NewRecorder()
	srv.scrape(recorder, req)

	return recorder
}

func TestHealth(t *testing.T) {
	recorder := httptest.NewRecorder()
	testServer(nil).health(recorder, httptest.NewRequest(http.MethodGet, "/healthz", nil))

	if recorder.Code != http.StatusOK {
		t.Fatalf("status = %d", recorder.Code)
	}
	if recorder.Body.String() != "{\"ok\":true}\n" {
		t.Fatalf("body = %q", recorder.Body.String())
	}
}

func TestScrapeRequiresToken(t *testing.T) {
	recorder := request(t, testServer(nil), `{"channel":"ilmsafi"}`, "")
	if recorder.Code != http.StatusUnauthorized {
		t.Fatalf("status = %d", recorder.Code)
	}
}

func TestScrapeRejectsBadInput(t *testing.T) {
	srv := testServer(nil)

	if got := request(t, srv, `{`, "secret").Code; got != http.StatusBadRequest {
		t.Fatalf("bad json status = %d", got)
	}
	if got := request(t, srv, `{"channel":"t.me/+private"}`, "secret").Code; got != http.StatusBadRequest {
		t.Fatalf("bad channel status = %d", got)
	}
}

func TestScrapeNormalizesAndCapsLimit(t *testing.T) {
	var gotChannel string
	var gotLimit int

	srv := testServer(func(_ context.Context, channel string, limit int, before int64) ([]tgscraper.Message, error) {
		gotChannel = channel
		gotLimit = limit
		return nil, nil
	})

	recorder := request(t, srv, `{"channel":"https://t.me/ilmsafi","limit":1000}`, "secret")
	if recorder.Code != http.StatusOK {
		t.Fatalf("status = %d body = %s", recorder.Code, recorder.Body.String())
	}
	if gotChannel != "ilmsafi" || gotLimit != maxPosts+1 {
		t.Fatalf("fetch called with %q/%d", gotChannel, gotLimit)
	}
}

func TestScrapeReturnsPostsWithoutEmptyText(t *testing.T) {
	date := time.Date(2026, 11, 24, 13, 11, 0, 0, time.UTC)
	url := "https://cdn.example/cover.jpg"

	srv := testServer(func(context.Context, string, int, int64) ([]tgscraper.Message, error) {
		return []tgscraper.Message{
			{ID: 1, Channel: "ilmsafi", URL: "https://t.me/ilmsafi/1", Text: "  ", Date: &date},
			{
				ID:      2,
				Channel: "ilmsafi",
				URL:     "https://t.me/ilmsafi/2",
				Text:    "الاقتداء في معرفة الوقف والابتداء",
				Date:    &date,
				Media:   []tgscraper.Media{{Type: "photo", URL: &url}},
			},
		}, nil
	})

	recorder := request(t, srv, `{"channel":"ilmsafi"}`, "secret")
	if recorder.Code != http.StatusOK {
		t.Fatalf("status = %d", recorder.Code)
	}

	var response scrapeResponse
	if err := json.Unmarshal(recorder.Body.Bytes(), &response); err != nil {
		t.Fatal(err)
	}
	if response.Channel != "ilmsafi" || response.Count != 1 || len(response.Posts) != 1 {
		t.Fatalf("response = %+v", response)
	}
	if response.Posts[0].ID != 2 || response.Posts[0].Date == nil || *response.Posts[0].Date != "2026-11-24T13:11:00+00:00" {
		t.Fatalf("post = %+v", response.Posts[0])
	}
	if len(response.Posts[0].Media) != 1 || response.Posts[0].Media[0].URL == nil {
		t.Fatalf("media = %+v", response.Posts[0].Media)
	}
}

func TestScrapePassesBeforeAndReportsMorePages(t *testing.T) {
	var gotBefore int64
	var gotLimit int

	srv := testServer(func(_ context.Context, channel string, limit int, before int64) ([]tgscraper.Message, error) {
		gotBefore = before
		gotLimit = limit
		messages := make([]tgscraper.Message, 0, limit)
		for i := 0; i < limit; i++ {
			messages = append(messages, tgscraper.Message{
				ID:      int64(100 - i),
				Channel: "ilmsafi",
				URL:     "https://t.me/ilmsafi/x",
				Text:    "كتاب",
			})
		}
		return messages, nil
	})

	recorder := request(t, srv, `{"channel":"ilmsafi","limit":2,"before":200}`, "secret")
	if recorder.Code != http.StatusOK {
		t.Fatalf("status = %d body = %s", recorder.Code, recorder.Body.String())
	}

	var response scrapeResponse
	if err := json.Unmarshal(recorder.Body.Bytes(), &response); err != nil {
		t.Fatal(err)
	}
	if gotBefore != 200 || gotLimit != 3 {
		t.Fatalf("fetch called with before=%d limit=%d", gotBefore, gotLimit)
	}
	if !response.HasMore || response.NextBefore == nil || *response.NextBefore != 99 {
		t.Fatalf("pagination = has_more:%v next_before:%v", response.HasMore, response.NextBefore)
	}
	if response.Count != 2 || len(response.Posts) != 2 || response.Posts[1].ID != 99 {
		t.Fatalf("response = %+v", response)
	}
}

func TestScrapeMapsMissingChannel(t *testing.T) {
	srv := testServer(func(context.Context, string, int, int64) ([]tgscraper.Message, error) {
		return nil, &tgscraper.ChannelNotFound{Channel: "nope"}
	})

	recorder := request(t, srv, `{"channel":"nope"}`, "secret")
	if recorder.Code != http.StatusNotFound {
		t.Fatalf("status = %d", recorder.Code)
	}

	var response errorResponse
	if err := json.Unmarshal(recorder.Body.Bytes(), &response); err != nil {
		t.Fatal(err)
	}
	if response.Code != "channel_not_found" {
		t.Fatalf("code = %q", response.Code)
	}

	srv = testServer(func(context.Context, string, int, int64) ([]tgscraper.Message, error) {
		return nil, errors.New("boom")
	})
	recorder = request(t, srv, `{"channel":"ilmsafi"}`, "secret")
	if recorder.Code != http.StatusBadGateway {
		t.Fatalf("status = %d", recorder.Code)
	}
}
