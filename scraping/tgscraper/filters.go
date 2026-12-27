package tgscraper

import (
	"fmt"
	"regexp"
	"strings"
	"time"
)

// Filter narrows the messages of a scrape. All set conditions must match.
type Filter struct {
	Since      *time.Time
	Until      *time.Time
	Keywords   []string // any of them, case-insensitive
	Regex      *regexp.Regexp
	MediaOnly  bool
	MediaTypes []string // photo, video, document, voice, ...
	MinViews   *int
	Hashtag    string
}

// NewFilter normalises a filter: keywords lowercase, hashtag without "#".
func NewFilter(f Filter) (*Filter, error) {
	out := f
	out.Keywords = make([]string, 0, len(f.Keywords))
	for _, k := range f.Keywords {
		if k = strings.ToLower(strings.TrimSpace(k)); k != "" {
			out.Keywords = append(out.Keywords, k)
		}
	}
	out.Hashtag = strings.ToLower(strings.TrimPrefix(strings.TrimSpace(f.Hashtag), "#"))
	if f.Regex != nil {
		out.Regex = f.Regex
	}
	return &out, nil
}

// CompileRegex builds an anchored-less, case-insensitive regexp like the Python package.
func CompileRegex(expr string) (*regexp.Regexp, error) {
	if expr == "" {
		return nil, nil
	}
	re, err := regexp.Compile("(?i)" + expr)
	if err != nil {
		return nil, fmt.Errorf("invalid regex %q: %w", expr, err)
	}
	return re, nil
}

// Empty reports whether no condition is set.
func (f *Filter) Empty() bool {
	return f == nil || (f.Since == nil && f.Until == nil && len(f.Keywords) == 0 &&
		f.Regex == nil && !f.MediaOnly && len(f.MediaTypes) == 0 && f.MinViews == nil && f.Hashtag == "")
}

// Matches reports whether a message satisfies every condition.
func (f *Filter) Matches(m Message) bool {
	if f == nil {
		return true
	}
	if m.Date != nil {
		if f.Since != nil && m.Date.Before(*f.Since) {
			return false
		}
		if f.Until != nil && m.Date.After(*f.Until) {
			return false
		}
	}
	if len(f.Keywords) > 0 {
		text := strings.ToLower(m.Text)
		found := false
		for _, k := range f.Keywords {
			if strings.Contains(text, k) {
				found = true
				break
			}
		}
		if !found {
			return false
		}
	}
	if f.Regex != nil && !f.Regex.MatchString(m.Text) {
		return false
	}
	if f.MediaOnly && len(m.Media) == 0 {
		return false
	}
	if len(f.MediaTypes) > 0 {
		want := make(map[string]struct{}, len(f.MediaTypes))
		for _, t := range f.MediaTypes {
			want[t] = struct{}{}
		}
		found := false
		for _, t := range m.MediaTypes() {
			if _, ok := want[t]; ok {
				found = true
				break
			}
		}
		if !found {
			return false
		}
	}
	if f.MinViews != nil && (m.Views == nil || *m.Views < *f.MinViews) {
		return false
	}
	if f.Hashtag != "" {
		found := false
		for _, h := range m.Hashtags {
			if strings.ToLower(h) == f.Hashtag {
				found = true
				break
			}
		}
		if !found {
			return false
		}
	}
	return true
}

// ParseDateArg parses "2026-01-31" or "2026-01-31T10:00" (UTC assumed).
func ParseDateArg(value string, endOfDay bool) (*time.Time, error) {
	value = strings.TrimSpace(value)
	if value == "" {
		return nil, nil
	}
	layouts := []string{"2006-01-02", "2006-01-02T15:04", "2006-01-02T15:04:05", time.RFC3339}
	for _, layout := range layouts {
		t, err := time.Parse(layout, value)
		if err != nil {
			continue
		}
		if len(value) == 10 && endOfDay {
			t = t.Add(24*time.Hour - time.Nanosecond)
		}
		return &t, nil
	}
	return nil, fmt.Errorf("invalid date %q (use YYYY-MM-DD or RFC 3339)", value)
}
