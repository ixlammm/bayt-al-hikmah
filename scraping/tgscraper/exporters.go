package tgscraper

import (
	"bufio"
	"encoding/csv"
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
	"strconv"
	"strings"
)

// Formats supported by Export. Excel and SQLite exports of the Python package
// are not ported.
var Formats = []string{"json", "jsonl", "csv", "md"}

// FlatColumns is the CSV column order.
var FlatColumns = []string{
	"channel", "id", "url", "date", "text", "views", "author", "edited", "forwarded_from", "reply_to",
	"media_types", "media_urls", "reactions", "reactions_total", "hashtags", "mentions", "links",
}

var extFormat = map[string]string{
	".json": "json", ".jsonl": "jsonl", ".ndjson": "jsonl", ".csv": "csv", ".md": "md",
}

// DetectFormat guesses the format from the file extension unless fmtOverride is set.
func DetectFormat(path, fmtOverride string) (string, error) {
	if fmtOverride != "" {
		f := strings.ToLower(fmtOverride)
		for _, known := range Formats {
			if f == known {
				return f, nil
			}
		}
		return "", fmt.Errorf("unknown format %q; choose one of: %s", fmtOverride, strings.Join(Formats, ", "))
	}
	ext := strings.ToLower(filepath.Ext(path))
	f, ok := extFormat[ext]
	if !ok {
		return "", fmt.Errorf("cannot guess format from %q; use .json .jsonl .csv .md or pass a format", path)
	}
	return f, nil
}

// ToJSON renders messages as a JSON array.
func ToJSON(messages []Message) ([]byte, error) {
	if messages == nil {
		messages = []Message{}
	}
	return json.MarshalIndent(messages, "", "  ")
}

// ToMarkdown renders messages as a Markdown document.
func ToMarkdown(messages []Message) string {
	parts := make([]string, 0, len(messages))
	for _, m := range messages {
		head := fmt.Sprintf("### [%s/%d](%s)", m.Channel, m.ID, m.URL)
		meta := []string{}
		if m.Date != nil {
			meta = append(meta, m.Date.Format("2006-01-02 15:04"))
		}
		if m.Views != nil {
			meta = append(meta, "👁 "+formatThousands(*m.Views))
		}
		if len(m.Media) > 0 {
			meta = append(meta, "📎 "+strings.Join(m.MediaTypes(), ", "))
		}
		text := m.Text
		if text == "" {
			text = "(no text)"
		}
		parts = append(parts, fmt.Sprintf("%s\n_%s_\n\n%s\n", head, strings.Join(meta, " · "), text))
	}
	return strings.Join(parts, "\n---\n\n")
}

// Flatten turns a message into the flat CSV row (column order = FlatColumns).
func Flatten(m Message) []string {
	mediaTypes := strings.Join(m.MediaTypes(), ",")
	mediaURLs := make([]string, 0, len(m.Media))
	for _, media := range m.Media {
		if media.URL != nil {
			mediaURLs = append(mediaURLs, *media.URL)
		}
	}
	reactions := ""
	total := 0
	if len(m.Reactions) > 0 {
		raw, _ := json.Marshal(m.Reactions)
		reactions = string(raw)
	}
	for _, count := range m.Reactions {
		total += count
	}
	hashtags := make([]string, 0, len(m.Hashtags))
	for _, h := range m.Hashtags {
		hashtags = append(hashtags, "#"+h)
	}
	mentions := make([]string, 0, len(m.Mentions))
	for _, mention := range m.Mentions {
		mentions = append(mentions, "@"+mention)
	}
	date := ""
	if m.Date != nil {
		date = m.Date.Format(DateLayout)
	}
	views, author, forwarded, replyTo := "", "", "", ""
	if m.Views != nil {
		views = strconv.Itoa(*m.Views)
	}
	if m.Author != nil {
		author = *m.Author
	}
	if m.ForwardedFrom != nil {
		forwarded = *m.ForwardedFrom
	}
	if m.ReplyTo != nil {
		replyTo = strconv.FormatInt(*m.ReplyTo, 10)
	}
	return []string{
		m.Channel,
		strconv.FormatInt(m.ID, 10),
		m.URL,
		date,
		m.Text,
		views,
		author,
		strconv.FormatBool(m.Edited),
		forwarded,
		replyTo,
		mediaTypes,
		strings.Join(mediaURLs, " "),
		reactions,
		strconv.Itoa(total),
		strings.Join(hashtags, " "),
		strings.Join(mentions, " "),
		strings.Join(m.Links, " "),
	}
}

// Export writes messages to path, guessing the format from the extension.
func Export(messages []Message, path, fmtOverride string) (string, error) {
	format, err := DetectFormat(path, fmtOverride)
	if err != nil {
		return "", err
	}
	if dir := filepath.Dir(path); dir != "" && dir != "." {
		if err := os.MkdirAll(dir, 0o755); err != nil {
			return "", err
		}
	}

	switch format {
	case "json":
		raw, err := ToJSON(messages)
		if err != nil {
			return "", err
		}
		return path, os.WriteFile(path, raw, 0o644)
	case "jsonl":
		f, err := os.Create(path)
		if err != nil {
			return "", err
		}
		defer f.Close()
		w := bufio.NewWriter(f)
		for _, m := range messages {
			raw, err := json.Marshal(m)
			if err != nil {
				return "", err
			}
			if _, err := w.Write(append(raw, '\n')); err != nil {
				return "", err
			}
		}
		return path, w.Flush()
	case "csv":
		f, err := os.Create(path)
		if err != nil {
			return "", err
		}
		defer f.Close()
		if _, err := f.WriteString("\ufeff"); err != nil { // utf-8-sig so Excel reads Persian/Arabic
			return "", err
		}
		w := csv.NewWriter(f)
		if err := w.Write(FlatColumns); err != nil {
			return "", err
		}
		for _, m := range messages {
			if err := w.Write(Flatten(m)); err != nil {
				return "", err
			}
		}
		w.Flush()
		return path, w.Error()
	case "md":
		return path, os.WriteFile(path, []byte(ToMarkdown(messages)), 0o644)
	}
	return "", fmt.Errorf("unsupported format %q", format)
}

// Load reads messages saved as .json or .jsonl.
func Load(path, fmtOverride string) ([]Message, error) {
	format, err := DetectFormat(path, fmtOverride)
	if err != nil {
		return nil, err
	}
	raw, err := os.ReadFile(path)
	if err != nil {
		return nil, err
	}
	switch format {
	case "json":
		var messages []Message
		if err := json.Unmarshal(raw, &messages); err != nil {
			return nil, err
		}
		return messages, nil
	case "jsonl":
		var messages []Message
		scanner := bufio.NewScanner(strings.NewReader(string(raw)))
		scanner.Buffer(make([]byte, 0, 64*1024), 16*1024*1024)
		for scanner.Scan() {
			line := strings.TrimSpace(scanner.Text())
			if line == "" {
				continue
			}
			var m Message
			if err := json.Unmarshal([]byte(line), &m); err != nil {
				return nil, err
			}
			messages = append(messages, m)
		}
		return messages, scanner.Err()
	}
	return nil, fmt.Errorf("loading %s is not supported; use json or jsonl", format)
}

func formatThousands(n int) string {
	sign := ""
	if n < 0 {
		sign, n = "-", -n
	}
	s := strconv.Itoa(n)
	var parts []string
	for len(s) > 3 {
		parts = append([]string{s[len(s)-3:]}, parts...)
		s = s[:len(s)-3]
	}
	parts = append([]string{s}, parts...)
	return sign + strings.Join(parts, ",")
}
