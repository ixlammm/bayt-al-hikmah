<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AppSecTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'crowdsec.url' => '',
            'crowdsec.bouncer_key' => 'bouncer-key',
            'crowdsec.monitor_username' => '',
            'crowdsec.monitor_password' => '',
            'crowdsec.appsec_url' => 'http://crowdsec.test',
            'crowdsec.appsec_fail_open' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $envelope
     */
    private function challengeEnvelope(array $overrides = []): array
    {
        return array_merge([
            'action' => 'challenge',
            'http_status' => 200,
            'user_body_content' => '<html>challenge</html>',
            'user_headers' => [
                'Content-Type' => ['text/html; charset=utf-8'],
                'Cache-Control' => ['no-cache, no-store'],
                'Content-Security-Policy' => ["default-src 'self'; script-src 'self' 'unsafe-inline'"],
            ],
            'user_cookies' => [
                '__crowdsec_challenge=a; Path=/; HttpOnly; SameSite=Lax',
                'other=b; Path=/',
            ],
        ], $overrides);
    }

    public function test_forwards_headers_cookies_and_uri_and_allows_on_200(): void
    {
        Http::fake(['http://crowdsec.test/*' => Http::response(['action' => 'allow'], 200)]);

        $this->withServerVariables(['HTTP_HOST' => 'bayt-al-hikmah-api.cronnest.com'])
            ->withHeaders([
                'CF-Connecting-IP' => '203.0.113.50',
                'Cookie' => 'session=abc',
                'User-Agent' => 'Mozilla/5.0 test',
                'X-Crowdsec-Appsec-Ip' => '1.1.1.1',
            ])->getJson('/api/site?x=1')->assertOk();

        Http::assertSent(function (ClientRequest $request) {
            return $request->url() === 'http://crowdsec.test/'
                && $request->method() === 'GET'
                && $request->hasHeader('X-Crowdsec-Appsec-Ip', '203.0.113.50')
                && $request->hasHeader('X-Crowdsec-Appsec-Uri', '/api/site?x=1')
                && $request->header('X-Crowdsec-Appsec-Host') !== []
                && $request->header('X-Crowdsec-Appsec-Host')[0] !== ''
                && $request->hasHeader('X-Crowdsec-Appsec-Verb', 'GET')
                && $request->hasHeader('X-Crowdsec-Appsec-Api-Key', 'bouncer-key')
                && $request->hasHeader('X-Crowdsec-Appsec-User-Agent', 'Mozilla/5.0 test')
                && $request->hasHeader('X-Crowdsec-Appsec-Http-Version', '11')
                && $request->hasHeader('Cookie', 'session=abc');
        });
    }

    public function test_forwards_post_bodies(): void
    {
        Http::fake(['http://crowdsec.test/*' => Http::response(['action' => 'allow'], 200)]);

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.50', 'CF-IPCountry' => 'DZ'])
            ->postJson('/api/store', ['name' => 'Shop'])
            ->assertUnauthorized();

        Http::assertSent(function (ClientRequest $request) {
            return $request->method() === 'POST'
                && $request->hasHeader('X-Crowdsec-Appsec-Verb', 'POST')
                && str_contains($request->body(), '"name":"Shop"')
                && $request->header('Content-Type')[0] === 'application/json';
        });
    }

    public function test_relays_challenge_envelope_with_headers_and_separate_cookies(): void
    {
        Http::fake([
            'http://crowdsec.test/*' => Http::response($this->challengeEnvelope(), 403),
        ]);

        $response = $this->withHeaders(['CF-Connecting-IP' => '203.0.113.50'])
            ->get('/');

        $response->assertOk()
            ->assertSee('challenge', false)
            ->assertHeader('cache-control', 'no-cache, no-store, private');
        $this->assertStringContainsString('script-src', $response->headers->get('content-security-policy'));
        $this->assertStringStartsWith('text/html', $response->headers->get('content-type'));

        $cookies = $response->headers->getCookies();
        $this->assertCount(2, $cookies);
        $this->assertSame('__crowdsec_challenge', $cookies[0]->getName());
        $this->assertSame('a', $cookies[0]->getValue());
        $this->assertSame('other', $cookies[1]->getName());
    }

    public function test_honours_non_200_challenge_status_and_location(): void
    {
        Http::fake([
            'http://crowdsec.test/*' => Http::response($this->challengeEnvelope([
                'http_status' => 307,
                'user_body_content' => 'redirecting',
                'user_headers' => ['Location' => ['/allowed']],
                'user_cookies' => [],
            ]), 403),
        ]);

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.50'])
            ->get('/')
            ->assertStatus(307)
            ->assertHeader('location', '/allowed');
    }

    public function test_forwards_internal_challenge_assets_and_submissions_without_routing_them(): void
    {
        Http::fake(function (ClientRequest $request) {
            if (str_ends_with($request->url(), '/crowdsec-internal/challenge/fpscanner.js')) {
                return Http::response($this->challengeEnvelope([
                    'user_body_content' => 'console.log("fpscanner");',
                    'user_headers' => ['Content-Type' => ['application/javascript']],
                    'user_cookies' => [],
                ]), 403);
            }
            if (str_ends_with($request->url(), '/crowdsec-internal/challenge/submit')) {
                return Http::response($this->challengeEnvelope([
                    'user_body_content' => '{"status":"ok"}',
                    'user_headers' => ['Content-Type' => ['application/json']],
                    'user_cookies' => ['__crowdsec_challenge=sealed; Path=/; HttpOnly'],
                ]), 403);
            }

            return Http::response(['action' => 'allow'], 200);
        });

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.50'])
            ->get('/crowdsec-internal/challenge/fpscanner.js')
            ->assertOk()
            ->assertSee('fpscanner', false);

        Http::assertSent(function (ClientRequest $request) {
            return $request->url() === 'http://crowdsec.test/crowdsec-internal/challenge/fpscanner.js'
                && $request->method() === 'GET'
                && $request->hasHeader('X-Crowdsec-Appsec-Uri', '/crowdsec-internal/challenge/fpscanner.js');
        });

        $submit = $this->call(
            'POST',
            '/crowdsec-internal/challenge/submit',
            [],
            [],
            [],
            [
                'HTTP_CF_CONNECTING_IP' => '203.0.113.50',
                'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
            ],
            'proof=abc',
        );
        $submit->assertOk()->assertSee('"status":"ok"', false);
        $this->assertSame('__crowdsec_challenge', $submit->headers->getCookies()[0]->getName());
        $this->assertSame('sealed', $submit->headers->getCookies()[0]->getValue());

        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'http://crowdsec.test/crowdsec-internal/challenge/submit'
            && $request->method() === 'POST'
            && $request->body() === 'proof=abc'
            && $request->hasHeader('X-Crowdsec-Appsec-Verb', 'POST'));
    }

    public function test_blocks_bans_empty_challenges_and_invalid_json_without_leaking_the_envelope(): void
    {
        Http::fake([
            'http://crowdsec.test/*' => Http::sequence()
                ->push(['action' => 'ban'], 403)
                ->push(['action' => 'challenge', 'user_body_content' => ''], 403)
                ->push('not-json', 403),
        ]);

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.50'])
            ->getJson('/api/site')
            ->assertForbidden()
            ->assertExactJson(['message' => 'Forbidden.']);

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.50'])
            ->get('/admin/login')
            ->assertForbidden()
            ->assertSee('Forbidden.')
            ->assertDontSee('challenge');

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.50'])
            ->get('/')
            ->assertForbidden();
    }

    public function test_fails_open_by_default_and_can_fail_closed(): void
    {
        Http::fake(['http://crowdsec.test/*' => Http::response('down', 500)]);

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.50'])
            ->getJson('/api/site')
            ->assertOk();

        config(['crowdsec.appsec_fail_open' => false]);

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.50'])
            ->getJson('/api/site')
            ->assertForbidden();

        $this->withHeaders(['CF-Connecting-IP' => '203.0.113.50'])
            ->get('/crowdsec-internal/challenge/fpscanner.js')
            ->assertNotFound();
    }

    public function test_is_skipped_when_appsec_is_not_configured(): void
    {
        config(['crowdsec.appsec_url' => '']);
        Http::fake();

        $this->getJson('/api/site')->assertOk();
        Http::assertNothingSent();
    }
}
