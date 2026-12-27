<?php

namespace App\Http\Middleware;

use App\Support\Firebase\IdTokenVerifier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Authenticates a storefront request with a Firebase ID token and puts the
 * verified uid and email on the request for the endpoint to use.
 */
class VerifyFirebaseToken
{
    public function __construct(private readonly IdTokenVerifier $verifier) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->isTrustedServerRequest($request)) {
            $uid = trim((string) $request->header('X-Bayt-Al-Hikmah-Uid'));

            if ($uid === '') {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            $email = trim((string) $request->header('X-Bayt-Al-Hikmah-Email'));

            $request->attributes->set('firebase_uid', $uid);
            $request->attributes->set('firebase_email', $email !== '' ? $email : null);

            return $next($request);
        }

        $token = $request->bearerToken();
        if (! is_string($token) || $token === '') {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        try {
            $claims = $this->verifier->verify($token);
        } catch (Throwable) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $request->attributes->set('firebase_uid', (string) $claims['sub']);
        $request->attributes->set('firebase_email', is_string($claims['email'] ?? null) ? $claims['email'] : null);

        return $next($request);
    }

    /**
     * The SvelteKit server has already verified the Firebase session and signs
     * its server-side reads with a shared secret.
     */
    private function isTrustedServerRequest(Request $request): bool
    {
        $secret = (string) config('firebase.internal_secret');
        $provided = $request->header('X-Bayt-Al-Hikmah-Internal-Secret');

        return $secret !== ''
            && is_string($provided)
            && $provided !== ''
            && hash_equals($secret, $provided);
    }
}
