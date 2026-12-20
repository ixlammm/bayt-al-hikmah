<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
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

    public function test_ip_check_endpoint_returns_the_verdict_and_forwards_cloudflare_headers(): void
    {
        Http::fake([
            'http://ipguard.test/v1/check*' => Http::response([
                'allowed' => true,
                'ip' => '105.100.94.11',
                'reasons' => ['allow:country:DZ'],
            ]),
        ]);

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
        Http::fake([
            'http://ipguard.test/v1/check*' => Http::response(['allowed' => false, 'reasons' => ['deny:country_not_allowed:US']]),
        ]);

        $this->getJson('/api/ip-check?ip=8.8.8.8&country=US')->assertOk()->assertJsonPath('allowed', false);

        Http::assertSent(fn (ClientRequest $request) => str_contains($request->url(), 'ip=8.8.8.8')
            && str_contains($request->url(), 'country=US'));
    }

    public function test_the_diagnostic_endpoint_is_exempt_from_blocking(): void
    {
        Http::fake([
            'http://ipguard.test/v1/check*' => Http::response([
                'allowed' => false,
                'ip' => '8.8.8.8',
                'reasons' => ['deny:country_not_allowed:US'],
            ]),
        ]);

        $this->withHeaders(['CF-Connecting-IP' => '8.8.8.8', 'CF-IPCountry' => 'US'])
            ->getJson('/api/ip-check')
            ->assertOk()
            ->assertJsonPath('allowed', false);
    }

    public function test_middleware_blocks_denied_requests(): void
    {
        Http::fake([
            'http://ipguard.test/v1/check*' => Http::response([
                'allowed' => false,
                'ip' => '8.8.8.8',
                'reasons' => ['deny:country_not_allowed:US'],
            ]),
        ]);

        $this->withHeaders(['CF-Connecting-IP' => '8.8.8.8', 'CF-IPCountry' => 'US'])
            ->getJson('/api/site')
            ->assertForbidden()
            ->assertJsonPath('message', 'Forbidden.')
            ->assertJsonPath('allowed', false)
            ->assertJsonPath('reasons.0', 'deny:country_not_allowed:US');
    }

    public function test_middleware_allows_good_requests(): void
    {
        Http::fake([
            'http://ipguard.test/v1/check*' => Http::response([
                'allowed' => true,
                'reasons' => ['allow:country:DZ'],
            ]),
        ]);

        $this->withHeaders(['CF-Connecting-IP' => '105.100.94.11', 'CF-IPCountry' => 'DZ'])
            ->getJson('/api/site')
            ->assertOk();
    }

    public function test_outage_fails_open_by_default(): void
    {
        Http::fake(['http://ipguard.test/*' => Http::response('down', 500)]);

        $this->getJson('/api/site')->assertOk();
    }

    public function test_outage_can_fail_closed(): void
    {
        config(['ipguard.fail_open' => false]);
        Http::fake(['http://ipguard.test/*' => Http::response('down', 500)]);

        $this->getJson('/api/site')
            ->assertStatus(503)
            ->assertJsonPath('allowed', false);
    }

    public function test_disabled_guard_skips_ipguard(): void
    {
        config(['ipguard.enabled' => false]);
        Http::fake();

        $this->getJson('/api/site')->assertOk();
        Http::assertNothingSent();
    }
}
