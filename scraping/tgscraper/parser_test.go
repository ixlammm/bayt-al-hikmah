package tgscraper

import (
	"encoding/json"
	"os"
	"strings"
	"testing"
	"time"

	"golang.org/x/net/html"
)

func loadFixture(t *testing.T) string {
	t.Helper()
	raw, err := os.ReadFile("testdata/ilmsafi.html")
	if err != nil {
		t.Fatalf("reading fixture: %v", err)
	}
	return string(raw)
}

func TestParsePage(t *testing.T) {
	page, err := ParsePage(loadFixture(t), "ilmsafi")
	if err != nil {
		t.Fatalf("ParsePage: %v", err)
	}
	if len(page.Messages) != 7 {
		t.Fatalf("messages = %d, want 7", len(page.Messages))
	}
	oldest, newest := page.Messages[0], page.Messages[len(page.Messages)-1]
	if oldest.ID != 48013 {
		t.Errorf("oldest id = %d, want 48013", oldest.ID)
	}
	if newest.ID != 48033 {
		t.Errorf("newest id = %d, want 48033", newest.ID)
	}
	if newest.Channel != "ilmsafi" {
		t.Errorf("channel = %q", newest.Channel)
	}
	if newest.URL != "https://t.me/ilmsafi/48033" {
		t.Errorf("url = %q", newest.URL)
	}
	if newest.Views == nil || *newest.Views != 393 {
		t.Errorf("views = %v, want 393", newest.Views)
	}
	if !strings.Contains(newest.Text, "الرحيق المختوم") {
		t.Errorf("text missing book title: %q", newest.Text)
	}
	if len(newest.Text) > 0 && !strings.Contains(newest.Text, "\n") {
		t.Errorf("paragraph breaks were not preserved")
	}
	if got := len(newest.Media); got != 4 {
		t.Errorf("media = %d, want 4", got)
	}
	for _, media := range newest.Media {
		if media.Type != "photo" || media.URL == nil || !strings.HasPrefix(*media.URL, "https://cdn") {
			t.Errorf("unexpected media: %+v", media)
		}
	}
	if newest.Date == nil || newest.Date.Format("2006-01-02") != "2026-11-24" {
		t.Errorf("date = %v", newest.Date)
	}
	if page.Before == 0 {
		t.Errorf("Before = 0, want the next page cursor")
	}
	if page.Channel.Title == nil || *page.Channel.Title != "مكتبة العلم الصافي" {
		t.Errorf("title = %v", page.Channel.Title)
	}
}

func TestParsePageCounters(t *testing.T) {
	page, err := ParsePage(loadFixture(t), "ilmsafi")
	if err != nil {
		t.Fatal(err)
	}
	if page.Channel.Subscribers == nil {
		t.Fatalf("no subscriber count parsed: %+v", page.Channel.Counters)
	}
	if got := len(page.Channel.Counters); got == 0 {
		t.Errorf("no counters parsed")
	}
}

func TestMessageJSONRoundTrip(t *testing.T) {
	page, err := ParsePage(loadFixture(t), "ilmsafi")
	if err != nil {
		t.Fatal(err)
	}
	msg := page.Messages[len(page.Messages)-1]
	raw, err := json.Marshal(msg)
	if err != nil {
		t.Fatal(err)
	}
	var decoded Message
	if err := json.Unmarshal(raw, &decoded); err != nil {
		t.Fatal(err)
	}
	if decoded.ID != msg.ID || decoded.Text != msg.Text || len(decoded.Media) != len(msg.Media) {
		t.Errorf("round trip mismatch: %+v", decoded)
	}
	var fields map[string]json.RawMessage
	if err := json.Unmarshal(raw, &fields); err != nil {
		t.Fatal(err)
	}
	for _, key := range []string{"id", "channel", "url", "date", "text", "html", "views", "author", "edited",
		"forwarded_from", "reply_to", "media", "reactions", "hashtags", "mentions", "links"} {
		if _, ok := fields[key]; !ok {
			t.Errorf("missing JSON field %q", key)
		}
	}
	if string(fields["reactions"]) != "{}" {
		t.Errorf("reactions = %s, want {}", fields["reactions"])
	}
	if string(fields["hashtags"]) != "[]" {
		t.Errorf("hashtags = %s, want []", fields["hashtags"])
	}
}

func TestParseCount(t *testing.T) {
	cases := map[string]int{
		"393": 393, "1.2K": 1200, "3,4M": 3400000, "12 345": 12345, "1.95M": 1950000, "2B": 2000000000,
	}
	for input, want := range cases {
		got := ParseCount(input)
		if got == nil || *got != want {
			t.Errorf("ParseCount(%q) = %v, want %d", input, got, want)
		}
	}
	if ParseCount("") != nil {
		t.Error("ParseCount(\"\") should be nil")
	}
	if ParseCount("abc") != nil {
		t.Error("ParseCount(\"abc\") should be nil")
	}
}

