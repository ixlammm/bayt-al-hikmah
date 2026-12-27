package main

import (
	"context"
	"crypto/sha256"
	"encoding/csv"
	"encoding/json"
	"flag"
	"fmt"
	"image"
	_ "image/jpeg"
	_ "image/png"
	"io"
	"os"
	"path/filepath"
	"strings"
	"time"

	"bayt-al-hikmah/scraping/tgscraper"
)

type datasetItem struct {
	Image     string `json:"image"`
	Channel   string `json:"channel"`
	PostID    int64  `json:"post_id"`
	PostURL   string `json:"post_url"`
	Date      string `json:"date"`
	Caption   string `json:"caption"`
	SourceURL string `json:"source_url"`
}

type labelStudioTask struct {
	Data map[string]string `json:"data"`
	Meta map[string]any    `json:"meta"`
}

const labelingConfig = `<View>
  <Image name="image" value="$image" zoom="true" zoomControl="true"/>
  <RectangleLabels name="label" toName="image">
    <Label value="%s" background="#2F9E44"/>
  </RectangleLabels>
</View>
`

func datasetCommand(ctx context.Context, argv []string) int {
	fs := flag.NewFlagSet("dataset", flag.ContinueOnError)
	output := fs.String("o", "datasets/telegram-book-covers", "output directory")
	total := fs.Int("n", 500, "target number of unique images")
	posts := fs.Int("posts", 120, "posts read per channel per pass")
	perPost := fs.Int("photos-per-post", 1, "photos taken from each post (0 = all)")
	maxPerChannel := fs.Int("max-per-channel", 0, "cap images per channel (0 = balanced)")
	label := fs.String("label", "book_cover", "Label Studio rectangle label")
	maxWhite := fs.Float64("max-white", 0.55, "skip images whose near-white pixel share exceeds this (0 = keep all)")
	workers := fs.Int("w", 4, "parallel page fetches per channel")
	mediaWorkers := fs.Int("media-workers", 8, "parallel downloads")
	delay := fs.String("delay", "300ms", "pause between page requests")
	proxies := &multiFlag{}
	fs.Var(proxies, "p", "proxy URL (repeatable)")
	fs.Var(proxies, "proxy", "proxy URL (repeatable)")
	verbose := fs.Bool("v", false, "verbose output")
	channels, err := parseFlags(fs, argv)
	if err != nil {
		return 2
	}
	if len(channels) == 0 || *total <= 0 {
		fmt.Fprintln(os.Stderr, "usage: tgscraper dataset -o DIR -n 500 <channel...>")
		return 2
	}

	interval, err := time.ParseDuration(*delay)
	if err != nil {
		fmt.Fprintf(os.Stderr, "❌ invalid --delay %q: %v\n", *delay, err)
		return 2
	}
	scraper, err := tgscraper.NewScraper(tgscraper.WithDelay(interval), tgscraper.WithProxy((*proxies)...))
	if err != nil {
		fmt.Fprintf(os.Stderr, "❌ %v\n", err)
		return 2
	}
	defer scraper.Close()

	imagesDir := filepath.Join(*output, "images")
	if err := os.MkdirAll(imagesDir, 0o755); err != nil {
		fmt.Fprintf(os.Stderr, "❌ %v\n", err)
		return 1
	}

	counts := map[string]int{}
	cursors := map[string]int64{}
	exhausted := map[string]bool{}
	seenURL := map[string]bool{}
	seenHash := map[string]bool{}
	items := []datasetItem{}

	for pass := 0; pass < 12 && len(items) < *total; pass++ {
		progress := false
		for _, channel := range channels {
			if len(items) >= *total {
				break
			}
			name, err := tgscraper.NormalizeChannel(channel)
			if err != nil {
				fmt.Fprintf(os.Stderr, "⚠️  %v\n", err)
				continue
			}
			if exhausted[name] {
				continue
			}
			remaining := *total - len(items)
			want := (remaining + len(channels) - 1) / len(channels)
			if want < 1 {
				want = 1
			}
			if want > remaining {
				want = remaining
			}
			if *maxPerChannel > 0 {
				if left := *maxPerChannel - counts[name]; left < want {
					want = left
				}
			}
			if want <= 0 {
				continue
			}
			if *verbose {
				fmt.Fprintf(os.Stderr, "→ %s: %d images wanted (pass %d)\n", name, want, pass+1)
			}
			messages, err := scraper.Messages(ctx, name, tgscraper.MessageOptions{
				Limit:   *posts,
				Before:  cursors[name],
				Workers: *workers,
			})
			if err != nil {
				fmt.Fprintf(os.Stderr, "⚠️  %s: %v\n", name, err)
				continue
			}
			if len(messages) == 0 {
				exhausted[name] = true
				continue
			}
			cursors[name] = messages[len(messages)-1].ID

			chosen, urls := choosePhotos(messages, *perPost, seenURL, want)
			if len(chosen) == 0 {
				continue
			}
			for _, url := range urls {
				seenURL[url] = true
			}
			files, err := tgscraper.DownloadMediaFiles(ctx, chosen, imagesDir, tgscraper.MediaOptions{
				Types:   []string{"photo"},
				Workers: *mediaWorkers,
			})
			if err != nil {
				fmt.Fprintf(os.Stderr, "⚠️  %s: %v\n", name, err)
				continue
			}
			for _, file := range files {
				if len(items) >= *total {
					_ = os.Remove(file.Path)
					continue
				}
				if *maxWhite > 0 {
					white, err := whiteFraction(file.Path)
					if err == nil && white > *maxWhite {
						_ = os.Remove(file.Path)
						continue
					}
				}
				hash, err := fileHash(file.Path)
				if err != nil {
					continue
				}
				if seenHash[hash] {
					_ = os.Remove(file.Path)
					continue
				}
				seenHash[hash] = true
				item := datasetItem{
					Image:     filepath.ToSlash(filepath.Join("images", filepath.Base(file.Path))),
					Channel:   file.Message.Channel,
					PostID:    file.Message.ID,
					PostURL:   file.Message.URL,
					Caption:   caption(file.Message.Text),
					SourceURL: *file.Media.URL,
				}
				if file.Message.Date != nil {
					item.Date = file.Message.Date.Format(tgscraper.DateLayout)
				}
				items = append(items, item)
				counts[name]++
				progress = true
			}
			if *verbose {
				fmt.Fprintf(os.Stderr, "   %s: %d images so far\n", name, counts[name])
			}
		}
		if !progress {
			break
		}
	}

	if len(items) == 0 {
		fmt.Fprintln(os.Stderr, "❌ no images downloaded")
		return 1
	}
	if err := writeDataset(*output, items, *label); err != nil {
		fmt.Fprintf(os.Stderr, "❌ %v\n", err)
		return 1
	}

	fmt.Printf("🖼  %d images in %s\n", len(items), imagesDir)
	for _, channel := range channels {
		name, _ := tgscraper.NormalizeChannel(channel)
		fmt.Printf("   %-20s %d\n", name, counts[name])
	}
	fmt.Printf("\nImport %s into Label Studio with config %s\n",
		filepath.Join(*output, "labelstudio.json"), filepath.Join(*output, "labeling-config.xml"))
	return 0
}

