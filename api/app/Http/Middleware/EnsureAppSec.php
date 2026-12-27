<?php

namespace App\Http\Middleware;

use App\Services\AppSecClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends every Laravel request through CrowdSec AppSec (WAF + bot challenge).
 * Challenge responses and internal challenge endpoints are relayed directly.
 */
class EnsureAppSec
{
    public function __construct(private readonly AppSecClient $appsec) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->appsec->configured()) {
            return $next($request);
        }

        $ip = $this->clientIp($request);
        $decision = $this->appsec->evaluate($request, $ip);

        if ($decision['response'] !== null) {
            if ($decision['action'] === 'block') {
                Log::info('crowdsec appsec blocked request', [
                    'ip' => $ip,
                    'path' => $request->path(),
                ]);
            }

            return $decision['response'];
        }

        return $next($request);
    }

    private function clientIp(Request $request): string
    {
        foreach (['CF-Connecting-IP', 'X-Client-IP', 'X-Real-IP'] as $header) {
            $value = $request->header($header);
            if (is_string($value) && filter_var(trim($value), FILTER_VALIDATE_IP) !== false) {
                return trim($value);
            }
        }

        $forwarded = $request->header('X-Forwarded-For');
        if (is_string($forwarded)) {
            $first = trim(explode(',', $forwarded)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                return $first;
            }
        }

        return (string) ($request->ip() ?: '0.0.0.0');
    }
}
