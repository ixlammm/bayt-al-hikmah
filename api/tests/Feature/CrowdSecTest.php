<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureNotCrowdSecBanned;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CrowdSecTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'crowdsec.url' => '',
            'crowdsec.bouncer_key' => '',
            'crowdsec.monitor_username' => '',
            'crowdsec.monitor_password' => '',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function decision(): array
    {
        return [
            'id' => 1,
            'value' => '203.0.113.10',
            'type' => 'ban',
            'scope' => 'Ip',
            'origin' => 'crowdsec',
            'scenario' => 'bayt-al-hikmah/rate-limit-abuse',
            'duration' => '4h',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function alert(): array
    {
        return [
            'id' => 7,
            'uuid' => 'alert-uuid',
            'created_at' => '2026-12-20T18:00:00Z',
            'scenario' => 'bayt-al-hikmah/rate-limit-abuse',
            'message' => 'Rate limit abuse',
            'kind' => 'crowdsec',
            'source' => ['ip' => '203.0.113.10', 'scope' => 'Ip', 'value' => '203.0.113.10'],
            'events_count' => 5,
            'simulated' => false,
            'remediation' => true,
            'decisions' => [[
                'id' => 1,
                'value' => '203.0.113.10',
                'type' => 'ban',
                'scope' => 'Ip',
                'scenario' => 'bayt-al-hikmah/rate-limit-abuse',
                'duration' => '4h',
            ]],
            'meta' => [
                ['key' => 'score_reasons', 'value' => '["cdp=100,utc_timezone=15"]'],
            ],
        ];
    }

    private function enableCrowdSec(): void
    {
        config([
            'crowdsec.url' => 'http://crowdsec.test',
            'crowdsec.bouncer_key' => 'bouncer-key',
            'crowdsec.monitor_username' => 'bayt-al-hikmah-monitor',
            'crowdsec.monitor_password' => 'monitor-secret',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $decisions
     */
    private function fakeCrowdSec(array $decisions = []): void
    {
        Http::fake([
            'http://crowdsec.test/v1/decisions*' => Http::response($decisions),
            'http://crowdsec.test/v1/watchers/login' => Http::response([
                'token' => 'jwt-token',
                'expire' => gmdate('c', time() + 3600),
            ]),
            'http://crowdsec.test/v1/alerts*' => Http::response([$this->alert()]),
        ]);
    }

    public function test_middleware_blocks_banned_ips_and_cidr_ranges_and_caches_decisions(): void
    {
        $this->enableCrowdSec();
        Http::fake([
            'http://crowdsec.test/v1/decisions*' => Http::response([
                $this->decision(),
                [
                    'id' => 2,
                    'value' => '198.51.100.0/24',
                    'type' => 'ban',
                    'scope' => 'Range',
                    'origin' => 'crowdsec',
                    'scenario' => 'crowdsec/http-scan',
                    'duration' => '1h',
                ],
            ]),
        ]);

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.10', 'CF-IPCountry' => 'DZ'])
            ->getJson('/api/site')
            ->assertForbidden()
            ->assertJsonPath('message', 'Forbidden.');

        $this->withHeaders(['CF-Connecting-IP' => '198.51.100.77', 'CF-IPCountry' => 'DZ'])
            ->getJson('/api/site')
            ->assertForbidden();

        $this->withHeaders(['CF-Connecting-IP' => '8.8.8.8', 'CF-IPCountry' => 'DZ'])
            ->getJson('/api/site')
            ->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn (ClientRequest $request) => str_starts_with($request->url(), 'http://crowdsec.test/v1/decisions')
            && $request->hasHeader('x-api-key', 'bouncer-key'));
    }

    public function test_middleware_blocks_web_and_admin_routes_too(): void
    {
        $this->enableCrowdSec();
        Http::fake(['http://crowdsec.test/v1/decisions*' => Http::response([$this->decision()])]);

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.10'])
            ->get('/admin/login')
            ->assertForbidden()
            ->assertSee('Forbidden.');
    }

    public function test_middleware_fails_open_when_lapi_is_unreachable(): void
    {
        $this->enableCrowdSec();
        Http::fake(['http://crowdsec.test/*' => Http::response('down', 500)]);

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.10', 'CF-IPCountry' => 'DZ'])
            ->getJson('/api/site')
            ->assertOk();
    }

    public function test_middleware_is_skipped_when_crowdsec_is_not_configured(): void
    {
        Http::fake();

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.10'])
            ->getJson('/api/site')
            ->assertOk();

        Http::assertNothingSent();
    }

    public function test_dashboard_requires_the_crowdsec_permission_and_shows_on_advanced_dashboard(): void
    {
        $this->enableCrowdSec();
        $this->fakeCrowdSec([$this->decision()]);
        $this->withoutMiddleware(EnsureNotCrowdSecBanned::class);

        $plain = User::factory()->member(['menu'])->create();
        $this->actingAs($plain)->get('/admin')->assertOk()->assertDontSee('Advanced dashboard');
        $this->actingAs($plain)->get('/admin/advanced/crowdsec')->assertForbidden();
        $this->actingAs($plain)->get('/admin/advanced')->assertForbidden();

        $member = User::factory()->member(['crowdsec'])->create();
        $this->actingAs($member)->get('/admin')->assertOk()->assertSee('Advanced dashboard');
        $this->actingAs($member)->get('/admin/advanced')
            ->assertOk()
            ->assertSee('CrowdSec')
            ->assertSee('Open CrowdSec')
            ->assertDontSee('Users & permissions')
            ->assertDontSee('Open IP reputation');
        $this->actingAs($member)->get('/admin/advanced/crowdsec')->assertOk();
    }

    public function test_dashboard_lists_decisions_and_alerts_with_monitor_credentials(): void
    {
        $this->enableCrowdSec();
        $this->fakeCrowdSec([$this->decision()]);
        $this->withoutMiddleware(EnsureNotCrowdSecBanned::class);

        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get('/admin/advanced/crowdsec')
            ->assertOk()
            ->assertSee('CrowdSec')
            ->assertSee('Online')
            ->assertSee('203.0.113.10')
            ->assertSee('bayt-al-hikmah/rate-limit-abuse')
            ->assertSee('Rate limit abuse')
            ->assertSee('cdp=100,utc_timezone=15')
            ->assertSee('2026-12-20 18:00:00 UTC')
            ->assertSee('5');

        Http::assertSent(fn (ClientRequest $request) => str_starts_with($request->url(), 'http://crowdsec.test/v1/decisions')
            && $request->hasHeader('x-api-key', 'bouncer-key'));

        Http::assertSent(function (ClientRequest $request) {
            if (! str_starts_with($request->url(), 'http://crowdsec.test/v1/watchers/login')) {
                return false;
            }
            $data = $request->data();

            return ($data['machine_id'] ?? null) === 'bayt-al-hikmah-monitor'
                && ($data['password'] ?? null) === 'monitor-secret';
        });

        Http::assertSent(fn (ClientRequest $request) => str_starts_with($request->url(), 'http://crowdsec.test/v1/alerts')
            && $request->hasHeader('Authorization', 'Bearer jwt-token'));
    }

    public function test_dashboard_search_filters_decisions_and_alerts(): void
    {
        $this->enableCrowdSec();
        $this->fakeCrowdSec([$this->decision()]);
        $this->withoutMiddleware(EnsureNotCrowdSecBanned::class);

        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get('/admin/advanced/crowdsec?q=does-not-exist')
            ->assertOk()
            ->assertSee('No active bans')
            ->assertSee('No alerts recorded yet');

        $this->actingAs($admin)
            ->get('/admin/advanced/crowdsec?q=rate-limit')
            ->assertOk()
            ->assertSee('203.0.113.10')
            ->assertSee('Rate limit abuse');
    }

    public function test_dashboard_reports_unavailable_and_unconfigured_states(): void
    {
        $this->withoutMiddleware(EnsureNotCrowdSecBanned::class);
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get('/admin/advanced/crowdsec')
            ->assertOk()
            ->assertSee('CrowdSec is not configured');

        $this->enableCrowdSec();
        Http::fake(['http://crowdsec.test/*' => Http::response('down', 500)]);

        $this->actingAs($admin)
            ->get('/admin/advanced/crowdsec')
            ->assertOk()
            ->assertSee('CrowdSec is unavailable');
    }
}
