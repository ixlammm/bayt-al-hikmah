<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\IpGuardClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Diagnostic endpoint: returns ipguard's verdict for the calling request,
 * forwarding Cloudflare's CF-Connecting-IP and CF-IPCountry headers.
 */
class IpCheckController extends Controller
{
    public function __construct(private readonly IpGuardClient $ipguard) {}

    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->ipguard->enabled()) {
            return response()->json(['error' => 'ipguard_not_configured'], 503);
        }

        $ip = $request->query('ip');
        $country = $request->query('country');

        try {
            $verdict = $this->ipguard->check(
                $request,
                is_string($ip) ? $ip : null,
                is_string($country) ? $country : null,
            );
        } catch (Throwable $exception) {
            return response()->json([
                'error' => 'ipguard_unavailable',
                'message' => $exception->getMessage(),
            ], 502);
        }

        return response()->json($verdict);
    }
}
