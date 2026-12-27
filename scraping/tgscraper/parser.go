package tgscraper

import (
	"encoding/hex"
	"fmt"
	"regexp"
	"strconv"
	"strings"
	"time"

	"golang.org/x/net/html"
)

var (
	channelRE  = regexp.MustCompile(`(?i)^(?:https?://)?(?:www\.)?(?:t\.me|telegram\.me)/(?:s/)?([A-Za-z0-9_]+)`)
	channelOK  = regexp.MustCompile(`^[A-Za-z0-9_]+$`)
	bgURLRE    = regexp.MustCompile(`url\(['"]?([^'")]+)['"]?\)`)
	hashtagRE  = regexp.MustCompile(`(?:^|[^\p{L}\p{N}_])#([\p{L}\p{N}_]+)`)
	mentionRE  = regexp.MustCompile(`(?:^|[^\p{L}\p{N}_@])@([A-Za-z0-9_]{4,32})`)
	emojiImgRE = regexp.MustCompile(`/emoji/\d+/([0-9A-Fa-f]+)\.png`)
	replyIDRE  = regexp.MustCompile(`/(\d+)(?:\?|$)`)
	beforeRE   = regexp.MustCompile(`before=(\d+)`)
)

// NormalizeChannel accepts "durov", "@durov", "t.me/durov" or
// "https://t.me/s/durov" and returns "durov".
func NormalizeChannel(channel string) (string, error) {
	channel = strings.TrimSpace(channel)
	if m := channelRE.FindStringSubmatch(channel); m != nil {
		return m[1], nil
	}
	channel = strings.Trim(strings.TrimLeft(channel, "@"), "/")
	if !channelOK.MatchString(channel) {
		return "", fmt.Errorf("invalid channel name or URL: %q", channel)
	}
	return channel, nil
}

// ParseCount converts Telegram counters like "1.2K", "3,4M" or "12 345" to ints.
func ParseCount(value string) *int {
	value = strings.TrimSpace(value)
	value = strings.Map(func(r rune) rune {
		if r == ' ' || r == '\u00a0' || r == '\u202f' {
			return -1
		}
		return r
	}, value)
	if value == "" {
		return nil
	}
	multiplier := 1.0
	last := strings.ToUpper(value[len(value)-1:])
	switch last {
	case "K":
		multiplier, value = 1e3, value[:len(value)-1]
	case "M":
		multiplier, value = 1e6, value[:len(value)-1]
	case "B":
		multiplier, value = 1e9, value[:len(value)-1]
	}
	if multiplier == 1 {
		value = strings.ReplaceAll(value, ",", "")
	} else {
		value = strings.ReplaceAll(value, ",", ".")
	}
	f, err := strconv.ParseFloat(value, 64)
	if err != nil {
		return nil
	}
	n := int(f*multiplier + 0.5)
	if f*multiplier < 0 {
		n = int(f*multiplier - 0.5)
	}
	return &n
}

// --- HTML helpers -----------------------------------------------------------

func attr(n *html.Node, key string) (string, bool) {
	for _, a := range n.Attr {
		if strings.EqualFold(a.Key, key) {
			return a.Val, true
		}
	}
	return "", false
}

func attrOr(n *html.Node, key string) string {
	v, _ := attr(n, key)
	return v
}

func classes(n *html.Node) []string {
	if n == nil || n.Type != html.ElementNode {
		return nil
	}
	return strings.Fields(attrOr(n, "class"))
}

func hasClass(n *html.Node, class string) bool {
	for _, c := range classes(n) {
		if c == class {
			return true
		}
	}
	return false
}

func isQuoted(el *html.Node) bool {
	for p := el.Parent; p != nil; p = p.Parent {
		if hasClass(p, "tgme_widget_message_reply") || hasClass(p, "link_preview_wrap") {
			return true
		}
	}
	return false
}

// findClass collects elements with the class, skipping quoted replies and link previews.
func findClass(root *html.Node, class string, skipQuoted bool) []*html.Node {
	var out []*html.Node
	forEachNode(root, func(n *html.Node) {
		if hasClass(n, class) && !(skipQuoted && isQuoted(n)) {
			out = append(out, n)
		}
	})
	return out
}

func firstClass(root *html.Node, class string) *html.Node {
	out := findClass(root, class, false)
	if len(out) == 0 {
		return nil
	}
	return out[0]
}

