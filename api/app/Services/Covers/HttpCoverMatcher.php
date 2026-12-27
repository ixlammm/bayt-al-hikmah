<?php

namespace App\Services\Covers;

use App\Exceptions\CoverMatcherException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Client for the internal OpenCV cover matcher (covers/). Images are sent as
 * base64 JSON to the service; the service returns the strongest candidate
 * whose cover was found inside the Telegram photo. Several books are matched
 * concurrently with one HTTP pool.
 */
class HttpCoverMatcher implements CoverMatcher
{
    public function bestMatch(string $photo, array $candidates): ?array
    {
        $results = $this->bestMatches([
            'single' => ['photo' => $photo, 'candidates' => $candidates],
        ]);

        return $results['single'] ?? null;
    }

    public function bestMatches(array $requests): array
    {
        if ($requests === []) {
            return [];
        }

        $url = rtrim((string) config('covers.matcher_url'), '/');
        $token = (string) config('covers.matcher_token');

        if ($url === '' || $token === '') {
            throw CoverMatcherException::unavailable();
        }

        $entries = [];

        foreach ($requests as $key => $request) {
            if (! is_array($request)) {
                continue;
            }

            $photos = [];

            if (is_array($request['photos'] ?? null)) {
                foreach ($request['photos'] as $photo) {
                    if (is_string($photo) && $photo !== '') {
                        $photos[] = $photo;
                    }
                }
            } elseif (is_string($request['photo'] ?? null) && $request['photo'] !== '') {
                $photos[] = $request['photo'];
            }

            $entries[] = [
                'key' => $key,
                'photos' => $photos,
                'candidates' => $this->cleanCandidates($request['candidates'] ?? []),
            ];
        }

        if ($entries === []) {
            return [];
        }

        $results = [];

        foreach ($entries as $entry) {
            $results[$entry['key']] = null;
        }

        // Build and send one small group of payloads at a time so large
        // candidate photos are not all base64-encoded in memory at once.
        $concurrency = max(1, (int) config('covers.matcher_concurrency', 2));

        foreach (array_chunk($entries, $concurrency) as $chunk) {
            $payloads = [];

            foreach ($chunk as $entry) {
                if ($entry['photos'] === [] || $entry['candidates'] === []) {
                    continue;
                }

                $payload = [
                    'candidates' => array_map(fn (array $candidate) => [
                        'id' => (string) $candidate['id'],
                        'image' => base64_encode((string) $candidate['image']),
                    ], $entry['candidates']),
                ];

                if (count($entry['photos']) === 1) {
                    $payload['photo'] = base64_encode($entry['photos'][0]);
                } else {
                    $payload['photos'] = array_map('base64_encode', $entry['photos']);
                }

                $payloads[$entry['key']] = $payload;
            }

            if ($payloads === []) {
                unset($chunk);

                continue;
            }

            $poolKeys = [];
            $index = 0;

            foreach (array_keys($payloads) as $key) {
                $poolKeys[$key] = 'r'.$index++;
            }

            try {
                $responses = Http::pool(
                    function (Pool $pool) use ($payloads, $poolKeys, $url, $token) {
                        foreach ($payloads as $key => $payload) {
                            $pool->as($poolKeys[$key])
                                ->withToken($token)
                                ->acceptJson()
                                ->timeout((int) config('covers.matcher_timeout', 60))
                                ->post($url.'/match', $payload);
                        }
                    },
                    count($payloads),
                );
            } catch (Throwable) {
                throw CoverMatcherException::unavailable();
            }

            unset($payloads);

            foreach ($chunk as $entry) {
                if (! array_key_exists($entry['key'], $poolKeys)) {
                    continue;
                }

                $response = $responses[$poolKeys[$entry['key']]] ?? null;

                if (! $response instanceof Response) {
                    throw CoverMatcherException::unavailable();
                }

                if (! $response->successful()) {
                    throw CoverMatcherException::unavailable();
                }

                $body = $response->json();

                if (! is_array($body) || ! array_key_exists('best', $body)) {
                    throw CoverMatcherException::invalidResponse();
                }

                $results[$entry['key']] = $this->pickBest(
                    $body,
                    array_column($entry['candidates'], 'id'),
                );
            }

            unset($responses, $poolKeys, $chunk);
        }

        return $results;
    }

