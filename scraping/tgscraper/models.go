// Package tgscraper reads public Telegram channels from their web preview
// (https://t.me/s/<channel>) without an API key, login or phone number.
//
// It is a Go port of the Python package telegram-channel-scraper
// (https://github.com/specialteam/TelegramScraper).
package tgscraper

import (
	"encoding/json"
	"time"
)

// DateLayout is the ISO-8601 layout the Python package emits for message dates.
const DateLayout = "2006-01-02T15:04:05-07:00"

// Media is a photo, video, document, voice note, etc. attached to a message.
type Media struct {
	Type      string  `json:"type"` // photo | video | round_video | document | voice | sticker | link_preview
	URL       *string `json:"url"`
	Thumbnail *string `json:"thumbnail"`
	Duration  *string `json:"duration"`
	Title     *string `json:"title"`
}

// Message is one post of a public Telegram channel.
type Message struct {
	ID            int64          `json:"id"`
	Channel       string         `json:"channel"`
	URL           string         `json:"url"`
	Date          *time.Time     `json:"-"`
	Text          string         `json:"text"`
	HTML          string         `json:"html"`
	Views         *int           `json:"views"`
	Author        *string        `json:"author"`
	Edited        bool           `json:"edited"`
	ForwardedFrom *string        `json:"forwarded_from"`
	ReplyTo       *int64         `json:"reply_to"`
	Media         []Media        `json:"media"`
	Reactions     map[string]int `json:"reactions"`
	Hashtags      []string       `json:"hashtags"`
	Mentions      []string       `json:"mentions"`
	Links         []string       `json:"links"`
}

// HasMedia reports whether the post carries at least one attachment.
func (m Message) HasMedia() bool { return len(m.Media) > 0 }

// MediaTypes lists the attachment types in order of appearance.
func (m Message) MediaTypes() []string {
	out := make([]string, 0, len(m.Media))
	for _, media := range m.Media {
		out = append(out, media.Type)
	}
	return out
}

type messageJSON struct {
	ID            int64          `json:"id"`
	Channel       string         `json:"channel"`
	URL           string         `json:"url"`
	Date          *string        `json:"date"`
	Text          string         `json:"text"`
	HTML          string         `json:"html"`
	Views         *int           `json:"views"`
	Author        *string        `json:"author"`
	Edited        bool           `json:"edited"`
	ForwardedFrom *string        `json:"forwarded_from"`
	ReplyTo       *int64         `json:"reply_to"`
	Media         []Media        `json:"media"`
	Reactions     map[string]int `json:"reactions"`
	Hashtags      []string       `json:"hashtags"`
	Mentions      []string       `json:"mentions"`
	Links         []string       `json:"links"`
}

func (m Message) toJSON() messageJSON {
	return messageJSON{
		ID:            m.ID,
		Channel:       m.Channel,
		URL:           m.URL,
		Date:          FormatDate(m.Date),
		Text:          m.Text,
		HTML:          m.HTML,
		Views:         m.Views,
		Author:        m.Author,
		Edited:        m.Edited,
		ForwardedFrom: m.ForwardedFrom,
		ReplyTo:       m.ReplyTo,
		Media:         nonNilMedia(m.Media),
		Reactions:     nonNilReactions(m.Reactions),
		Hashtags:      nonNilStrings(m.Hashtags),
		Mentions:      nonNilStrings(m.Mentions),
		Links:         nonNilStrings(m.Links),
	}
}

// MarshalJSON writes the message the same shape as the Python package.
func (m Message) MarshalJSON() ([]byte, error) { return json.Marshal(m.toJSON()) }

// UnmarshalJSON reads both this package's JSON and the Python package's.
func (m *Message) UnmarshalJSON(data []byte) error {
	var raw struct {
		messageJSON
		Date *string `json:"date"`
	}
	if err := json.Unmarshal(data, &raw); err != nil {
		return err
	}
	date, err := ParseDate(raw.Date)
	if err != nil {
		return err
	}
	*m = Message{
		ID:            raw.ID,
		Channel:       raw.Channel,
		URL:           raw.URL,
		Date:          date,
		Text:          raw.Text,
		HTML:          raw.HTML,
		Views:         raw.Views,
		Author:        raw.Author,
		Edited:        raw.Edited,
		ForwardedFrom: raw.ForwardedFrom,
		ReplyTo:       raw.ReplyTo,
		Media:         nonNilMedia(raw.Media),
		Reactions:     nonNilReactions(raw.Reactions),
		Hashtags:      nonNilStrings(raw.Hashtags),
		Mentions:      nonNilStrings(raw.Mentions),
		Links:         nonNilStrings(raw.Links),
	}
	return nil
}

// Channel is the public information block of a channel.
type Channel struct {
	Username    string         `json:"username"`
	URL         string         `json:"url"`
	Title       *string        `json:"title"`
	Description *string        `json:"description"`
	Photo       *string        `json:"photo"`
	Subscribers *int           `json:"subscribers"`
	Counters    map[string]int `json:"counters"` // subscribers, photos, videos, links, files...
	Verified    bool           `json:"verified"`
}

// FormatDate renders a date the way the Python package does ("" for nil).
func FormatDate(t *time.Time) *string {
	if t == nil {
		return nil
	}
	s := t.Format(DateLayout)
	return &s
}

// ParseDate accepts "2026-01-31", "2026-11-24T13:11:09+00:00" or RFC 3339.
func ParseDate(s *string) (*time.Time, error) {
	if s == nil || *s == "" {
		return nil, nil
	}
	value := *s
	if t, err := time.Parse(DateLayout, value); err == nil {
		return &t, nil
	}
	if t, err := time.Parse(time.RFC3339, value); err == nil {
		return &t, nil
	}
	if t, err := time.Parse("2006-01-02", value); err == nil {
		return &t, nil
	}
	t, err := time.Parse(time.RFC3339Nano, value)
	if err != nil {
		return nil, err
	}
	return &t, nil
}

func nonNilStrings(in []string) []string {
	if in == nil {
		return []string{}
	}
	return in
}

func nonNilMedia(in []Media) []Media {
	if in == nil {
		return []Media{}
	}
	return in
}

func nonNilReactions(in map[string]int) map[string]int {
	if in == nil {
		return map[string]int{}
	}
	return in
}