func forEachNode(root *html.Node, fn func(*html.Node)) {
	var walk func(*html.Node)
	walk = func(n *html.Node) {
		fn(n)
		for c := n.FirstChild; c != nil; c = c.NextSibling {
			walk(c)
		}
	}
	for c := root.FirstChild; c != nil; c = c.NextSibling {
		walk(c)
	}
}

func firstTag(root *html.Node, names ...string) *html.Node {
	var found *html.Node
	forEachNode(root, func(n *html.Node) {
		if found != nil || n.Type != html.ElementNode {
			return
		}
		for _, name := range names {
			if n.Data == name {
				found = n
				return
			}
		}
	})
	return found
}

func textContent(n *html.Node) string {
	if n == nil {
		return ""
	}
	var b strings.Builder
	var rec func(*html.Node)
	rec = func(node *html.Node) {
		switch node.Type {
		case html.TextNode:
			b.WriteString(node.Data)
		case html.ElementNode:
			if node.Data == "br" {
				b.WriteString("\n")
				return
			}
			for c := node.FirstChild; c != nil; c = c.NextSibling {
				rec(c)
			}
		}
	}
	if n.Type == html.ElementNode && n.Data == "br" {
		return "\n"
	}
	for c := n.FirstChild; c != nil; c = c.NextSibling {
		rec(c)
	}
	return strings.TrimSpace(b.String())
}

// textStrip mirrors BeautifulSoup's get_text(strip=True): every text node is
// trimmed and then concatenated, so whitespace at node boundaries disappears.
func textStrip(n *html.Node) string {
	if n == nil {
		return ""
	}
	var parts []string
	var rec func(*html.Node)
	rec = func(node *html.Node) {
		switch node.Type {
		case html.TextNode:
			if t := strings.TrimSpace(node.Data); t != "" {
				parts = append(parts, t)
			}
		case html.ElementNode:
			if node.Data == "br" {
				return
			}
			for c := node.FirstChild; c != nil; c = c.NextSibling {
				rec(c)
			}
		}
	}
	rec(n)
	return strings.Join(parts, "")
}

func innerHTML(n *html.Node) string {
	var b strings.Builder
	for c := n.FirstChild; c != nil; c = c.NextSibling {
		_ = html.Render(&b, c)
	}
	// The Python package returns the markup verbatim; html.Render escapes quotes
	// inside attributes. Undo that one difference.
	out := strings.ReplaceAll(b.String(), "&#39;", "'")
	return strings.ReplaceAll(out, "&#34;", `"`)
}

func bgURL(n *html.Node) *string {
	if n == nil {
		return nil
	}
	m := bgURLRE.FindStringSubmatch(attrOr(n, "style"))
	if m == nil {
		return nil
	}
	return &m[1]
}

func strPtr(s string) *string { return &s }

func dedupe(in []string) []string {
	seen := make(map[string]struct{}, len(in))
	out := make([]string, 0, len(in))
	for _, s := range in {
		if _, ok := seen[s]; ok {
			continue
		}
		seen[s] = struct{}{}
		out = append(out, s)
	}
	return out
}

// --- message parsing --------------------------------------------------------

