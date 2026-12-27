<?php

namespace App\Services;

use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Forwards requests to the CrowdSec AppSec component following the bouncer
 * protocol: WAF rules plus bot detection (proof-of-work + device fingerprint
 * challenge). Internal challenge paths are relayed to AppSec, never to routes.
 */
class AppSecClient
{
    public const INTERNAL_PREFIX = '/crowdsec-internal/challenge/';

    public function url(): string
    {
        return rtrim((string) config('crowdsec.appsec_url', ''), '/');
    }

    public function apiKey(): string
    {
        return (string) config('crowdsec.bouncer_key', '');
    }

    public function configured(): bool
    {
        return $this->url() !== '' && $this->apiKey() !== '';
    }

    public function isInternalPath(string $path): bool
    {
        return str_starts_with($path, self::INTERNAL_PREFIX);
    }

    /**
     * @return array{action: string, response: Response|null}
     */
    public function evaluate(Request $request, string $clientIp): array
    {
        if (! $this->configured()) {
            return ['action' => 'allow', 'response' => null];
        }

        $base = $this->url();
        $pathInfo = $request->getPathInfo();
        $internal = $this->isInternalPath($pathInfo);
        $target = $internal ? $base.$request->getRequestUri() : $base.'/';
        $method = strtoupper($request->getMethod());
        $hasBodyMethod = ! in_array($method, ['GET', 'HEAD', 'OPTIONS'], true);
        $maxBody = max(0, (int) config('crowdsec.appsec_max_body_bytes', 1048576));

        $body = '';
        if ($hasBodyMethod) {
            $declared = (int) $request->headers->get('Content-Length', '0');
            if ($internal || $declared === 0 || $declared <= $maxBody) {
                $content = $request->getContent();
                if ($internal || strlen($content) <= $maxBody) {
                    $body = $content;
                }
            }
        }

        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $lower = strtolower($name);
            if (
                in_array($lower, ['host', 'content-length', 'connection', 'transfer-encoding', 'accept-encoding'], true)
                || str_starts_with($lower, 'x-crowdsec-appsec-')
            ) {
                continue;
            }
            $separator = $lower === 'cookie' ? '; ' : ', ';
            $headers[$name] = implode($separator, array_map(fn ($value) => (string) $value, $values));
        }

        $headers['X-Crowdsec-Appsec-Ip'] = $clientIp;
        $headers['X-Crowdsec-Appsec-Uri'] = $request->getRequestUri();
        $headers['X-Crowdsec-Appsec-Host'] = $request->headers->get('Host') ?: $request->getHost();
        $headers['X-Crowdsec-Appsec-Verb'] = $method;
        $headers['X-Crowdsec-Appsec-Api-Key'] = $this->apiKey();
        $headers['X-Crowdsec-Appsec-User-Agent'] = (string) ($request->userAgent() ?? '');
        $headers['X-Crowdsec-Appsec-Http-Version'] = '11';

        try {
            $pending = Http::withHeaders($headers)
                ->timeout((float) config('crowdsec.appsec_timeout', 2.5))
                ->acceptJson();
            $forwardMethod = $hasBodyMethod ? 'POST' : 'GET';
            if ($hasBodyMethod && $body !== '') {
                $contentType = $request->headers->get('Content-Type') ?: 'application/octet-stream';
                $pending = $pending->withBody($body, $contentType);
            }
            /** @var ClientResponse $response */
            $response = $pending->send($forwardMethod, $target);
        } catch (Throwable $exception) {
            Log::debug('CrowdSec AppSec request failed: '.$exception->getMessage());

            return $this->failure($request, $internal);
        }

        if ($response->status() === 200) {
            return ['action' => 'allow', 'response' => null];
        }

        if ($response->status() === 403) {
            $data = $response->json();
            if (is_array($data) && ($data['action'] ?? null) === 'challenge') {
                $relayed = $this->challengeResponse($data);
                if ($relayed !== null) {
                    return ['action' => 'challenge', 'response' => $relayed];
                }
            }

            return [
                'action' => 'block',
                'response' => $internal ? $this->notFound() : $this->deny($request),
            ];
        }

        Log::debug('CrowdSec AppSec returned HTTP '.$response->status());

        return $this->failure($request, $internal);
    }

    /**
     * @param  array<string, mixed>  $envelope
     */
    private function challengeResponse(array $envelope): ?Response
    {
        $body = is_string($envelope['user_body_content'] ?? null) ? $envelope['user_body_content'] : '';
        if ($body === '') {
            return null;
        }

        $rawStatus = (int) ($envelope['http_status'] ?? 200);
        $status = $rawStatus >= 100 && $rawStatus <= 599 ? $rawStatus : 200;
        $response = response($body, $status);

        $cookies = [];
        if (is_array($envelope['user_headers'] ?? null)) {
            foreach ($envelope['user_headers'] as $name => $rawValues) {
                if (! is_string($name) || $name === '') {
                    continue;
                }
                $values = is_array($rawValues) ? $rawValues : [$rawValues];
                $values = array_values(array_filter(array_map(
                    fn ($value) => is_string($value) ? $value : null,
                    $values,
                ), fn ($value) => $value !== null));
                if ($values === []) {
                    continue;
                }
                if (strtolower($name) === 'set-cookie') {
                    foreach ($values as $cookie) {
                        $cookies[] = $cookie;
                    }
                    continue;
                }
                $response->headers->set($name, count($values) === 1 ? $values[0] : $values);
            }
        }

        if (is_array($envelope['user_cookies'] ?? null)) {
            foreach ($envelope['user_cookies'] as $cookie) {
                if (is_string($cookie) && $cookie !== '') {
                    $cookies[] = $cookie;
                }
            }
        }
        if ($cookies !== []) {
            $response->headers->set('Set-Cookie', $cookies);
        }

        return $response;
    }

    private function failure(Request $request, bool $internal): array
    {
        if ((bool) config('crowdsec.appsec_fail_open', true)) {
            return ['action' => 'error', 'response' => null];
        }

        return [
            'action' => 'error',
            'response' => $internal ? $this->notFound() : $this->deny($request),
        ];
    }

    private function deny(Request $request): Response
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response('Forbidden.', 403, ['content-type' => 'text/plain; charset=UTF-8']);
    }

    private function notFound(): Response
    {
        return response('Not Found', 404, ['content-type' => 'text/plain; charset=UTF-8']);
    }
}
