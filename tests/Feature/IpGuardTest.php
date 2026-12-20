<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IpGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ipguard.url' => 'http://ipguard.test',
            'ipguard.enabled' => true,
            'ipguard.fail_open' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function deniedVerdict(): array
    {
        return [
            'allowed' => false,
            'ip' => '8.8.8.8',
            'reasons' => ['deny:country_not_allowed:US'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function allowedVerdict(): array
    {
        return [
            'allowed' => true,
            'ip' => '105.100.94.11',
            'reasons' => ['allow:country:DZ'],
        ];
    }

    public function test_ip_check_endpoint_returns_the_verdict_and_forwards_cloudflare_headers(): void
    {
        Http::fake(['http://ipguard.test/v1/check*' => Http::response($this->allowedVerdict())]);

        $response = $this->withHeaders([
            'CF-Connecting-IP' => '105.100.94.11',
            'CF-IPCountry' => 'DZ',
        ])->getJson('/api/ip-check');

        $response->assertOk()
            ->assertJsonPath('allowed', true)
            ->assertJsonPath('ip', '105.100.94.11');

        Http::assertSent(function (ClientRequest $request) {
            return str_starts_with($request->url(), 'http://ipguard.test/v1/check')
                && $request->hasHeader('CF-Connecting-IP', '105.100.94.11')
                && $request->hasHeader('CF-IPCountry', 'DZ')
                && $request->hasHeader('X-Client-IP', '127.0.0.1');
        });
    }

    public function test_ip_check_endpoint_passes_diagnostic_overrides(): void
    {
        Http::fake(['http://ipguard.test/v1/check*' => Http::response($this->deniedVerdict())]);

        $this->getJson('/api/ip-check?ip=8.8.8.8&country=US')->assertOk()->assertJsonPath('allowed', false);

        Http::assertSent(fn (ClientRequest $request) => str_contains($request->url(), 'ip=8.8.8.8')
            && str_contains($request->url(), 'country=US'));
    }

    public function test_the_diagnostic_endpoint_is_exempt_from_blocking(): void
    {
        Http::fake(['http://ipguard.test/v1/check*' => Http::response($this->deniedVerdict())]);

        $this->withHeaders(['CF-Connecting-IP' => '8.8.8.8', 'CF-IPCountry' => 'US'])
            ->getJson('/api/ip-check')
            ->assertOk()
            ->assertJsonPath('allowed', false);
    }

    public function test_public_reads_remain_open_to_blocked_ips_without_calling_ipguard(): void
    {
        Http::fake(['http://ipguard.test/*' => Http::response($this->deniedVerdict())]);

        $this->withHeaders(['CF-Connecting-IP' => '8.8.8.8', 'CF-IPCountry' => 'US'])
            ->getJson('/api/site')
            ->assertOk();

        Http::assertNothingSent();
    }

    public function test_seller_registration_is_blocked_for_denied_ips_before_auth(): void
    {
        Http::fake(['http://ipguard.test/v1/check*' => Http::response($this->deniedVerdict())]);

        $this->withHeaders(['CF-Connecting-IP' => '8.8.8.8', 'CF-IPCountry' => 'US'])
            ->postJson('/api/store', ['name' => 'Store'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Forbidden.')
            ->assertJsonPath('allowed', false)
            ->assertJsonPath('reasons.0', 'deny:country_not_allowed:US');
    }

    public function test_seller_registration_passes_ipguard_for_allowed_ips_then_hits_firebase_auth(): void
    {
        Http::fake(['http://ipguard.test/v1/check*' => Http::response($this->allowedVerdict())]);

        $this->withHeaders(['CF-Connecting-IP' => '105.100.94.11', 'CF-IPCountry' => 'DZ'])
            ->postJson('/api/store', ['name' => 'Store'])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');

        Http::assertSent(fn (ClientRequest $request) => str_contains($request->url(), '/v1/check')
            && $request->hasHeader('CF-IPCountry', 'DZ'));
    }

    public function test_admin_pages_are_blocked_for_denied_ips(): void
    {
        Http::fake(['http://ipguard.test/v1/check*' => Http::response($this->deniedVerdict())]);

        $this->withHeaders(['CF-Connecting-IP' => '8.8.8.8', 'CF-IPCountry' => 'US'])
            ->get('/admin/login')
            ->assertForbidden()
            ->assertSee('Forbidden.');
    }

    public function test_admin_pages_are_allowed_for_good_ips(): void
    {
        Http::fake(['http://ipguard.test/v1/check*' => Http::response($this->allowedVerdict())]);

        $this->withHeaders(['CF-Connecting-IP' => '105.100.94.11', 'CF-IPCountry' => 'DZ'])
            ->get('/admin/login')
            ->assertOk()
            ->assertSee('Sign in');
    }

    public function test_local_dev_allows_blocked_ips_while_dashboard_still_shows_denied(): void
    {
        $this->app['env'] = 'local';
        config(['ipguard.allow_blocked_in_dev' => true]);

        Http::fake([
            'http://ipguard.test/v1/stats' => Http::response([
                'ok' => true,
                'stats' => [
                    'badIps' => ['active' => 0, 'total' => 0],
                    'torSeen' => 0,
                    'proxyUsageToday' => ['bytes' => 0],
                    'proxyDailyLimit' => ['limitBytes' => 0],
                ],
            ]),
            'http://ipguard.test/v1/check*' => Http::response($this->deniedVerdict()),
        ]);

        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->withHeaders(['CF-Connecting-IP' => '8.8.8.8', 'CF-IPCountry' => 'US'])
            ->get('/admin/advanced')
            ->assertOk()
            ->assertSee('Current connection')
            ->assertSee('8.8.8.8')
            ->assertSee('Denied')
            ->assertSee('deny:country_not_allowed:US');
    }

    public function test_local_dev_bypass_can_be_disabled_and_is_ignored_outside_local(): void
    {
        Http::fake(['http://ipguard.test/v1/check*' => Http::response($this->deniedVerdict())]);

        config(['ipguard.allow_blocked_in_dev' => true]);
        $this->withHeaders(['CF-Connecting-IP' => '8.8.8.8', 'CF-IPCountry' => 'US'])
            ->get('/admin/login')
            ->assertForbidden();

        $this->app['env'] = 'local';
        config(['ipguard.allow_blocked_in_dev' => false]);
        $this->withHeaders(['CF-Connecting-IP' => '8.8.8.8', 'CF-IPCountry' => 'US'])
            ->get('/admin/login')
            ->assertForbidden();

        config(['ipguard.allow_blocked_in_dev' => true]);
        $this->withHeaders(['CF-Connecting-IP' => '8.8.8.8', 'CF-IPCountry' => 'US'])
            ->get('/admin/login')
            ->assertOk();
    }

    public function test_outage_fails_open_by_default(): void
    {
        Http::fake(['http://ipguard.test/*' => Http::response('down', 500)]);

        // Registration passes through the failed guard and reaches Firebase auth.
        $this->postJson('/api/store', ['name' => 'Store'])->assertUnauthorized();
        // Admin login renders normally.
        $this->get('/admin/login')->assertOk();
    }

    public function test_outage_can_fail_closed(): void
    {
        config(['ipguard.fail_open' => false]);
        Http::fake(['http://ipguard.test/*' => Http::response('down', 500)]);

        $this->postJson('/api/store', ['name' => 'Store'])
            ->assertStatus(503)
            ->assertJsonPath('allowed', false);

        $this->get('/admin/login')->assertStatus(503);
    }

    public function test_disabled_guard_skips_ipguard(): void
    {
        config(['ipguard.enabled' => false]);
        Http::fake();

        $this->postJson('/api/store', ['name' => 'Store'])->assertUnauthorized();
        $this->get('/admin/login')->assertOk();
        Http::assertNothingSent();
    }
}