func parseMedia(node *html.Node) []Media {
	media := []Media{}

	for _, el := range findClass(node, "tgme_widget_message_photo_wrap", true) {
		media = append(media, Media{Type: "photo", URL: bgURL(el), Thumbnail: bgURL(el)})
	}

	for _, el := range findClass(node, "tgme_widget_message_video_player", true) {
		var video, thumb, duration *html.Node
		if v := firstTag(el, "video"); v != nil {
			video = v
		}
		if t := firstClass(el, "tgme_widget_message_video_thumb"); t != nil {
			thumb = t
		}
		if d := firstClass(el, "message_video_duration"); d != nil {
			duration = d
		}
		kind := "video"
		for _, c := range classes(el) {
			if c == "tgme_widget_message_roundvideo_player" {
				kind = "round_video"
			}
		}
		m := Media{Type: kind}
		if video != nil {
			if src, ok := attr(video, "src"); ok {
				m.URL = &src
			}
		}
		if thumb != nil {
			m.Thumbnail = bgURL(thumb)
		}
		if duration != nil {
			m.Duration = strPtr(textStrip(duration))
		}
		media = append(media, m)
	}

	for _, el := range findClass(node, "tgme_widget_message_voice", true) {
		if el.Data != "audio" {
			continue
		}
		m := Media{Type: "voice"}
		if src, ok := attr(el, "src"); ok {
			m.URL = &src
		}
		if d := firstClass(node, "tgme_widget_message_voice_duration"); d != nil {
			m.Duration = strPtr(textStrip(d))
		}
		media = append(media, m)
	}

	for _, el := range findClass(node, "tgme_widget_message_document_wrap", true) {
		kind := "document"
		if len(findClass(el, "audio", false)) > 0 {
			kind = "audio"
		}
		m := Media{Type: kind}
		if href, ok := attr(el, "href"); ok {
			m.URL = &href
		} else if link := firstTag(el, "a"); link != nil {
			if href, ok := attr(link, "href"); ok {
				m.URL = &href
			}
		}
		if title := firstClass(el, "tgme_widget_message_document_title"); title != nil {
			m.Title = strPtr(textStrip(title))
		}
		media = append(media, m)
	}

	for _, el := range findClass(node, "tgme_widget_message_sticker_wrap", true) {
		m := Media{Type: "sticker"}
		if img := firstTag(el, "img", "video"); img != nil {
			if src, ok := attr(img, "src"); ok {
				m.URL = &src
			}
		}
		if m.URL == nil {
			m.URL = bgURL(el)
		}
		media = append(media, m)
	}

	for _, el := range findClass(node, "tgme_widget_message_link_preview", false) {
		if el.Data != "a" {
			continue
		}
		m := Media{Type: "link_preview"}
		if href, ok := attr(el, "href"); ok {
			m.URL = &href
		}
		title := firstClass(el, "link_preview_title")
		if title == nil {
			title = firstClass(el, "link_preview_site_name")
		}
		if title != nil {
			m.Title = strPtr(textStrip(title))
		}
		image := firstClass(el, "link_preview_image")
		if image == nil {
			image = firstClass(el, "link_preview_right_image")
		}
		if image != nil {
			m.Thumbnail = bgURL(image)
		}
		media = append(media, m)
	}

	return media
}

func reactionKey(el *html.Node) string {
	if bold := firstTag(el, "b"); bold != nil {
		if text := textStrip(bold); text != "" {
			return text
		}
	}
	styled := []*html.Node{el}
	forEachNode(el, func(n *html.Node) {
		if _, ok := attr(n, "style"); ok {
			styled = append(styled, n)
		}
	})
	for _, n := range styled {
		style, ok := attr(n, "style")
		if !ok {
			continue
		}
		if m := emojiImgRE.FindStringSubmatch(style); m != nil {
			if decoded, err := hex.DecodeString(m[1]); err == nil {
				return string(decoded)
			}
		}
	}
	if hasClass(el, "tgme_reaction_paid") {
		return "⭐"
	}
	if custom := firstTagWithAttr(el, "emoji-id"); custom != nil {
		return "custom:" + attrOr(custom, "emoji-id")
	}
	if emoji, ok := attr(el, "data-emoji"); ok && emoji != "" {
		return emoji
	}
	return "custom"
}

func firstTagWithAttr(root *html.Node, key string) *html.Node {
	var found *html.Node
	forEachNode(root, func(n *html.Node) {
		if found != nil || n.Type != html.ElementNode {
			return
		}
		if _, ok := attr(n, key); ok {
			found = n
		}
	})
	return found
}

func removeChildren(el *html.Node, names map[string]bool) {
	child := el.FirstChild
	for child != nil {
		next := child.NextSibling
		if child.Type == html.ElementNode && names[child.Data] {
			el.RemoveChild(child)
		}
		child = next
	}
}

func parseReactions(node *html.Node) map[string]int {
	reactions := map[string]int{}
	for _, el := range findClass(node, "tgme_reaction", false) {
		emoji := reactionKey(el)
		removeChildren(el, map[string]bool{"i": true, "tg-emoji": true, "b": true})
		count := ParseCount(textStrip(el))
		if count != nil {
			reactions[emoji] += *count
		} else {
			reactions[emoji] += 0
		}
	}
	return reactions
}