// choosePhotos walks posts newest-first and picks not-yet-downloaded photos,
// at most perPost from each post, until want images are picked.
func choosePhotos(messages []tgscraper.Message, perPost int, seen map[string]bool, want int) ([]tgscraper.Message, []string) {
	var chosen []tgscraper.Message
	var urls []string
	for _, message := range messages {
		var picked []tgscraper.Media
		for _, media := range message.Media {
			if media.Type != "photo" || media.URL == nil || seen[*media.URL] {
				continue
			}
			picked = append(picked, media)
			if perPost > 0 && len(picked) >= perPost {
				break
			}
		}
		if len(picked) == 0 {
			continue
		}
		copied := message
		copied.Media = picked
		chosen = append(chosen, copied)
		for _, media := range picked {
			urls = append(urls, *media.URL)
		}
		if len(urls) >= want {
			break
		}
	}
	return chosen, urls
}

func caption(text string) string {
	text = strings.Join(strings.Fields(text), " ")
	runes := []rune(text)
	if len(runes) > 300 {
		return string(runes[:300]) + "…"
	}
	return text
}

// whiteFraction estimates how much of an image is near-white. Scanned book
// pages and text-only posts are mostly white; product photos of books are not.
func whiteFraction(path string) (float64, error) {
	f, err := os.Open(path)
	if err != nil {
		return 0, err
	}
	defer f.Close()
	img, _, err := image.Decode(f)
	if err != nil {
		return 0, err
	}
	bounds := img.Bounds()
	white, total := 0, 0
	for y := bounds.Min.Y; y < bounds.Max.Y; y += 3 {
		for x := bounds.Min.X; x < bounds.Max.X; x += 3 {
			r, g, b, _ := img.At(x, y).RGBA()
			if r>>8 > 210 && g>>8 > 210 && b>>8 > 210 {
				white++
			}
			total++
		}
	}
	if total == 0 {
		return 0, nil
	}
	return float64(white) / float64(total), nil
}

func fileHash(path string) (string, error) {
	f, err := os.Open(path)
	if err != nil {
		return "", err
	}
	defer f.Close()
	h := sha256.New()
	if _, err := io.Copy(h, f); err != nil {
		return "", err
	}
	return fmt.Sprintf("%x", h.Sum(nil)), nil
}

func writeDataset(output string, items []datasetItem, label string) error {
	csvPath := filepath.Join(output, "manifest.csv")
	f, err := os.Create(csvPath)
	if err != nil {
		return err
	}
	defer f.Close()
	if _, err := f.WriteString("\ufeff"); err != nil {
		return err
	}
	writer := csv.NewWriter(f)
	header := []string{"image", "channel", "post_id", "post_url", "date", "caption", "source_url"}
	if err := writer.Write(header); err != nil {
		return err
	}
	for _, item := range items {
		row := []string{
			item.Image, item.Channel, fmt.Sprint(item.PostID), item.PostURL,
			item.Date, item.Caption, item.SourceURL,
		}
		if err := writer.Write(row); err != nil {
			return err
		}
	}
	writer.Flush()
	if err := writer.Error(); err != nil {
		return err
	}

	raw, err := json.MarshalIndent(items, "", "  ")
	if err != nil {
		return err
	}
	if err := os.WriteFile(filepath.Join(output, "manifest.json"), raw, 0o644); err != nil {
		return err
	}

	tasks := make([]labelStudioTask, 0, len(items))
	for _, item := range items {
		tasks = append(tasks, labelStudioTask{
			Data: map[string]string{"image": "/data/local-files/?d=" + item.Image},
			Meta: map[string]any{
				"channel": item.Channel, "post_id": item.PostID, "post_url": item.PostURL, "caption": item.Caption,
			},
		})
	}
	raw, err = json.MarshalIndent(tasks, "", "  ")
	if err != nil {
		return err
	}
	if err := os.WriteFile(filepath.Join(output, "labelstudio.json"), raw, 0o644); err != nil {
		return err
	}
	config := fmt.Sprintf(labelingConfig, label)
	return os.WriteFile(filepath.Join(output, "labeling-config.xml"), []byte(config), 0o644)
}
