package tgscraper

import (
	"context"
	"sort"
	"sync"
	"time"
)

// A pageBlock is a contiguous range of post ids that has been fetched.
type pageBlock struct {
	newest      int64
	oldest      int64
	linkedAbove bool // no unfetched post between this block and the one above
	dead        bool
}

type fetchResult struct {
	cursor int64
	page   *Page
	err    error
}

// seekMessages fetches a finite limit in parallel by probing older post ids.
//
// The web preview only paginates with ?before=<id>, which cannot be walked
// concurrently. Instead we fetch a first page, estimate how many post ids a
// page spans, fire probes at older ids, then fill any holes between the
// fetched ranges until the newest Limit posts are covered without gaps.
func (s *Scraper) seekMessages(ctx context.Context, name string, opts MessageOptions, workers int) ([]Message, error) {
	interval := s.Delay / time.Duration(workers)
	if interval < 0 {
		interval = 0
	}

	messages := map[int64]Message{}
	first, err := s.page(ctx, name, opts.Before, opts.Query, interval)
	if err != nil {
		return nil, err
	}
	addPage(messages, first)
	if len(first.Messages) == 0 {
		return []Message{}, nil
	}

	blocks := []*pageBlock{{
		newest:      first.Messages[len(first.Messages)-1].ID,
		oldest:      first.Messages[0].ID,
		linkedAbove: true,
	}}
	if len(messages) >= opts.Limit {
		return sortedMessages(messages, opts.Limit), nil
	}

	atEnd := first.Before == 0
	if !atEnd {
		// Estimate the id span of one page from the first page.
		k := len(first.Messages)
		idsPerPost := 1.0
		if k >= 2 {
			idsPerPost = float64(blocks[0].newest-blocks[0].oldest) / float64(k-1)
		}
		if idsPerPost < 1 {
			idsPerPost = 1
		}
		step := int64(idsPerPost*float64(k) + 0.5)
		if step < 1 {
			step = 1
		}
		pages := (opts.Limit + k - 1) / k
		base := first.Before
		var cursors []int64
		for i := 1; i < pages; i++ {
			cursor := base - int64(i-1)*step
			if cursor <= 1 {
				break
			}
			cursors = append(cursors, cursor)
		}
		if len(cursors) > 0 {
			results, err := s.fetchPages(ctx, name, cursors, opts.Query, interval, workers)
			if err != nil {
				return nil, err
			}
			for _, result := range results {
				if result.err != nil {
					return nil, result.err
				}
				if len(result.page.Messages) == 0 {
					atEnd = true
					continue
				}
				addPage(messages, result.page)
				blocks = append(blocks, blockOf(result.page))
			}
		}
	}
	linkBlocks(blocks)

	for round := 0; round < max(64, opts.Limit); round++ {
		blocks = liveBlocks(blocks)

		if len(messages) >= opts.Limit {
			ordered := sortedMessages(messages, 0)
			if resolvedTo(blocks, ordered[opts.Limit-1].ID) {
				return sortedMessages(messages, opts.Limit), nil
			}
		} else if atEnd && allLinked(blocks) {
			return sortedMessages(messages, 0), nil
		}

		// The initial probes covered less than the requested limit: fetch
		// another batch below the oldest block with a corrected estimate.
		if len(messages) < opts.Limit && !atEnd && allLinked(blocks) {
			cursors := extensionCursors(blocks, messages, opts.Limit)
			if len(cursors) > 0 {
				results, err := s.fetchPages(ctx, name, cursors, opts.Query, interval, workers)
				if err != nil {
					return nil, err
				}
				previous := len(blocks)
				for _, result := range results {
					if result.err != nil {
						return nil, result.err
					}
					if len(result.page.Messages) == 0 {
						atEnd = true
						continue
					}
					addPage(messages, result.page)
					blocks = append(blocks, blockOf(result.page))
				}
				for i := previous; i < len(blocks); i++ {
					if i > 0 {
						blocks[i].linkedAbove = blocks[i].newest >= blocks[i-1].oldest-1
					}
				}
				if previous < len(blocks) && cursors[0] == blocks[previous-1].oldest {
					// The batch starts exactly where the previous block ends.
					blocks[previous].linkedAbove = true
				}
				continue
			}
			atEnd = true
		}

		probes, targets := probeCursors(blocks)
		if len(probes) == 0 {
			break
		}
		results, err := s.fetchPages(ctx, name, probes, opts.Query, interval, workers)
		if err != nil {
			return nil, err
		}
		for _, result := range results {
			if result.err != nil {
				return nil, result.err
			}
			target := targets[result.cursor]
			if target == nil || target.dead {
				continue
			}
			if len(result.page.Messages) == 0 {
				if target == blocks[len(blocks)-1] {
					atEnd = true
				} else if idx := blockIndex(blocks, target); idx >= 0 && idx+1 < len(blocks) {
					// The server says nothing exists below target.oldest; stop
					// probing that link so the loop cannot stall.
					blocks[idx+1].linkedAbove = true
				}
				continue
			}
			addPage(messages, result.page)
			fill := blockOf(result.page)
			// A probe at target.oldest returns the immediate predecessors, so the
			// two ranges are contiguous by construction.
			target.oldest = fill.oldest
			mergeDown(blocks, target)
		}
	}
	return sortedMessages(messages, opts.Limit), nil
}