func parseMessage(node *html.Node, channel string) (*Message, bool) {
	post := attrOr(node, "data-post")
	idx := strings.LastIndex(post, "/")
	if idx < 0 {
		return nil, false
	}
	postChannel, postID := post[:idx], post[idx+1:]
	id, err := strconv.ParseInt(postID, 10, 64)
	if err != nil {
		return nil, false
	}
	if postChannel == "" {
		postChannel = channel
	}

	var textEl *html.Node
	if els := findClass(node, "tgme_widget_message_text", true); len(els) > 0 {
		textEl = els[0]
	}
	msg := &Message{
		ID:        id,
		Channel:   postChannel,
		URL:       fmt.Sprintf("https://t.me/%s/%d", postChannel, id),
		Media:     []Media{},
		Reactions: map[string]int{},
		Hashtags:  []string{},
		Mentions:  []string{},
		Links:     []string{},
	}
	if textEl != nil {
		msg.HTML = innerHTML(textEl)
		msg.Text = textContent(textEl)
		forEachNode(textEl, func(n *html.Node) {
			if n.Type != html.ElementNode || n.Data != "a" {
				return
			}
			href, ok := attr(n, "href")
			if !ok || strings.HasPrefix(href, "?q=") {
				return
			}
			msg.Links = append(msg.Links, href)
		})
		msg.Links = dedupe(msg.Links)
	} else {
		msg.HTML = ""
	}

	var timeEl *html.Node
	if dateEl := firstClass(node, "tgme_widget_message_date"); dateEl != nil {
		timeEl = firstTagWithAttr(dateEl, "datetime")
		if timeEl != nil && timeEl.Data != "time" {
			timeEl = nil
		}
	}
	if timeEl == nil {
		forEachNode(node, func(n *html.Node) {
			if timeEl != nil || n.Type != html.ElementNode || n.Data != "time" {
				return
			}
			if _, ok := attr(n, "datetime"); ok {
				timeEl = n
			}
		})
	}
	if timeEl != nil {
		if parsed, err := time.Parse(time.RFC3339, attrOr(timeEl, "datetime")); err == nil {
			msg.Date = &parsed
		}
	}

	if viewsEl := firstClass(node, "tgme_widget_message_views"); viewsEl != nil {
		msg.Views = ParseCount(textContent(viewsEl))
	}
	if authorEl := firstClass(node, "tgme_widget_message_from_author"); authorEl != nil {
		msg.Author = strPtr(textStrip(authorEl))
	}
	if metaEl := firstClass(node, "tgme_widget_message_meta"); metaEl != nil {
		msg.Edited = strings.Contains(strings.ToLower(textContent(metaEl)), "edited")
	}
	if fwdEl := firstClass(node, "tgme_widget_message_forwarded_from_name"); fwdEl != nil {
		msg.ForwardedFrom = strPtr(textStrip(fwdEl))
	}
	forEachNode(node, func(n *html.Node) {
		if msg.ReplyTo != nil || n.Type != html.ElementNode || n.Data != "a" || !hasClass(n, "tgme_widget_message_reply") {
			return
		}
		href, ok := attr(n, "href")
		if !ok {
			return
		}
		if m := replyIDRE.FindStringSubmatch(href); m != nil {
			if v, err := strconv.ParseInt(m[1], 10, 64); err == nil {
				msg.ReplyTo = &v
			}
		}
	})

	msg.Media = parseMedia(node)
	msg.Reactions = parseReactions(node)
	for _, m := range hashtagRE.FindAllStringSubmatch(msg.Text, -1) {
		msg.Hashtags = append(msg.Hashtags, m[1])
	}
	for _, m := range mentionRE.FindAllStringSubmatch(msg.Text, -1) {
		msg.Mentions = append(msg.Mentions, m[1])
	}
	msg.Hashtags = dedupe(msg.Hashtags)
	msg.Mentions = dedupe(msg.Mentions)
	return msg, true
}

// --- channel + page ---------------------------------------------------------

