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

            $photo = is_string($request['photo'] ?? null) ? $request['photo'] : '';
            $candidates = $this->cleanCandidates($request['candidates'] ?? []);

            $entries[] = [
                'key' => $key,
                'photo' => $photo,
                'candidates' => $candidates,
            ];
        }

        if ($entries === []) {
            return [];
        }

        $payloads = [];

        foreach ($entries as $index => $entry) {
            if ($entry['photo'] === '' || $entry['candidates'] === []) {
                continue;
            }

            $payloads['r'.$index] = [
                'photo' => base64_encode($entry['photo']),
                'candidates' => array_map(fn (array $candidate) => [
                    'id' => (string) $candidate['id'],
                    'image' => base64_encode((string) $candidate['image']),
                ], $entry['candidates']),
            ];
        }

        $responses = [];

        if ($payloads !== []) {
            try {
                $responses = Http::pool(
                    function (Pool $pool) use ($payloads, $url, $token) {
                        foreach ($payloads as $key => $payload) {
                            $pool->as($key)
                                ->withToken($token)
                                ->acceptJson()
                                ->timeout((int) config('covers.matcher_timeout', 60))
                                ->post($url.'/match', $payload);
                        }
                    },
                    max(1, (int) config('covers.matcher_concurrency', 4)),
                );
            } catch (Throwable) {
                throw CoverMatcherException::unavailable();
            }
        }

        $results = [];

        foreach ($entries as $index => $entry) {
            $key = 'r'.$index;

            if (! array_key_exists($key, $payloads)) {
                $results[$entry['key']] = null;

                continue;
            }

            $response = $responses[$key] ?? null;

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

            $results[$entry['key']] = $this->parseBest(
                $body['best'],
                array_column($entry['candidates'], 'id'),
            );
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
     * @return array{id: string, score: float, inliers: int, good_matches: int, inlier_ratio: float, correlation: float, coverage: float, area_fraction: float}|null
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

        return [
            'id' => $id,
            'score' => (float) ($best['score'] ?? 0),
            'inliers' => (int) ($best['inliers'] ?? 0),
            'good_matches' => (int) ($best['good_matches'] ?? 0),
            'inlier_ratio' => (float) ($best['inlier_ratio'] ?? 0),
            'correlation' => (float) ($best['correlation'] ?? 0),
            'coverage' => (float) ($best['coverage'] ?? 0),
            'area_fraction' => (float) ($best['area_fraction'] ?? 0),
        ];
    }
}
