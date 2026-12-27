package tgscraper

import (
	"context"
	"errors"
	"net"
	"os"
	"testing"
)

// TestLiveScrape hits the real Telegram web preview. Enable with:
//
//	TGSCRAPER_LIVE=1 go test ./tgscraper -run TestLiveScrape -v
func TestLiveScrape(t *testing.T) {
	if os.Getenv("TGSCRAPER_LIVE") == "" {
		t.Skip("set TGSCRAPER_LIVE=1 to run network tests")
	}
	if _, err := net.DefaultResolver.LookupHost(context.Background(), "t.me"); err != nil {
		t.Skipf("no network: %v", err)
	}
	ctx := context.Background()
	s, err := NewScraper(WithDelay(0))
	if err != nil {
		t.Fatal(err)
	}
	defer s.Close()

	info, err := s.ChannelInfo(ctx, "ilmsafi")
	if err != nil {
		t.Fatalf("ChannelInfo: %v", err)
	}
	if info.Title == nil || *info.Title == "" {
		t.Errorf("no channel title: %+v", info)
	}

	messages, err := s.Messages(ctx, "ilmsafi", MessageOptions{Limit: 20})
	if err != nil {
		t.Fatalf("Messages: %v", err)
	}
	if len(messages) != 20 {
		t.Errorf("messages = %d, want 20", len(messages))
	}
	for _, m := range messages {
		if m.ID == 0 || m.URL == "" || m.Date == nil {
			t.Errorf("incomplete message: %+v", m)
			break
		}
	}
	if len(messages[0].Media) == 0 {
		t.Errorf("expected media on the newest post of a book store channel")
	}

	single, err := s.GetMessage(ctx, "ilmsafi", messages[3].ID)
	if err != nil || single == nil || single.ID != messages[3].ID {
		t.Errorf("GetMessage: %+v, %v", single, err)
	}

	_, err = s.ChannelInfo(ctx, "thischanneldoesnotexistxyz123")
	var notFound *ChannelNotFound
	if err == nil {
		t.Errorf("expected an error for a missing channel")
	} else if !errors.As(err, &notFound) {
		t.Errorf("err = %v, want ChannelNotFound", err)
	}
}