func parseChannelInfo(doc *html.Node, channel string) Channel {
	info := Channel{
		Username: channel,
		URL:      fmt.Sprintf("https://t.me/%s", channel),
		Counters: map[string]int{},
	}
	if title := firstClass(doc, "tgme_channel_info_header_title"); title != nil {
		info.Title = strPtr(textStrip(title))
		info.Verified = firstClass(title, "verified-icon") != nil
	}
	if desc := firstClass(doc, "tgme_channel_info_description"); desc != nil {
		info.Description = strPtr(textContent(desc))
	}
	if header := firstClass(doc, "tgme_channel_info_header"); header != nil {
		if photoWrap := firstClass(header, "tgme_page_photo_image"); photoWrap != nil {
			if img := firstTag(photoWrap, "img"); img != nil {
				if src, ok := attr(img, "src"); ok {
					info.Photo = &src
				}
			}
		}
	}
	for _, counter := range findClass(doc, "tgme_channel_info_counter", false) {
		value := firstClass(counter, "counter_value")
		kind := firstClass(counter, "counter_type")
		if value == nil || kind == nil {
			continue
		}
		n := ParseCount(textContent(value))
		if n == nil {
			info.Counters[strings.ToLower(textStrip(kind))] = 0
			continue
		}
		info.Counters[strings.ToLower(textStrip(kind))] = *n
	}
	for _, key := range []string{"subscribers", "subscriber", "members", "member"} {
		if v, ok := info.Counters[key]; ok {
			info.Subscribers = &v
			break
		}
	}
	return info
}

// Page is the result of parsing one t.me/s/<channel> page.
type Page struct {
	Messages []Message // oldest -> newest
	Channel  Channel
	Before   int64 // id to request the next older page, 0 when there is none
}

// normalizeWhitespace mirrors BeautifulSoup's endData(): text nodes that
// consist only of ASCII spaces become a single space (or a single newline if
// they contained one). <pre> and <textarea> contents are left untouched.
func normalizeWhitespace(root *html.Node) {
	var walk func(n *html.Node, preserve bool)
	walk = func(n *html.Node, preserve bool) {
		if n.Type == html.ElementNode && (n.Data == "pre" || n.Data == "textarea") {
			preserve = true
		}
		if n.Type == html.TextNode && !preserve && isASCIISpaces(n.Data) {
			if strings.ContainsRune(n.Data, '\n') {
				n.Data = "\n"
			} else {
				n.Data = " "
			}
		}
		for c := n.FirstChild; c != nil; c = c.NextSibling {
			walk(c, preserve)
		}
	}
	walk(root, false)
}

func isASCIISpaces(s string) bool {
	if s == "" {
		return false
	}
	for i := 0; i < len(s); i++ {
		switch s[i] {
		case ' ', '\n', '\t', '\f', '\r':
		default:
			return false
		}
	}
	return true
}

// ParsePage parses one t.me/s/<channel> page.
func ParsePage(document, channel string) (*Page, error) {
	doc, err := html.Parse(strings.NewReader(document))
	if err != nil {
		return nil, err
	}
	normalizeWhitespace(doc)
	page := &Page{Channel: parseChannelInfo(doc, channel)}
	forEachNode(doc, func(n *html.Node) {
		if n.Type != html.ElementNode || !hasClass(n, "tgme_widget_message") {
			return
		}
		if _, ok := attr(n, "data-post"); !ok {
			return
		}
		if msg, ok := parseMessage(n, channel); ok {
			page.Messages = append(page.Messages, *msg)
		}
	})

	var more *html.Node
	forEachNode(doc, func(n *html.Node) {
		if more != nil || n.Type != html.ElementNode || n.Data != "a" {
			return
		}
		if !hasClass(n, "tme_messages_more") {
			return
		}
		if _, ok := attr(n, "data-before"); ok {
			more = n
		}
	})
	if more != nil {
		if v, err := strconv.ParseInt(attrOr(more, "data-before"), 10, 64); err == nil {
			page.Before = v
		}
	}
	if page.Before == 0 {
		if more == nil {
			// Fall back to any "more" link carrying ?before=N.
			forEachNode(doc, func(n *html.Node) {
				if more != nil || n.Type != html.ElementNode || n.Data != "a" {
					return
				}
				if !hasClass(n, "tme_messages_more") {
					return
				}
				more = n
			})
		}
		if more != nil {
			if m := beforeRE.FindStringSubmatch(attrOr(more, "href")); m != nil {
				if v, err := strconv.ParseInt(m[1], 10, 64); err == nil {
					page.Before = v
				}
			}
		}
	}
	return page, nil
}
