package tgscraper

import (
	"context"
	"fmt"
	"net/http"
	"net/http/httptest"
	"strconv"
	"sync/atomic"
	"testing"
	"time"
)

// mockChannel serves a virtual t.me/s/<name> channel with sparse post ids and
// a page size that depends on the requested cursor, to stress the id-span
// estimation of the parallel seek.
func mockChannel(t *testing.T, ids []int64) (*httptest.Server, *atomic.Int64) {
	t.Helper()
	var requests atomic.Int64
	pageSize := func(before int64) int {
		return 5 + int((before/7)%16)
	}
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		requests.Add(1)
		before, _ := strconv.ParseInt(r.URL.Query().Get("before"), 10, 64)
		selected := make([]int64, 0, len(ids))
		for _, id := range ids {
			if before == 0 || id < before {
				selected = append(selected, id)
			}
		}
		if len(selected) == 0 {
			fmt.Fprint(w, pageHTML(nil, 0))
			return
		}
		size := pageSize(before)
		start := len(selected) - size
		if start < 0 {
			start = 0
		}
		page := selected[start:]
		more := int64(0)
		if start > 0 {
			more = page[0]
		}
		fmt.Fprint(w, pageHTML(page, more))
	}))
	t.Cleanup(server.Close)
	return server, &requests
}

func sparseIDs(count int) []int64 {
	ids := make([]int64, count)
	id := int64(1000)
	for i := range ids {
		id += 1 + int64((i*7)%17)
		ids[i] = id
	}
	return ids
}

func TestSeekMatchesSequential(t *testing.T) {
	ids := sparseIDs(600)
	server, _ := mockChannel(t, ids)
	s, err := NewScraper(WithBaseURL(server.URL+"/s/"), WithDelay(0))
	if err != nil {
		t.Fatal(err)
	}
	defer s.Close()
	ctx := context.Background()

	for _, limit := range []int{1, 6, 25, 137, 500, 2000} {
		sequential, err := s.Messages(ctx, "test", MessageOptions{Limit: limit})
		if err != nil {
			t.Fatalf("limit %d sequential: %v", limit, err)
		}
		parallel, err := s.Messages(ctx, "test", MessageOptions{Limit: limit, Workers: 4})
		if err != nil {
			t.Fatalf("limit %d parallel: %v", limit, err)
		}
		if len(sequential) != len(parallel) {
			t.Fatalf("limit %d: %d sequential vs %d parallel messages", limit, len(sequential), len(parallel))
		}
		for i := range sequential {
			if sequential[i].ID != parallel[i].ID {
				t.Fatalf("limit %d: id mismatch at %d: %d vs %d", limit, i, sequential[i].ID, parallel[i].ID)
			}
		}
		if len(parallel) == 0 {
			t.Fatalf("limit %d: no messages", limit)
		}
		if limit < len(ids) && len(parallel) != limit {
			t.Fatalf("limit %d: got %d messages", limit, len(parallel))
		}
	}
}

func TestSeekUsesParallelRequests(t *testing.T) {
	ids := sparseIDs(1200)
	server, requests := mockChannel(t, ids)
	s, err := NewScraper(WithBaseURL(server.URL+"/s/"), WithDelay(0))
	if err != nil {
		t.Fatal(err)
	}
	defer s.Close()

	start := time.Now()
	messages, err := s.Messages(context.Background(), "test", MessageOptions{Limit: 600, Workers: 8})
	if err != nil {
		t.Fatal(err)
	}
	if len(messages) != 600 {
		t.Fatalf("got %d messages, want 600", len(messages))
	}
	if requests.Load() < 30 {
		t.Errorf("only %d requests, expected the seek to probe many pages", requests.Load())
	}
	if elapsed := time.Since(start); elapsed > 10*time.Second {
		t.Errorf("seek took %s", elapsed)
	}
}

func TestScrapeMany(t *testing.T) {
	ids := sparseIDs(300)
	server, _ := mockChannel(t, ids)
	s, err := NewScraper(WithBaseURL(server.URL+"/s/"), WithDelay(0))
	if err != nil {
		t.Fatal(err)
	}
	defer s.Close()

	results := s.ScrapeMany(context.Background(), []string{"a", "b", "c"}, MessageOptions{Limit: 40, Workers: 2}, 3)
	if len(results) != 3 {
		t.Fatalf("got %d results", len(results))
	}
	for _, result := range results {
		if result.Err != nil {
			t.Errorf("%s: %v", result.Channel, result.Err)
		}
		if len(result.Messages) != 40 {
			t.Errorf("%s: %d messages", result.Channel, len(result.Messages))
		}
	}
}

func TestSeekWithFilterStaysSequential(t *testing.T) {
	ids := sparseIDs(80)
	server, requests := mockChannel(t, ids)
	s, err := NewScraper(WithBaseURL(server.URL+"/s/"), WithDelay(0))
	if err != nil {
		t.Fatal(err)
	}
	defer s.Close()

	filter, err := NewFilter(Filter{Keywords: []string{"post"}})
	if err != nil {
		t.Fatal(err)
	}
	messages, err := s.Messages(context.Background(), "test", MessageOptions{Limit: 3, Workers: 8, Filter: filter})
	if err != nil {
		t.Fatal(err)
	}
	if len(messages) != 3 {
		t.Fatalf("got %d messages, want 3", len(messages))
	}
	if requests.Load() > 6 {
		t.Errorf("filtered scrape made %d requests; it should walk sequentially", requests.Load())
	}
}
