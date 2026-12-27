package tgscraper

import (
	"context"
	"fmt"
	"mime"
	"net/http"
	"os"
	"path"
	"path/filepath"
	"sort"
	"strings"
	"sync"
	"time"
)

// downloadable media types of the public preview.
var downloadable = map[string]bool{
	"photo": true, "video": true, "round_video": true, "voice": true, "sticker": true,
}

// MediaOptions configures DownloadMedia.
type MediaOptions struct {
	Types     []string // empty = photo, video, round_video, voice, sticker
	Proxy     string
	Overwrite bool
	Workers   int // concurrent downloads (0/1 = sequential)
}

// MediaFile is one downloaded attachment, with the post it came from.
type MediaFile struct {
	Path    string
	Message Message
	Index   int // 0-based position of the attachment inside the post
	Media   Media
}

// DownloadMedia saves photos/videos/voice notes to folder as
// <channel>_<id>_<n>.<ext> and returns the paths. Documents are not
// downloadable from the public preview (they link back to the Telegram app).
func DownloadMedia(ctx context.Context, messages []Message, folder string, opts MediaOptions) ([]string, error) {
	files, err := DownloadMediaFiles(ctx, messages, folder, opts)
	if err != nil {
		return nil, err
	}
	paths := make([]string, 0, len(files))
	for _, file := range files {
		paths = append(paths, file.Path)
	}
	return paths, nil
}

// DownloadMediaFiles is DownloadMedia with the originating post and attachment
// kept alongside each saved path.
func DownloadMediaFiles(ctx context.Context, messages []Message, folder string, opts MediaOptions) ([]MediaFile, error) {
	if err := os.MkdirAll(folder, 0o755); err != nil {
		return nil, err
	}
	wanted := downloadable
	if len(opts.Types) > 0 {
		wanted = map[string]bool{}
		for _, t := range opts.Types {
			if downloadable[t] {
				wanted[t] = true
			}
		}
	}

	type task struct {
		message Message
		index   int
		media   Media
	}
	var tasks []task
	for _, message := range messages {
		for index, media := range message.Media {
			if !wanted[media.Type] || media.URL == nil || !strings.HasPrefix(*media.URL, "http") {
				continue
			}
			tasks = append(tasks, task{message: message, index: index, media: media})
		}
	}
	if len(tasks) == 0 {
		return []MediaFile{}, nil
	}

	workers := opts.Workers
	if workers < 1 {
		workers = 1
	}
	if workers > len(tasks) {
		workers = len(tasks)
	}
	client, err := newMediaClient(opts.Proxy)
	if err != nil {
		return nil, err
	}

	saved := make([]MediaFile, 0, len(tasks))
	var mu sync.Mutex
	var wg sync.WaitGroup
	jobs := make(chan task)
	for w := 0; w < workers; w++ {
		wg.Add(1)
		go func() {
			defer wg.Done()
			for job := range jobs {
				if path, ok := downloadOne(ctx, client, folder, job.message, job.index, job.media, opts.Overwrite); ok {
					mu.Lock()
					saved = append(saved, MediaFile{Path: path, Message: job.message, Index: job.index, Media: job.media})
					mu.Unlock()
				}
			}
		}()
	}
	for _, job := range tasks {
		jobs <- job
	}
	close(jobs)
	wg.Wait()
	sort.Slice(saved, func(i, j int) bool { return saved[i].Path < saved[j].Path })
	return saved, nil
}

func downloadOne(ctx context.Context, client *http.Client, folder string, message Message, index int, media Media, overwrite bool) (string, bool) {
	ext := path.Ext(media.URLPath())
	stem := filepath.Join(folder, fmt.Sprintf("%s_%d_%d", message.Channel, message.ID, index+1))
	if existing, _ := filepath.Glob(stem + ".*"); len(existing) > 0 && !overwrite {
		return existing[0], true
	}
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, *media.URL, nil)
	if err != nil {
		return "", false
	}
	req.Header.Set("User-Agent", DefaultUserAgent)
	resp, err := client.Do(req)
	if err != nil {
		return "", false
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusOK {
		return "", false
	}
	if ext == "" {
		contentType := strings.Split(resp.Header.Get("Content-Type"), ";")[0]
		if exts, _ := mime.ExtensionsByType(contentType); len(exts) > 0 {
			ext = exts[0]
		} else {
			ext = ".bin"
		}
	}
	target := stem + ext
	out, err := os.Create(target)
	if err != nil {
		return "", false
	}
	_, copyErr := out.ReadFrom(resp.Body)
	out.Close()
	if copyErr != nil {
		return "", false
	}
	return target, true
}

func newMediaClient(proxyURL string) (*http.Client, error) {
	if proxyURL == "" {
		return &http.Client{Timeout: 60 * time.Second}, nil
	}
	base, err := newHTTPClient(proxyURL, 60*time.Second)
	if err != nil {
		return nil, err
	}
	base.CheckRedirect = nil
	return base, nil
}

// URLPath returns the path component of a media URL.
func (m Media) URLPath() string {
	if m.URL == nil {
		return ""
	}
	u := *m.URL
	if i := strings.IndexAny(u, "?#"); i >= 0 {
		u = u[:i]
	}
	if i := strings.Index(u, "://"); i >= 0 {
		u = u[i+3:]
		if j := strings.IndexByte(u, '/'); j >= 0 {
			return u[j:]
		}
		return ""
	}
	return u
}
