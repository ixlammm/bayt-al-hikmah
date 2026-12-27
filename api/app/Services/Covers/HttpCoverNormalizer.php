<?php

namespace App\Services\Covers;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Client for the covers/ OpenCV service's brightness normalization endpoint.
 * Unavailable or invalid images return null so imports keep the original
 * cover instead of failing.
 */
class HttpCoverNormalizer implements CoverNormalizer
{
    public function normalize(string $image): ?array
    {
        return $this->normalizeMany(['single' => $image])['single'] ?? null;
    }

    public function normalizeMany(array $images): array
    {
        if (! config('covers.normalizer_enabled', false)) {
            return [];
        }

        $payloads = [];

        foreach ($images as $key => $image) {
            if (! is_string($image) || $image === '' || @getimagesizefromstring($image) === false) {
                continue;
            }

            $payloads[$key] = [
                'image' => base64_encode($image),
                'reconstruct_palette' => (bool) config('covers.reconstructor_enabled', false),
            ];
        }

        if ($payloads === []) {
            return [];
        }

        $url = rtrim((string) config('covers.normalizer_url'), '/');
        $token = (string) config('covers.normalizer_token');

        if ($url === '' || $token === '') {
            return [];
        }

        $results = [];
        $concurrency = max(1, (int) config('covers.normalizer_concurrency', 4));

        foreach (array_chunk($payloads, $concurrency, true) as $chunk) {
            $poolKeys = [];
            $index = 0;

            foreach (array_keys($chunk) as $key) {
                $poolKeys[$key] = 'n'.$index++;
            }

            try {
                $responses = Http::pool(
                    function (Pool $pool) use ($chunk, $poolKeys, $url, $token) {
                        foreach ($chunk as $key => $payload) {
                            $pool->as($poolKeys[$key])
                                ->withToken($token)
                                ->acceptJson()
                                ->timeout((int) config('covers.normalizer_timeout', 30))
                                ->post($url.'/normalize', $payload);
                        }
                    },
                    count($chunk),
                );
            } catch (Throwable) {
                continue;
            }

            foreach (array_keys($chunk) as $key) {
                $response = $responses[$poolKeys[$key]] ?? null;

                if (! $response instanceof Response || ! $response->successful()) {
                    continue;
                }

                $body = $response->json();

                if (! is_array($body)) {
                    continue;
                }

                $encoded = $body['image'] ?? null;
                $extension = strtolower((string) ($body['extension'] ?? ''));
                $extension = $extension === 'jpeg' ? 'jpg' : $extension;

                if (! is_string($encoded)
                    || $encoded === ''
                    || ! in_array($extension, ['jpg', 'png', 'webp'], true)) {
                    continue;
                }

                $bytes = base64_decode($encoded, true);

                if (! is_string($bytes)
                    || $bytes === ''
                    || @getimagesizefromstring($bytes) === false) {
                    continue;
                }

                $results[$key] = ['bytes' => $bytes, 'extension' => $extension];
            }
        }

        $ordered = [];

        foreach (array_keys($images) as $key) {
            if (isset($results[$key])) {
                $ordered[$key] = $results[$key];
            }
        }

        return $ordered;
    }
}
