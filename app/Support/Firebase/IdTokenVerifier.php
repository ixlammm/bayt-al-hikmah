<?php

namespace App\Support\Firebase;

use App\Exceptions\InvalidFirebaseToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Verifies a Firebase Authentication ID token without a service account.
 *
 * Firebase signs ID tokens with RS256 keys published as X.509 certificates.
 * We check the signature against the certificate for the token's `kid`, then
 * check the issuer, audience, subject and lifetime for this project.
 */
class IdTokenVerifier
{
    /** @return array<string, mixed> the verified token claims */
    public function verify(string $token): array
    {
        $segments = explode('.', $token);
        if (count($segments) !== 3) {
            throw InvalidFirebaseToken::because('expected three segments');
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $segments;

        $header = $this->json($this->decode($encodedHeader));
        $claims = $this->json($this->decode($encodedPayload));
        $signature = $this->decode($encodedSignature);

        if (($header['alg'] ?? null) !== 'RS256') {
            throw InvalidFirebaseToken::because('unsupported algorithm');
        }

        $kid = $header['kid'] ?? null;
        if (! is_string($kid) || $kid === '') {
            throw InvalidFirebaseToken::because('missing key id');
        }

        $certificates = $this->certificates();
        if (! isset($certificates[$kid])) {
            $certificates = $this->certificates(fresh: true);
        }

        $certificate = $certificates[$kid] ?? null;
        if (! is_string($certificate)) {
            throw InvalidFirebaseToken::because('unknown key id');
        }

        $publicKey = openssl_pkey_get_public($certificate);
        if ($publicKey === false) {
            throw InvalidFirebaseToken::because('unusable certificate');
        }

        $verified = openssl_verify(
            $encodedHeader.'.'.$encodedPayload,
            $signature,
            $publicKey,
            OPENSSL_ALGO_SHA256
        );

        if ($verified !== 1) {
            throw InvalidFirebaseToken::because('bad signature');
        }

        $this->checkClaims($claims);

        return $claims;
    }

    /** @param array<string, mixed> $claims */
    private function checkClaims(array $claims): void
    {
        $projectId = (string) config('firebase.project_id');

        if (($claims['aud'] ?? null) !== $projectId) {
            throw InvalidFirebaseToken::because('wrong audience');
        }

        if (($claims['iss'] ?? null) !== "https://securetoken.google.com/{$projectId}") {
            throw InvalidFirebaseToken::because('wrong issuer');
        }

        $subject = $claims['sub'] ?? null;
        if (! is_string($subject) || $subject === '') {
            throw InvalidFirebaseToken::because('missing subject');
        }

        $now = time();
        if (! isset($claims['exp']) || ! is_int($claims['exp']) || $claims['exp'] < $now) {
            throw InvalidFirebaseToken::because('expired');
        }

        if (! isset($claims['iat']) || ! is_int($claims['iat']) || $claims['iat'] > $now + 60) {
            throw InvalidFirebaseToken::because('issued in the future');
        }
    }

    /** @return array<string, string> */
    private function certificates(bool $fresh = false): array
    {
        $key = 'firebase:id-token-certificates';

        if ($fresh) {
            Cache::forget($key);
        }

        $certificates = Cache::remember(
            $key,
            (int) config('firebase.certificates_ttl', 3600),
            function (): array {
                try {
                    $response = Http::timeout(5)
                        ->acceptJson()
                        ->get((string) config('firebase.certificates_url'))
                        ->throw();
                } catch (Throwable $exception) {
                    throw InvalidFirebaseToken::because('certificates unavailable: '.$exception->getMessage());
                }

                $certificates = $response->json();
                if (! is_array($certificates) || $certificates === []) {
                    throw InvalidFirebaseToken::because('certificates response was empty');
                }

                return $certificates;
            }
        );

        return $certificates;
    }

    /** @return array<string, mixed> */
    private function json(string $value): array
    {
        try {
            $decoded = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw InvalidFirebaseToken::because('malformed JSON');
        }

        if (! is_array($decoded)) {
            throw InvalidFirebaseToken::because('malformed JSON');
        }

        return $decoded;
    }

    private function decode(string $value): string
    {
        $remainder = strlen($value) % 4;
        if ($remainder !== 0) {
            $value .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        if ($decoded === false) {
            throw InvalidFirebaseToken::because('malformed segment');
        }

        return $decoded;
    }
}