func blockOf(page *Page) *pageBlock {
	return &pageBlock{
		newest: page.Messages[len(page.Messages)-1].ID,
		oldest: page.Messages[0].ID,
	}
}

func addPage(messages map[int64]Message, page *Page) {
	if page == nil {
		return
	}
	for _, msg := range page.Messages {
		mergeInto(messages, msg)
	}
}

// mergeInto keeps the richer copy of a post. Telegram serves the same post with
// slightly different markup on different pagination pages (a forward name can
// be empty on one page), and a parallel scrape sees it more than once.
func mergeInto(messages map[int64]Message, msg Message) {
	old, ok := messages[msg.ID]
	if !ok || messageWeight(msg) > messageWeight(old) {
		messages[msg.ID] = msg
	}
}

func messageWeight(m Message) int {
	weight := len([]rune(m.Text)) + len(m.Media)*10 + len(m.Links) + len(m.Hashtags) + len(m.Mentions) + len(m.Reactions)
	if m.ForwardedFrom != nil && *m.ForwardedFrom != "" {
		weight += 50
	}
	if m.Author != nil && *m.Author != "" {
		weight += 20
	}
	if m.HTML != "" {
		weight++
	}
	return weight
}

func liveBlocks(blocks []*pageBlock) []*pageBlock {
	out := blocks[:0]
	for _, block := range blocks {
		if !block.dead {
			out = append(out, block)
		}
	}
	return out
}

// linkBlocks sorts blocks newest first and flags adjacent ranges that overlap
// (or use consecutive ids, so nothing can be missing between them).
func linkBlocks(blocks []*pageBlock) {
	sort.SliceStable(blocks, func(i, j int) bool { return blocks[i].newest > blocks[j].newest })
	for i := range blocks {
		if i == 0 {
			blocks[i].linkedAbove = true
			continue
		}
		blocks[i].linkedAbove = blocks[i].newest >= blocks[i-1].oldest-1
	}
}

// mergeDown folds every block overlapping target into it.
func mergeDown(blocks []*pageBlock, target *pageBlock) {
	for {
		idx := blockIndex(blocks, target)
		if idx < 0 || idx+1 >= len(blocks) {
			return
		}
		next := blocks[idx+1]
		if next.dead || target.oldest > next.newest+1 {
			return
		}
		if next.oldest < target.oldest {
			target.oldest = next.oldest
		}
		next.dead = true
		if idx+2 < len(blocks) {
			blocks[idx+2].linkedAbove = blocks[idx+2].linkedAbove || blocks[idx+2].newest >= target.oldest-1
		}
	}
}

func blockIndex(blocks []*pageBlock, block *pageBlock) int {
	for i, candidate := range blocks {
		if candidate == block {
			return i
		}
	}
	return -1
}

// probeCursors returns one probe per unresolved link, plus an extension probe
// below the oldest block while the scrape still needs more posts.
func probeCursors(blocks []*pageBlock) ([]int64, map[int64]*pageBlock) {
	targets := map[int64]*pageBlock{}
	var probes []int64
	for i := 1; i < len(blocks); i++ {
		if blocks[i].linkedAbove || blocks[i].dead {
			continue
		}
		upper := blocks[i-1]
		cursor := upper.oldest
		if cursor <= 1 {
			continue
		}
		if _, seen := targets[cursor]; seen {
			continue
		}
		targets[cursor] = upper
		probes = append(probes, cursor)
	}
	return probes, targets
}

