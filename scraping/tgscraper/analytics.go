package tgscraper

import (
	"encoding/json"
	"fmt"
	"regexp"
	"sort"
	"strings"
	"time"
)

var wordRE = regexp.MustCompile(`[\p{L}\p{M}]{3,}`)
var urlRE = regexp.MustCompile(`https?://\S+`)

var stopwords = wordSet(`
the and for that this with you your are was were have has had not but from they their them will would there what
when which who how can all any out our about into more some just than then also its it's been being over only other
https http www com org net telegram channel join like very much here now one two new get got via amp
از به با که این را در برای تا آن یک هم و یا اما اگر هر می را ها های بر شد شده است هست بود کرد کند کنید
خواهد باید نیز چه چرا کرده روی بین پس دیگر همه ما شما آنها او من تو ای بعد قبل خود داریم دارد
`)

var positiveWords = wordSet(`
good great excellent amazing awesome love best win winning profit gain gains bullish pump moon up rise rising
growth success successful happy strong buy launch launched new record breakout surge rally positive nice congrats
خوب عالی عالیه بهترین سود صعود صعودی رشد موفق موفقیت خوشحال قوی خرید پامپ رکورد افزایش مثبت تبریک فوق‌العاده
`)

var negativeWords = wordSet(`
bad worst terrible awful loss losses lose losing bearish dump crash down fall falling drop scam hack hacked risk
fear sell weak fail failed failure problem warning danger negative sad liquidated rekt fraud
بد بدترین ضرر نزول نزولی ریزش سقوط کلاهبرداری هک ریسک ترس فروش ضعیف شکست مشکل هشدار خطر منفی ناراحت دامپ
`)

func wordSet(s string) map[string]bool {
	out := map[string]bool{}
	for _, w := range strings.Fields(s) {
		out[strings.ToLower(w)] = true
	}
	return out
}

// Sentiment scores text in [-1, 1] with a small English/Persian word list.
func Sentiment(text string) float64 {
	pos, neg := 0, 0
	for _, w := range wordRE.FindAllString(text, -1) {
		w = strings.ToLower(w)
		if positiveWords[w] {
			pos++
		}
		if negativeWords[w] {
			neg++
		}
	}
	if pos+neg == 0 {
		return 0
	}
	return round3(float64(pos-neg) / float64(pos+neg))
}

// WordCount is one entry of top_words.
type WordCount struct {
	Word  string `json:"word"`
	Count int    `json:"count"`
}

// MarshalJSON writes [word, count] like the Python package's Counter output.
func (w WordCount) MarshalJSON() ([]byte, error) {
	return json.Marshal([2]any{w.Word, w.Count})
}

type briefPost struct {
	ID    int64   `json:"id"`
	URL   string  `json:"url"`
	Views *int    `json:"views"`
	Date  *string `json:"date"`
	Text  string  `json:"text"`
}

type trendPair struct {
	Key   string
	Count int
}

// MarshalJSON writes [key, count] like the Python package's tuples.
func (p trendPair) MarshalJSON() ([]byte, error) {
	return json.Marshal([2]any{p.Key, p.Count})
}

// counter keeps insertion order so ties break like Python's Counter.most_common.
type counter struct {
	counts map[string]int
	order  map[string]int
	seen   int
}

func newCounter() *counter {
	return &counter{counts: map[string]int{}, order: map[string]int{}}
}

func (c *counter) add(key string, n int) {
	if _, ok := c.counts[key]; !ok {
		c.order[key] = c.seen
		c.seen++
	}
	c.counts[key] += n
}

func (c *counter) top(n int) []trendPair {
	pairs := make([]trendPair, 0, len(c.counts))
	for k, v := range c.counts {
		pairs = append(pairs, trendPair{Key: k, Count: v})
	}
	sort.Slice(pairs, func(i, j int) bool {
		if pairs[i].Count != pairs[j].Count {
			return pairs[i].Count > pairs[j].Count
		}
		return c.order[pairs[i].Key] < c.order[pairs[j].Key]
	})
	if n > 0 && len(pairs) > n {
		pairs = pairs[:n]
	}
	return pairs
}

// TopWords counts the most frequent words, ignoring stopwords and URLs.
func TopWords(messages []Message, n int) []WordCount {
	c := newCounter()
	for _, m := range messages {
		text := urlRE.ReplaceAllString(m.Text, "")
		for _, w := range wordRE.FindAllString(text, -1) {
			w = strings.ToLower(w)
			if stopwords[w] {
				continue
			}
			c.add(w, 1)
		}
	}
	pairs := c.top(n)
	out := make([]WordCount, 0, len(pairs))
	for _, p := range pairs {
		out = append(out, WordCount{Word: p.Key, Count: p.Count})
	}
	return out
}