    /**
     * @return list<array{id: string, image: string}>
     */
    private function cleanCandidates(mixed $candidates): array
    {
        if (! is_array($candidates)) {
            return [];
        }

        $clean = [];

        foreach ($candidates as $candidate) {
            if (is_array($candidate)
                && is_string($candidate['id'] ?? null)
                && $candidate['id'] !== ''
                && is_string($candidate['image'] ?? null)
                && $candidate['image'] !== '') {
                $clean[] = $candidate;
            }
        }

        return $clean;
    }

    /**
     * @param  list<string>  $candidateIds
     * @return array{id: string, score: float, inliers: int, good_matches: int, inlier_ratio: float, correlation: float, coverage: float, area_fraction: float, quality: float, width: int, height: int}|null
     */
    private function pickBest(array $body, array $candidateIds): ?array
    {
        $ids = array_flip($candidateIds);
        $matched = [];

        if (is_array($body['matches'] ?? null)) {
            foreach ($body['matches'] as $match) {
                if (! is_array($match) || ($match['matched'] ?? false) !== true) {
                    continue;
                }

                $id = is_string($match['id'] ?? null) ? $match['id'] : null;

                if ($id === null || ! isset($ids[$id])) {
                    continue;
                }

                $entry = $this->normalizeMatch($id, $match);
                $strength = $entry['inliers'] / ($entry['inliers'] + 40.0);
                $entry['rank'] = ($entry['quality'] > 0 ? $entry['quality'] : 0.5) * $strength;
                $matched[] = $entry;
            }
        }

        if ($matched !== []) {
            usort($matched, function (array $a, array $b): int {
                if ($a['rank'] === $b['rank']) {
                    return $b['inliers'] <=> $a['inliers'];
                }

                return $b['rank'] <=> $a['rank'];
            });

            $best = $matched[0];
            unset($best['rank']);

            return $best;
        }

        return $this->parseBest($body['best'] ?? null, $candidateIds);
    }

    /**
     * @param  array<string, mixed>  $match
     * @return array{id: string, score: float, inliers: int, good_matches: int, inlier_ratio: float, correlation: float, coverage: float, area_fraction: float, quality: float, width: int, height: int}
     */
    private function normalizeMatch(string $id, array $match): array
    {
        return [
            'id' => $id,
            'score' => (float) ($match['score'] ?? 0),
            'inliers' => (int) ($match['inliers'] ?? 0),
            'good_matches' => (int) ($match['good_matches'] ?? 0),
            'inlier_ratio' => (float) ($match['inlier_ratio'] ?? 0),
            'correlation' => (float) ($match['correlation'] ?? 0),
            'coverage' => (float) ($match['coverage'] ?? 0),
            'area_fraction' => (float) ($match['area_fraction'] ?? 0),
            'quality' => (float) ($match['quality'] ?? 0),
            'width' => (int) ($match['width'] ?? 0),
            'height' => (int) ($match['height'] ?? 0),
        ];
    }

    /**
     * @param  list<string>  $candidateIds
     * @return array{id: string, score: float, inliers: int, good_matches: int, inlier_ratio: float, correlation: float, coverage: float, area_fraction: float, quality: float, width: int, height: int}|null
     */
    private function parseBest(mixed $best, array $candidateIds): ?array
    {
        if ($best === null) {
            return null;
        }

        $id = is_array($best) && is_string($best['id'] ?? null) ? $best['id'] : null;

        if ($id === null || ! in_array($id, $candidateIds, true)) {
            throw CoverMatcherException::invalidResponse();
        }

        return $this->normalizeMatch($id, $best);
    }
}
