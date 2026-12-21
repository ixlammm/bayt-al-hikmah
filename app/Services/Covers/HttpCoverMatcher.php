<?php

namespace App\Services\Covers;

use App\Exceptions\CoverMatcherException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Client for the internal OpenCV cover matcher (covers/). Images are sent as
 * base64 JSON to the service; the service returns the strongest candidate
 * whose cover was found inside the Telegram photo.
 */
class HttpCoverMatcher implements CoverMatcher
{
    public function bestMatch(string $photo, array $candidates): ?array
    {
        $candidates = array_values(array_filter(
            $candidates,
            fn ($candidate) => is_array($candidate)
                && is_string($candidate['id'] ?? null)
                && $candidate['id'] !== ''
                && is_string($candidate['image'] ?? null)
                && $candidate['image'] !== '',
        ));

        if ($candidates === [] || $photo === '') {
            return null;
        }

        $url = rtrim((string) config('covers.matcher_url'), '/');
        $token = (string) config('covers.matcher_token');

        if ($url === '' || $token === '') {
            throw CoverMatcherException::unavailable();
        }

        $payload = [
            'photo' => base64_encode($photo),
            'candidates' => array_map(fn (array $candidate) => [
                'id' => (string) $candidate['id'],
                'image' => base64_encode((string) $candidate['image']),
            ], $candidates),
        ];

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout((int) config('covers.matcher_timeout', 60))
                ->post($url.'/match', $payload);
        } catch (ConnectionException) {
            throw CoverMatcherException::unavailable();
        }

        if (! $response->successful()) {
            throw CoverMatcherException::unavailable();
        }

        $body = $response->json();

        if (! is_array($body) || ! array_key_exists('best', $body)) {
            throw CoverMatcherException::invalidResponse();
        }

        $best = $body['best'];

        if ($best === null) {
            return null;
        }

        $id = is_array($best) && is_string($best['id'] ?? null) ? $best['id'] : null;

        if ($id === null || ! in_array($id, array_column($candidates, 'id'), true)) {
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
