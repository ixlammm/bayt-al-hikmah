<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Talks to the ipguard service (see ipguard/). Cloudflare's CF-Connecting-IP
 * and CF-IPCountry headers are forwarded verbatim; X-Client-IP is the fallback
 * used when the app is called directly on localhost without Cloudflare.
 */
class IpGuardClient
{
    public function enabled(): bool
    {
        return (bool) config('ipguard.enabled', true) && $this->url() !== '';
    }

    public function url(): string
    {
        return rtrim((string) config('ipguard.url', ''), '/');
    }

    /**
     * @return array<string, mixed>
     */
    public function check(Request $request, ?string $ip = null, ?string $country = null): array
    {
        $headers = ['accept' => 'application/json'];

        foreach (['CF-Connecting-IP', 'CF-IPCountry'] as $name) {
            $value = $request->header($name);
            if (is_string($value) && trim($value) !== '') {
                $headers[$name] = trim($value);
            }
        }

        $clientIp = $request->ip();
        if (is_string($clientIp) && $clientIp !== '') {
            $headers['X-Client-IP'] = $clientIp;
        }

        $query = array_filter(
            ['ip' => $ip, 'country' => $country],
            fn (?string $value) => $value !== null && $value !== '',
        );

        /** @var Response $response */
        $response = Http::withHeaders($headers)
            ->timeout((float) config('ipguard.timeout', 2.5))
            ->acceptJson()
            ->get($this->url().'/v1/check', $query);

        $response->throw();

        $data = $response->json();
        if (! is_array($data) || ! array_key_exists('allowed', $data)) {
            throw new RuntimeException('ipguard returned an invalid payload');
        }

        return $data;
    }

    public function isExempt(Request $request): bool
    {
        $patterns = (array) config('ipguard.exempt', []);

        return $patterns !== [] && $request->is(...$patterns);
    }
}
