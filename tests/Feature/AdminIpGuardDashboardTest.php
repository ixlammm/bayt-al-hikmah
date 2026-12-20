<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureIpIsAllowed;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminIpGuardDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(EnsureIpIsAllowed::class);

        config([
            'ipguard.url' => 'http://ipguard.test',
            'ipguard.enabled' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function statsPayload(): array
    {
        return [
            'ok' => true,
            'stats' => [
                'badIps' => [
                    'active' => 1,
                    'total' => 2,
                    'bySource' => ['flashproxy-lite' => 1],
                ],
                'sources' => ['flashproxy-lite', 'tor'],
                'torSeen' => 3,
                'asnRows' => 1346389,
                'proxyUsageToday' => ['day' => '2026-12-20', 'bytes' => 734003, 'requests' => 86],
                'meta' => ['asnImportedAt' => '1797784244', 'asnFile' => 'ip-to-asn-20261220.csv'],
                'proxyDailyLimit' => [
                    'limitBytes' => 104857600,
                    'remainingBytes' => 104123597,
                    'reached' => false,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function listPayload(): array
    {
        $now = time();

        return [
            'items' => [
                [
                    'ip' => '105.100.94.11',
                    'active' => true,
                    'firstSeen' => $now - 3600,
                    'lastSeen' => $now - 60,
                    'expiresAt' => $now + 7 * 86400,
                    'sources' => ['flashproxy-lite', 'tor'],
                    'activeSources' => ['flashproxy-lite'],
                    'records' => [
                        [
                            'source' => 'flashproxy-lite',
                            'firstSeen' => $now - 3600,
                            'lastSeen' => $now - 60,
                            'expiresAt' => $now + 7 * 86400,
                            'active' => true,
                        ],
                        [
                            'source' => 'tor',
                            'firstSeen' => $now - 7200,
                            'lastSeen' => $now - 7200,
                            'expiresAt' => $now - 100,
                            'active' => false,
                        ],
                    ],
                    'torSeen' => true,
                    'asn' => [
                        'asn' => 36947,
                        'name' => 'ALGTEL-AS',
                        'org' => 'Telecom Algeria',
                        'domain' => 'djaweb.dz',
                        'countryCode' => 'DZ',
                    ],
                ],
            ],
            'total' => 1,
            'page' => 1,
            'per_page' => 25,
            'pages' => 1,
            'now' => $now * 1000,
            'filters' => ['q' => '', 'source' => '', 'status' => 'all', 'sort' => 'last_seen', 'dir' => 'desc'],
        ];
    }

    public function test_dashboard_has_a_button_to_the_ip_reputation_dashboard(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('IP reputation dashboard')
            ->assertSee(route('admin.ipguard.index'), false);
    }

    public function test_ip_dashboard_requires_the_ipguard_permission(): void
    {
        $member = User::factory()->member(['menu'])->create();

        $this->actingAs($member)->get('/admin')->assertOk()->assertDontSee('IP reputation dashboard');
        $this->actingAs($member)->get('/admin/ipguard')->assertForbidden();
        $this->actingAs($member)->get('/admin/ipguard/ip/105.100.94.11')->assertForbidden();

        $granted = User::factory()->member(['ipguard'])->create();
        Http::fake([
            'http://ipguard.test/v1/stats' => Http::response($this->statsPayload()),
            'http://ipguard.test/v1/ips*' => Http::response($this->listPayload()),
        ]);
        $this->actingAs($granted)->get('/admin')->assertOk()->assertSee('IP reputation dashboard');
        $this->actingAs($granted)->get('/admin/ipguard')->assertOk();
    }

    public function test_ip_dashboard_lists_ips_with_stats_filters_and_lookup(): void
    {
        Http::fake([
            'http://ipguard.test/v1/stats' => Http::response($this->statsPayload()),
            'http://ipguard.test/v1/ips*' => Http::response($this->listPayload()),
        ]);

        $admin = User::factory()->create();

        $response = $this->actingAs($admin)->get('/admin/ipguard?q=105&source=tor&status=active&sort=ip&dir=asc');

        $response->assertOk()
            ->assertSee('105.100.94.11')
            ->assertSee('Telecom Algeria')
            ->assertSee('AS36947')
            ->assertSee('FlashProxy Lite')
            ->assertSee('2 records')
            ->assertSee('Expires')
            ->assertSee('100.0 MB')
            ->assertSee('1,346,389');

        Http::assertSent(function (ClientRequest $request) {
            return str_contains($request->url(), 'http://ipguard.test/v1/ips?')
                && str_contains($request->url(), 'q=105')
                && str_contains($request->url(), 'source=tor')
                && str_contains($request->url(), 'status=active')
                && str_contains($request->url(), 'sort=ip')
                && str_contains($request->url(), 'dir=asc')
                && str_contains($request->url(), 'page=1');
        });
    }

    public function test_ip_dashboard_lookup_validates_ips_and_redirects_to_detail(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get('/admin/ipguard/lookup?ip=not-an-ip')
            ->assertRedirect()
            ->assertSessionHasErrors('ip');

        $this->actingAs($admin)
            ->get('/admin/ipguard/lookup?ip=105.100.94.11')
            ->assertRedirect(route('admin.ipguard.show', ['ip' => '105.100.94.11']));
    }

    public function test_ip_detail_shows_verdict_asn_and_records_with_country_preview(): void
    {
        $now = time();
        Http::fake([
            'http://ipguard.test/v1/ip/105.100.94.11*' => Http::response([
                'allowed' => false,
                'ip' => '105.100.94.11',
                'reasons' => ['deny:bad_ip:flashproxy-lite', 'allow:country:DZ'],
                'country' => ['cf' => 'DZ', 'allowed' => true, 'blockedCountries' => []],
                'asn' => [
                    'asn' => 36947,
                    'name' => 'ALGTEL-AS',
                    'org' => 'Telecom Algeria',
                    'domain' => 'djaweb.dz',
                    'countryCode' => 'DZ',
                ],
                'bad' => ['flashproxy-lite'],
                'records' => [
                    [
                        'source' => 'flashproxy-lite',
                        'firstSeen' => $now - 100,
                        'lastSeen' => $now - 10,
                        'expiresAt' => $now + 3700,
                        'active' => true,
                    ],
                ],
                'torSeen' => true,
                'sameNetwork' => false,
                'privateNetwork' => false,
                'network' => ['private' => false, 'trustedCidr' => null, 'trustedAsn' => null],
                'checkedAt' => $now * 1000,
            ]),
        ]);

        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->get('/admin/ipguard/ip/105.100.94.11?country=DZ')
            ->assertOk()
            ->assertSee('105.100.94.11')
            ->assertSee('Denied')
            ->assertSee('deny:bad_ip:flashproxy-lite')
            ->assertSee('Telecom Algeria')
            ->assertSee('AS36947')
            ->assertSee('djaweb.dz')
            ->assertSee('FlashProxy Lite')
            ->assertSee('1h');

        Http::assertSent(fn (ClientRequest $request) => str_contains($request->url(), '/v1/ip/105.100.94.11')
            && str_contains($request->url(), 'country=DZ'));

        $this->actingAs($admin)->get('/admin/ipguard/ip/not-an-ip')->assertNotFound();
    }

    public function test_ip_dashboard_shows_a_friendly_error_when_ipguard_is_down(): void
    {
        $admin = User::factory()->create();
        Http::fake(['http://ipguard.test/*' => Http::response('down', 500)]);

        $this->actingAs($admin)
            ->get('/admin/ipguard')
            ->assertOk()
            ->assertSee('ipguard is unavailable');
    }
}