func TestNormalizeChannel(t *testing.T) {
	cases := map[string]string{
		"durov":                 "durov",
		"@durov":                "durov",
		"t.me/durov":            "durov",
		"https://t.me/s/durov":  "durov",
		"telegram.me/durov":     "durov",
		"https://t.me/ilmsafi/": "ilmsafi",
	}
	for input, want := range cases {
		got, err := NormalizeChannel(input)
		if err != nil {
			t.Fatalf("NormalizeChannel(%q): %v", input, err)
		}
		if got != want {
			t.Errorf("NormalizeChannel(%q) = %q, want %q", input, got, want)
		}
	}
	if _, err := NormalizeChannel("not a channel"); err == nil {
		t.Error("expected an error for an invalid channel")
	}
}

func TestFilterMatches(t *testing.T) {
	views := 500
	date := time.Date(2026, 11, 24, 13, 0, 0, 0, time.UTC)
	msg := Message{
		ID: 1, Channel: "ilmsafi", URL: "https://t.me/ilmsafi/1", Date: &date,
		Text: "كتاب تفسير ابن كثير 1300دج", Views: &views,
		Media:    []Media{{Type: "photo", URL: strPtr("https://cdn4.telesco.pe/x.jpg")}},
		Hashtags: []string{"books"},
	}
	since := date.Add(-time.Hour)
	until := date.Add(time.Hour)
	cases := []struct {
		name   string
		filter Filter
		want   bool
	}{
		{"empty", Filter{}, true},
		{"since before", Filter{Since: &since}, true},
		{"until after", Filter{Until: &until}, true},
		{"keyword hit", Filter{Keywords: []string{"تفسير"}}, true},
		{"keyword miss", Filter{Keywords: []string{"nothing"}}, false},
		{"media only", Filter{MediaOnly: true}, true},
		{"media type hit", Filter{MediaTypes: []string{"photo"}}, true},
		{"media type miss", Filter{MediaTypes: []string{"video"}}, false},
		{"views ok", Filter{MinViews: &views}, true},
		{"views too high", Filter{MinViews: intPtr(501)}, false},
		{"hashtag", Filter{Hashtag: "books"}, true},
		{"hashtag miss", Filter{Hashtag: "cats"}, false},
	}
	for _, tc := range cases {
		f, err := NewFilter(tc.filter)
		if err != nil {
			t.Fatalf("%s: %v", tc.name, err)
		}
		if got := f.Matches(msg); got != tc.want {
			t.Errorf("%s: Matches = %v, want %v", tc.name, got, tc.want)
		}
	}
}

func TestExportFormats(t *testing.T) {
	page, err := ParsePage(loadFixture(t), "ilmsafi")
	if err != nil {
		t.Fatal(err)
	}
	dir := t.TempDir()
	for _, name := range []string{"out.json", "out.jsonl", "out.csv", "out.md"} {
		path, err := Export(page.Messages, dir+"/"+name, "")
		if err != nil {
			t.Fatalf("%s: %v", name, err)
		}
		info, err := os.Stat(path)
		if err != nil || info.Size() == 0 {
			t.Fatalf("%s: empty or missing file (%v)", name, err)
		}
	}
	loaded, err := Load(dir+"/out.json", "")
	if err != nil {
		t.Fatal(err)
	}
	if len(loaded) != len(page.Messages) {
		t.Errorf("loaded %d messages, want %d", len(loaded), len(page.Messages))
	}
}

func intPtr(v int) *int { return &v }

func TestWhitespaceNormalization(t *testing.T) {
	cases := []struct {
		fragment string
		text     string
		html     string
	}{
		{"<div><b>x</b>  <i>y</i></div>", "x y", "<b>x</b> <i>y</i>"},
		{"<div><b>x</b>\n\t  <i>y</i></div>", "x\ny", "<b>x</b>\n<i>y</i>"},
		{"<div>a  b</div>", "a  b", "a  b"},
		{"<div>  <b>x</b>   </div>", "x", " <b>x</b> "},
		{"<div><b>x</b>&nbsp;<i>y</i></div>", "x\u00a0y", "<b>x</b>\u00a0<i>y</i>"},
		{"<pre>  <b>x</b>  <i>y</i></pre>", "x  y", "  <b>x</b>  <i>y</i>"},
		{"<div><b>x</b>  <i>y</i>  z</div>", "x y  z", "<b>x</b> <i>y</i>  z"},
	}
	for _, tc := range cases {
		doc, err := html.Parse(strings.NewReader(tc.fragment))
		if err != nil {
			t.Fatal(err)
		}
		normalizeWhitespace(doc)
		root := firstTag(doc, "div", "pre")
		if root == nil {
			t.Fatalf("no root element in %q", tc.fragment)
		}
		if got := textContent(root); got != tc.text {
			t.Errorf("%q text = %q, want %q", tc.fragment, got, tc.text)
		}
		if got := innerHTML(root); got != tc.html {
			t.Errorf("%q html = %q, want %q", tc.fragment, got, tc.html)
		}
	}
}
