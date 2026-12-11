<?php

namespace Tests\Feature;

use App\Models\Library;
use App\Support\Firebase\IdTokenVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StoreApiTest extends TestCase
{
    use RefreshDatabase;

    private string $privateKey = '';

    private string $certificate = '';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($key, 'Could not create a test private key.');

        openssl_pkey_export($key, $this->privateKey);

        $csr = openssl_csr_new(['commonName' => 'kitabok.test'], $key, ['digest_alg' => 'sha256']);
        $certificate = openssl_csr_sign($csr, null, $key, 1, ['digest_alg' => 'sha256']);
        openssl_x509_export($certificate, $this->certificate);

        Http::fake([
            'https://www.googleapis.com/robot/v1/metadata/x509/*' => Http::response([
                'test-key' => $this->certificate,
            ]),
        ]);
    }

    public function test_a_guest_cannot_read_or_create_a_store(): void
    {
        $this->getJson('/api/store')->assertUnauthorized();
        $this->postJson('/api/store', $this->storePayload())->assertUnauthorized();
    }

    public function test_the_verifier_accepts_a_signed_token(): void
    {
        $claims = app(IdTokenVerifier::class)->verify($this->token());

        $this->assertSame('firebase-uid-1', $claims['sub']);
        $this->assertSame('seller@example.com', $claims['email']);
    }

    public function test_a_seller_registers_a_store_and_reads_it_back(): void
    {
        $token = $this->token();

        $this->postJson('/api/store', $this->storePayload(), $this->headers($token))
            ->assertCreated()
            ->assertJsonPath('store.name', 'مكتبة الأفق')
            ->assertJsonPath('store.owner_name', 'أحمد بن سالم')
            ->assertJsonPath('store.city', 'الجزائر')
            ->assertJsonPath('store.email', 'seller@example.com')
            ->assertJsonPath('store.slug', 'mktb-alafk')
            ->assertJsonPath('store.points_balance', 500);

        $this->assertDatabaseHas('libraries', [
            'firebase_uid' => 'firebase-uid-1',
            'name' => 'مكتبة الأفق',
            'owner_name' => 'أحمد بن سالم',
            'physical_location' => 'الجزائر',
            'phone' => '0550123456',
            'show_contact_details' => true,
        ]);

        $this->getJson('/api/store', $this->headers($token))
            ->assertOk()
            ->assertJsonPath('store.name', 'مكتبة الأفق')
            ->assertJsonPath('store.description', 'كتب إسلامية وطبعات محققة.');
    }

    public function test_an_account_can_only_have_one_store(): void
    {
        Library::factory()->create(['firebase_uid' => 'firebase-uid-1']);

        $this->postJson('/api/store', $this->storePayload(), $this->headers($this->token()))
            ->assertStatus(409);
    }

    public function test_store_fields_are_required(): void
    {
        $this->postJson('/api/store', [], $this->headers($this->token()))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'owner_name', 'phone', 'city']);
    }

    public function test_expired_or_forged_tokens_are_rejected(): void
    {
        $expired = $this->token(['exp' => time() - 10]);
        $this->getJson('/api/store', $this->headers($expired))->assertUnauthorized();

        $forged = $this->token();
        $forged = substr($forged, 0, -4).'AAAA';
        $this->getJson('/api/store', $this->headers($forged))->assertUnauthorized();
    }

    /** @return array<string, string> */
    private function storePayload(): array
    {
        return [
            'name' => 'مكتبة الأفق',
            'owner_name' => 'أحمد بن سالم',
            'phone' => '0550123456',
            'city' => 'الجزائر',
            'description' => 'كتب إسلامية وطبعات محققة.',
        ];
    }

    /** @return array<string, string> */
    private function headers(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    /** @param array<string, mixed> $overrides */
    private function token(array $overrides = []): string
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
        openssl_sign($header.'.'.$payload, $signature, $this->privateKey, OPENSSL_ALGO_SHA256);

        return $header.'.'.$payload.'.'.$this->base64Url($signature);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
