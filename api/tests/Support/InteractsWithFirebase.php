<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Http;

/**
 * Mints a signed Firebase ID token and stubs Google's certificate endpoint
 * for tests that call the `firebase` middleware.
 */
trait InteractsWithFirebase
{
    private string $firebasePrivateKey = '';

    private string $firebaseCertificate = '';

    protected function bootFirebase(): void
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($key, 'Could not create a test private key.');

        openssl_pkey_export($key, $this->firebasePrivateKey);

        $csr = openssl_csr_new(['commonName' => 'bayt-al-hikmah.test'], $key, ['digest_alg' => 'sha256']);
        $certificate = openssl_csr_sign($csr, null, $key, 1, ['digest_alg' => 'sha256']);
        openssl_x509_export($certificate, $this->firebaseCertificate);

        Http::fake([
            'https://www.googleapis.com/robot/v1/metadata/x509/*' => Http::response([
                'test-key' => $this->firebaseCertificate,
            ]),
        ]);
    }

    /** @param array<string, mixed> $overrides */
    protected function firebaseToken(array $overrides = []): string
    {
        $now = time();

        $claims = array_merge([
            'iss' => 'https://securetoken.google.com/ta3alam-dz',
            'aud' => 'ta3alam-dz',
            'sub' => 'firebase-uid-1',
            'email' => 'seller@example.com',
            'iat' => $now - 60,
            'exp' => $now + 3600,
        ], $overrides);

        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'kid' => 'test-key', 'typ' => 'JWT']));
        $payload = $this->base64Url(json_encode($claims));

        $signature = '';
        openssl_sign($header.'.'.$payload, $signature, $this->firebasePrivateKey, OPENSSL_ALGO_SHA256);

        return $header.'.'.$payload.'.'.$this->base64Url($signature);
    }

    /** @return array<string, string> */
    protected function firebaseHeaders(?string $token = null): array
    {
        return ['Authorization' => 'Bearer '.($token ?? $this->firebaseToken())];
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