// resolvedTo reports whether the top of the chain reaches the post with id nth
// through linked blocks.
func resolvedTo(blocks []*pageBlock, nth int64) bool {
	for i, block := range blocks {
		if i > 0 && !block.linkedAbove {
			return false
		}
		if nth >= block.oldest {
			return true // this block reaches down to (or past) nth
		}
	}
	return false
}

// extensionCursors estimates the cursors of a further batch of pages below
// the oldest fetched block.
func extensionCursors(blocks []*pageBlock, messages map[int64]Message, limit int) []int64 {
	last := blocks[len(blocks)-1]
	if last.oldest <= 1 {
		return nil
	}
	idsPerPost := 1.0
	if len(messages) >= 2 && len(blocks) > 0 {
		span := float64(blocks[0].newest - last.oldest)
		idsPerPost = span / float64(len(messages)-1)
	}
	if idsPerPost < 1 {
		idsPerPost = 1
	}
	pageSize := float64(len(messages)) / float64(len(blocks))
	if pageSize < 1 {
		pageSize = 1
	}
	step := int64(idsPerPost*pageSize + 0.5)
	if step < 1 {
		step = 1
	}
	remaining := limit - len(messages)
	pages := int(float64(remaining)/pageSize) + 2
	if pages > 64 {
		pages = 64
	}
	cursors := make([]int64, 0, pages)
	for i := 0; i < pages; i++ {
		cursor := last.oldest - int64(i)*step
		if cursor <= 1 {
			break
		}
		cursors = append(cursors, cursor)
	}
	return cursors
}

func allLinked(blocks []*pageBlock) bool {
	for i, block := range blocks {
		if i > 0 && !block.linkedAbove {
			return false
		}
	}
	return true
}

func sortedMessages(messages map[int64]Message, limit int) []Message {
	out := make([]Message, 0, len(messages))
	for _, msg := range messages {
		out = append(out, msg)
	}
	sort.Slice(out, func(i, j int) bool { return out[i].ID > out[j].ID })
	if limit > 0 && len(out) > limit {
		out = out[:limit]
	}
	return out
}

// fetchPages requests cursors concurrently, at most workers at a time.
func (s *Scraper) fetchPages(ctx context.Context, name string, cursors []int64, query string, interval time.Duration, workers int) ([]fetchResult, error) {
	type job struct {
		index  int
		cursor int64
	}
	results := make([]fetchResult, len(cursors))
	jobs := make(chan job)
	var wg sync.WaitGroup
	var mu sync.Mutex
	var firstErr error

	if workers < 1 {
		workers = 1
	}
	for w := 0; w < workers; w++ {
		wg.Add(1)
		go func() {
			defer wg.Done()
			for task := range jobs {
				page, err := s.page(ctx, name, task.cursor, query, interval)
				results[task.index] = fetchResult{cursor: task.cursor, page: page, err: err}
				if err != nil {
					mu.Lock()
					if firstErr == nil {
						firstErr = err
					}
					mu.Unlock()
				}
			}
		}()
	}
	for i, cursor := range cursors {
		jobs <- job{index: i, cursor: cursor}
	}
	close(jobs)
	wg.Wait()
	if firstErr != nil {
		return nil, firstErr
	}
	return results, nil
}

// ChannelResult is one channel's outcome from ScrapeMany.
type ChannelResult struct {
	Channel  string
	Messages []Message
	Err      error
}

// ScrapeMany scrapes several channels concurrently, at most concurrency at a
// time. Results keep the order of channels.
func (s *Scraper) ScrapeMany(ctx context.Context, channels []string, opts MessageOptions, concurrency int) []ChannelResult {
	if concurrency < 1 {
		concurrency = 1
	}
	if concurrency > len(channels) {
		concurrency = len(channels)
	}
	results := make([]ChannelResult, len(channels))
	jobs := make(chan int)
	var wg sync.WaitGroup
	for w := 0; w < concurrency; w++ {
		wg.Add(1)
		go func() {
			defer wg.Done()
			for index := range jobs {
				name, err := NormalizeChannel(channels[index])
				if err != nil {
					results[index] = ChannelResult{Channel: channels[index], Err: err}
					continue
				}
				messages, err := s.Messages(ctx, name, opts)
				results[index] = ChannelResult{Channel: name, Messages: messages, Err: err}
			}
		}()
	}
	for index := range channels {
		jobs <- index
	}
	close(jobs)
	wg.Wait()
	return results
}
