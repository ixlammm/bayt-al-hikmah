<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Talks to the CrowdSec local API: active decisions (bouncer key) and recent
 * alerts (machine credentials) for the admin monitoring pages.
 */
class CrowdSecClient
{
    public function url(): string
    {
        return rtrim((string) config('crowdsec.url', ''), '/');
    }

    public function enabled(): bool
    {
        return $this->url() !== '';
    }

    public function hasBouncer(): bool
    {
        return $this->enabled() && (string) config('crowdsec.bouncer_key', '') !== '';
    }

    public function hasMonitor(): bool
    {
        return $this->enabled()
            && (string) config('crowdsec.monitor_username', '') !== ''
            && (string) config('crowdsec.monitor_password', '') !== '';
    }

    /**
     * Active ban decisions as exposed to bouncers.
     *
     * @return list<array<string, mixed>>
     */
    public function decisions(): array
    {
        $key = (string) config('crowdsec.bouncer_key', '');
        if ($this->url() === '') {
            throw new RuntimeException('CrowdSec LAPI URL is not configured');
        }
        if ($key === '') {
            throw new RuntimeException('CrowdSec bouncer key is not configured');
        }

        $data = $this->getJson('/v1/decisions', ['scope' => 'ip,range', 'type' => 'ban'], [
            'x-api-key' => $key,
        ]);
        if ($data === null) {
            return [];
        }
        if (! is_array($data)) {
            throw new RuntimeException('CrowdSec returned an invalid decisions payload');
        }

        $decisions = [];
        foreach ($data as $row) {
            if (! is_array($row)) {
                continue;
            }
            $decisions[] = [
                'id' => (int) ($row['id'] ?? 0),
                'value' => (string) ($row['value'] ?? ''),
                'type' => (string) ($row['type'] ?? 'ban'),
                'scope' => (string) ($row['scope'] ?? 'Ip'),
                'origin' => (string) ($row['origin'] ?? ''),
                'scenario' => (string) ($row['scenario'] ?? ''),
                'duration' => (string) ($row['duration'] ?? ''),
                'simulated' => (bool) ($row['simulated'] ?? false),
            ];
        }

        return $decisions;
    }

    /**
     * Recent alerts with their decisions and source metadata.
     *
     * @return list<array<string, mixed>>
     */
    public function alerts(int $limit = 100): array
    {
        if (! $this->hasMonitor()) {
            throw new RuntimeException('CrowdSec monitor credentials are not configured');
        }
        $limit = max(1, min(500, $limit));

        $token = $this->token();
        $response = $this->request('/v1/alerts', ['limit' => $limit], [
            'authorization' => 'Bearer '.$token,
        ]);

        if ($response->status() === 401) {
            $token = $this->token(true);
            $response = $this->request('/v1/alerts', ['limit' => $limit], [
                'authorization' => 'Bearer '.$token,
            ]);
        }
        $response->throw();

        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException('CrowdSec returned an invalid alerts payload');
        }