// Summarize returns the same JSON-friendly overview as the Python package.
func Summarize(messages []Message, top int) map[string]any {
	if top <= 0 {
		top = 5
	}
	if len(messages) == 0 {
		return map[string]any{"count": 0}
	}

	perDay := map[string]int{}
	perHour := map[int]int{}
	perWeekday := map[string]int{}
	media := newCounter()
	hashtags := newCounter()
	mentions := newCounter()
	reactions := newCounter()
	channels := map[string]bool{}
	var totalViews int
	var viewedCount int
	var datedCount int
	var withMedia, forwarded int
	var firstDate, lastDate *time.Time
	scores := make([]float64, 0, len(messages))

	for _, m := range messages {
		channels[m.Channel] = true
		if m.Date != nil {
			datedCount++
			day := m.Date.Format("2006-01-02")
			perDay[day]++
			perHour[m.Date.Hour()]++
			perWeekday[m.Date.Weekday().String()]++
			if firstDate == nil || m.Date.Before(*firstDate) {
				firstDate = m.Date
			}
			if lastDate == nil || m.Date.After(*lastDate) {
				lastDate = m.Date
			}
		}
		if m.Views != nil {
			totalViews += *m.Views
			viewedCount++
		}
		if len(m.Media) > 0 {
			withMedia++
		}
		if m.ForwardedFrom != nil {
			forwarded++
		}
		for _, t := range m.MediaTypes() {
			media.add(t, 1)
		}
		for _, h := range m.Hashtags {
			hashtags.add(strings.ToLower(h), 1)
		}
		for _, mention := range m.Mentions {
			mentions.add(strings.ToLower(mention), 1)
		}
		for emoji, count := range m.Reactions {
			reactions.add(emoji, count)
		}
		if m.Text != "" {
			scores = append(scores, Sentiment(m.Text))
		}
	}

	topPosts := make([]briefPost, 0, len(messages))
	for _, m := range messages {
		if m.Views == nil {
			continue
		}
		text := m.Text
		if len([]rune(text)) > 140 {
			text = string([]rune(text)[:140]) + "…"
		}
		topPosts = append(topPosts, briefPost{ID: m.ID, URL: m.URL, Views: m.Views, Date: FormatDate(m.Date), Text: text})
	}
	sort.SliceStable(topPosts, func(i, j int) bool {
		vi, vj := 0, 0
		if topPosts[i].Views != nil {
			vi = *topPosts[i].Views
		}
		if topPosts[j].Views != nil {
			vj = *topPosts[j].Views
		}
		return vi > vj
	})
	if len(topPosts) > top {
		topPosts = topPosts[:top]
	}

	avgViews := any(nil)
	if viewedCount > 0 {
		avgViews = int(float64(totalViews)/float64(viewedCount) + 0.5)
	}
	days := max(len(perDay), 1)

	first, last := any(nil), any(nil)
	if firstDate != nil {
		first = firstDate.Format(DateLayout)
	}
	if lastDate != nil {
		last = lastDate.Format(DateLayout)
	}

	avgSentiment := 0.0
	pos, neutral, neg := 0, 0, 0
	if len(scores) > 0 {
		sum := 0.0
		for _, s := range scores {
			sum += s
			switch {
			case s > 0:
				pos++
			case s < 0:
				neg++
			default:
				neutral++
			}
		}
		avgSentiment = round3(sum / float64(len(scores)))
	}

	channelNames := make([]string, 0, len(channels))
	for c := range channels {
		channelNames = append(channelNames, c)
	}
	sort.Strings(channelNames)

	return map[string]any{
		"count":            len(messages),
		"channels":         channelNames,
		"first_date":       first,
		"last_date":        last,
		"posts_per_day":    round2(float64(datedCount) / float64(days)),
		"total_views":      totalViews,
		"avg_views":        avgViews,
		"with_media":       withMedia,
		"forwarded":        forwarded,
		"media_types":      sortedCounts(media.counts),
		"top_posts":        topPosts,
		"top_hashtags":     hashtags.top(top * 2),
		"top_mentions":     mentions.top(top * 2),
		"top_words":        TopWords(messages, top*4),
		"reactions":        sortedCounts(reactions.counts),
		"sentiment":        map[string]any{"average": avgSentiment, "positive": pos, "neutral": neutral, "negative": neg},
		"posts_by_day":     sortedCounts(perDay),
		"posts_by_hour":    hoursMap(perHour),
		"posts_by_weekday": sortedCounts(perWeekday),
	}
}

