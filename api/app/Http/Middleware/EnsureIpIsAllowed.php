<?php

namespace App\Http\Middleware;

use App\Services\IpGuardClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Blocks requests that ipguard does not consider good (not from Algeria / the
 * same network, or listed as a proxy/Tor exit). Fails open by default when the
 * ipguard service is unavailable; set IPGUARD_FAIL_OPEN=false to fail closed.
 */
class EnsureIpIsAllowed
{
    public function __construct(private readonly IpGuardClient $ipguard) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->ipguard->enabled() || $this->ipguard->isExempt($request)) {
            return $next($request);
        }

        try {
            $verdict = $this->ipguard->check($request);
        } catch (Throwable $exception) {
            Log::warning('ipguard check failed: '.$exception->getMessage());

            if ((bool) config('ipguard.fail_open', true)) {
                return $next($request);
            }

            return $this->deny('IP check unavailable.', 503, []);
        }

        if (($verdict['allowed'] ?? false) === true) {
            return $next($request);
        }

        $reasons = is_array($verdict['reasons'] ?? null) ? $verdict['reasons'] : [];
        $devBypass = app()->environment('local')
            && (bool) config('ipguard.allow_blocked_in_dev', false);

        Log::info($devBypass ? 'ipguard denied request allowed in local dev' : 'ipguard denied request', [
            'path' => $request->path(),
            'ip' => $verdict['ip'] ?? $request->ip(),
            'reasons' => $reasons,
        ]);

        if ($devBypass) {
            return $next($request);
        }

        return $this->deny('Forbidden.', 403, $reasons);
    }

    /**
     * @param  array<int, string>  $reasons
     */
    private function deny(string $message, int $status, array $reasons): Response
    {
        if (request()->expectsJson() || request()->is('api/*')) {
            return response()->json([
                'message' => $message,
                'allowed' => false,
                'reasons' => $reasons,
            ], $status);
        }

        return response($message, $status, ['content-type' => 'text/plain; charset=UTF-8']);
    }
}
