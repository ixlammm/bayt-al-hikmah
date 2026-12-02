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
}