// FormatSummary renders Summarize output for humans.
func FormatSummary(stats map[string]any) string {
	count, _ := stats["count"].(int)
	if count == 0 {
		return "No messages."
	}
	channels, _ := stats["channels"].([]string)
	first, _ := stats["first_date"].(string)
	last, _ := stats["last_date"].(string)
	postsPerDay, _ := stats["posts_per_day"].(float64)
	totalViews, _ := stats["total_views"].(int)
	avgViews := 0
	if v, ok := stats["avg_views"].(int); ok {
		avgViews = v
	}
	withMedia, _ := stats["with_media"].(int)
	forwarded, _ := stats["forwarded"].(int)
	sentiment, _ := stats["sentiment"].(map[string]any)
	positive, _ := sentiment["positive"].(int)
	neutral, _ := sentiment["neutral"].(int)
	negative, _ := sentiment["negative"].(int)
	avgSentiment, _ := sentiment["average"].(float64)

	lines := []string{
		fmt.Sprintf("📊 %d messages from %s", count, strings.Join(channels, ", ")),
		fmt.Sprintf("   %s  →  %s  (%.2f posts/day)", orQuestion(first), orQuestion(last), postsPerDay),
		fmt.Sprintf("👁  total views %s · average %s", formatThousands(totalViews), formatThousands(avgViews)),
		fmt.Sprintf("📎 with media %d %v · forwarded %d", withMedia, stats["media_types"], forwarded),
		fmt.Sprintf("🙂 sentiment avg %+g (+%d / =%d / -%d)", avgSentiment, positive, neutral, negative),
		"",
		"🔥 Top posts:",
	}
	if posts, ok := stats["top_posts"].([]briefPost); ok {
		for _, p := range posts {
			text := []rune(p.Text)
			if len(text) > 60 {
				text = text[:60]
			}
			views := 0
			if p.Views != nil {
				views = *p.Views
			}
			lines = append(lines, fmt.Sprintf("   %9s  %s  %q", formatThousands(views), p.URL, string(text)))
		}
	}
	if pairs, ok := stats["top_hashtags"].([]trendPair); ok && len(pairs) > 0 {
		parts := make([]string, 0, len(pairs))
		for _, p := range pairs {
			parts = append(parts, fmt.Sprintf("#%s(%d)", p.Key, p.Count))
		}
		lines = append(lines, "", "#️⃣  "+strings.Join(parts, "  "))
	}
	if words, ok := stats["top_words"].([]WordCount); ok && len(words) > 0 {
		limit := min(len(words), 15)
		parts := make([]string, 0, limit)
		for _, w := range words[:limit] {
			parts = append(parts, fmt.Sprintf("%s(%d)", w.Word, w.Count))
		}
		lines = append(lines, "🔤 "+strings.Join(parts, "  "))
	}
	if hours, ok := stats["posts_by_hour"].(map[int]int); ok {
		peak := 0
		for _, c := range hours {
			peak = max(peak, c)
		}
		if peak > 0 {
			lines = append(lines, "", "🕒 Posts by hour (UTC):")
			for h := 0; h < 24; h++ {
				if c := hours[h]; c > 0 {
					lines = append(lines, fmt.Sprintf("   %02d %s %d", h, bar(c, peak, 30), c))
				}
			}
		}
	}
	return strings.Join(lines, "\n")
}

func bar(value, maximum, width int) string {
	if maximum == 0 {
		return ""
	}
	n := int(float64(width)*float64(value)/float64(maximum) + 0.5)
	if value > 0 && n < 1 {
		n = 1
	}
	return strings.Repeat("█", n)
}

func orQuestion(s string) string {
	if s == "" {
		return "?"
	}
	return s
}

func sortedCounts(counts map[string]int) map[string]int {
	out := make(map[string]int, len(counts))
	for k, v := range counts {
		out[k] = v
	}
	return out
}

func hoursMap(counts map[int]int) map[int]int {
	out := make(map[int]int, 24)
	for h := 0; h < 24; h++ {
		out[h] = counts[h]
	}
	return out
}

func round3(v float64) float64 { return float64(int(v*1000+sign(v)*0.5)) / 1000 }
func round2(v float64) float64 { return float64(int(v*100+sign(v)*0.5)) / 100 }

func sign(v float64) float64 {
	if v < 0 {
		return -1
	}
	return 1
}
