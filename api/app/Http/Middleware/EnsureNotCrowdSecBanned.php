<?php

namespace App\Http\Middleware;

use App\Services\CrowdSecClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Blocks CrowdSec-banned IPs across the Laravel app/API. The decision list is
 * cached briefly; if the LAPI is unreachable the request fails open.
 */
class EnsureNotCrowdSecBanned
{
    public function __construct(private readonly CrowdSecClient $crowdsec) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->crowdsec->hasBouncer()) {
            return $next($request);
        }

        $ip = $this->clientIp($request);
        if ($ip === null) {
            return $next($request);
        }

        try {
            $blocked = $this->crowdsec->isBlocked($ip);
        } catch (Throwable $exception) {
            Log::debug('crowdsec bouncer check failed: '.$exception->getMessage());

            return $next($request);
        }

        if (! $blocked) {
            return $next($request);
        }

        Log::info('crowdsec blocked request', [
            'ip' => $ip,
            'path' => $request->path(),
        ]);

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response('Forbidden.', 403, ['content-type' => 'text/plain; charset=UTF-8']);
    }

    private function clientIp(Request $request): ?string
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

        $ip = $request->ip();

        return is_string($ip) && $ip !== '' ? $ip : null;
    }
}
