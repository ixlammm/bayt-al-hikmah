package tgscraper

import (
	"encoding/json"
	"os"
	"path/filepath"
)

// DefaultStateFile is where incremental scrapes remember the last seen id.
func DefaultStateFile() string {
	if env := os.Getenv("TGSCRAPER_STATE"); env != "" {
		return env
	}
	home, err := os.UserHomeDir()
	if err != nil {
		return ".tgscraper/state.json"
	}
	return filepath.Join(home, ".tgscraper", "state.json")
}

// State remembers the newest scraped message per channel.
type State struct {
	Path string
	Data map[string]int64
}

// NewState loads (or creates) the state at path; "" means DefaultStateFile().
func NewState(path string) *State {
	if path == "" {
		path = DefaultStateFile()
	}
	s := &State{Path: path, Data: map[string]int64{}}
	raw, err := os.ReadFile(path)
	if err != nil {
		return s
	}
	var data map[string]int64
	if err := json.Unmarshal(raw, &data); err != nil {
		return s
	}
	s.Data = data
	return s
}

// LastID returns the newest id seen for channel (0 when unknown).
func (s *State) LastID(channel string) int64 {
	return s.Data[normalizeKey(channel)]
}

// Update records messageID if it is newer than the stored one.
func (s *State) Update(channel string, messageID int64) {
	key := normalizeKey(channel)
	if messageID > s.Data[key] {
		s.Data[key] = messageID
	}
}

// Save writes the state file.
func (s *State) Save() error {
	if err := os.MkdirAll(filepath.Dir(s.Path), 0o755); err != nil {
		return err
	}
	raw, err := json.MarshalIndent(s.Data, "", "  ")
	if err != nil {
		return err
	}
	return os.WriteFile(s.Path, raw, 0o644)
}

// Reset forgets one channel, or everything when channel is empty.
func (s *State) Reset(channel string) {
	if channel == "" {
		s.Data = map[string]int64{}
		return
	}
	delete(s.Data, normalizeKey(channel))
}

func normalizeKey(channel string) string {
	return lowerASCII(channel)
}

func lowerASCII(s string) string {
	b := []byte(s)
	for i, c := range b {
		if 'A' <= c && c <= 'Z' {
			b[i] = c + ('a' - 'A')
		}
	}
	return string(b)
}