        $alerts = [];
        foreach ($data as $row) {
            if (! is_array($row)) {
                continue;
            }
            $source = is_array($row['source'] ?? null) ? $row['source'] : [];
            $meta = [];
            foreach ((array) ($row['meta'] ?? []) as $item) {
                if (! is_array($item) || ! isset($item['key'])) {
                    continue;
                }
                $value = $item['value'] ?? '';
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        $value = $decoded;
                    }
                }
                if (is_array($value) && count($value) === 1) {
                    $value = $value[0];
                }
                $meta[(string) $item['key']] = $value;
            }
            $decisions = [];
            foreach ((array) ($row['decisions'] ?? []) as $decision) {
                if (! is_array($decision)) {
                    continue;
                }
                $decisions[] = [
                    'id' => (int) ($decision['id'] ?? 0),
                    'value' => (string) ($decision['value'] ?? ''),
                    'type' => (string) ($decision['type'] ?? 'ban'),
                    'scope' => (string) ($decision['scope'] ?? 'Ip'),
                    'scenario' => (string) ($decision['scenario'] ?? ''),
                    'duration' => (string) ($decision['duration'] ?? ''),
                ];
            }
            $alerts[] = [
                'id' => (int) ($row['id'] ?? 0),
                'uuid' => (string) ($row['uuid'] ?? ''),
                'createdAt' => (string) ($row['created_at'] ?? ''),
                'scenario' => (string) ($row['scenario'] ?? ''),
                'message' => (string) ($row['message'] ?? ''),
                'kind' => (string) ($row['kind'] ?? ''),
                'sourceIp' => (string) ($source['ip'] ?? $source['value'] ?? ''),
                'eventsCount' => (int) ($row['events_count'] ?? 0),
                'simulated' => (bool) ($row['simulated'] ?? false),
                'remediation' => (bool) ($row['remediation'] ?? false),
                'decisions' => $decisions,
                'meta' => $meta,
            ];
        }

        return $alerts;
    }

    /**
     * Whether an IP is covered by an active CrowdSec ban (single IP or CIDR).
     * The decision list is cached briefly so the bouncer doesn't hit LAPI per request.
     */
    public function isBlocked(string $ip): bool
    {
        if (! $this->hasBouncer()) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $cacheKey = 'crowdsec:decisions:'.sha1($this->url());
        $seconds = max(1, (int) config('crowdsec.cache_seconds', 30));
        /** @var list<array<string, mixed>> $decisions */
        $decisions = Cache::remember($cacheKey, $seconds, fn () => $this->decisions());

        foreach ($decisions as $decision) {
            if (($decision['type'] ?? 'ban') !== 'ban') {
                continue;
            }
            if ($this->matches($ip, (string) ($decision['value'] ?? ''))) {
                return true;
            }
        }

        return false;
    }

    private function matches(string $ip, string $value): bool
    {
        if ($value === '') {
            return false;
        }
        if ($ip === $value) {
            return true;
        }
        if (! str_contains($value, '/')) {
            return false;
        }

        [$subnet, $bits] = explode('/', $value, 2);
        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);
        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }

        $maxBits = strlen($ipBin) * 8;
        $prefix = (int) $bits;
        if ($prefix < 0 || $prefix > $maxBits) {
            return false;
        }
        $fullBytes = intdiv($prefix, 8);
        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
            return false;
        }
        $remaining = $prefix % 8;
        if ($remaining === 0) {
            return true;
        }
        $mask = (0xff << (8 - $remaining)) & 0xff;

        return (ord($ipBin[$fullBytes]) & $mask) === (ord($subnetBin[$fullBytes]) & $mask);
    }

    private function token(bool $fresh = false): string
    {
        $username = (string) config('crowdsec.monitor_username', '');
        $password = (string) config('crowdsec.monitor_password', '');
        if ($username === '' || $password === '') {
            throw new RuntimeException('CrowdSec monitor credentials are not configured');
        }

        $cacheKey = 'crowdsec:token:'.sha1($this->url().'|'.$username.'|'.sha1($password));
        if (! $fresh) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $response = Http::timeout((float) config('crowdsec.timeout', 2.5))
            ->acceptJson()
            ->post($this->url().'/v1/watchers/login', [
                'machine_id' => $username,
                'password' => $password,
                'scenarios' => ['manual'],
            ]);
        $response->throw();

        $data = $response->json();
        $token = is_array($data) ? ($data['token'] ?? null) : null;
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('CrowdSec login returned no token');
        }

        $ttl = 3000;
        $expire = is_array($data) ? strtotime((string) ($data['expire'] ?? '')) : false;
        if ($expire !== false) {
            $ttl = max(60, $expire - time() - 60);
        }
        Cache::put($cacheKey, $token, $ttl);

        return $token;
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, string>  $headers
     */
    private function request(string $path, array $query, array $headers): Response
    {
        return Http::withHeaders([...$headers, 'accept' => 'application/json'])
            ->timeout((float) config('crowdsec.timeout', 2.5))
            ->acceptJson()
            ->get($this->url().$path, $query);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, string>  $headers
     */
    private function getJson(string $path, array $query, array $headers): mixed
    {
        $response = $this->request($path, $query, $headers);
        $response->throw();

        return $response->json();
    }
}
