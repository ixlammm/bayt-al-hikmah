<?php

namespace Tests\Feature;

use App\Exceptions\CoverMatcherException;
use App\Models\Library;
use App\Models\TelegramImport;
use App\Models\TelegramImportBook;
use App\Services\Covers\CoverMatcher;
use App\Services\Covers\HttpCoverMatcher;
use App\Services\Covers\MaisonEnnourSearch;
use App\Services\Covers\SallaStoreSearch;
use App\Services\Covers\StoreCoverFinder;
use App\Services\Covers\ZakariyyaBooksSearch;
use App\Services\Covers\ZiydiaBooksSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class StoreCoverFinderTest extends TestCase
{
    use RefreshDatabase;

    /** 1x1 transparent PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl2nWQAAAAASUVORK5CYII=';

    public function test_it_searches_both_salla_stores_and_takes_five_candidates_each(): void
    {
        config([
            'covers.candidates_per_store' => 5,
            'covers.stores' => [
                ['key' => 'almohadith', 'store_identifier' => '1113378127', 'origin' => 'https://almohadith.com'],
                ['key' => 'ibnaljawzi', 'store_identifier' => '551154196', 'origin' => 'https://ibnaljawzi.com'],
            ],
        ]);

        $products = [];

        for ($i = 1; $i <= 7; $i++) {
            $products[] = [
                'id' => (string) (1000 + $i),
                'name' => 'كتاب '.$i,
                'url' => 'https://store.test/p/'.$i,
                'image' => ['url' => 'https://cdn.salla.sa/store/img-'.$i.'.jpg'],
                'original_image' => 'https://cdn.salla.sa/store/orig-'.$i.'.jpg',
                'price' => 100 + $i,
                'currency' => 'SAR',
            ];
        }

        Http::fake([
            'https://api.salla.dev/store/v1/products*' => function (Request $request) use ($products) {
                if ($request->hasHeader('store-identifier', '1113378127')) {
                    return Http::response(['data' => $products]);
                }

                return Http::response(['data' => array_map(
                    fn (array $product) => [...$product, 'id' => 'b'.$product['id']],
                    $products,
                )]);
            },
        ]);

        $candidates = app(SallaStoreSearch::class)->search('كتاب');

        $this->assertCount(10, $candidates);
        $this->assertSame(['almohadith:1001', 'almohadith:1002', 'almohadith:1003', 'almohadith:1004', 'almohadith:1005', 'ibnaljawzi:b1001', 'ibnaljawzi:b1002', 'ibnaljawzi:b1003', 'ibnaljawzi:b1004', 'ibnaljawzi:b1005'], array_column($candidates, 'id'));
        $this->assertSame('https://cdn.salla.sa/store/img-1.jpg', $candidates[0]['image_url']);
        $this->assertSame('https://cdn.salla.sa/store/orig-1.jpg', $candidates[0]['original_image']);

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->hasHeader('store-identifier', '1113378127')
            && $request->hasHeader('origin', 'https://almohadith.com')
            && $request['source'] === 'search'
            && $request['source_value'] === 'كتاب');
        Http::assertSent(fn (Request $request) => $request->hasHeader('store-identifier', '551154196'));
    }

    public function test_it_fetches_the_next_page_and_ranks_results_by_title_before_limiting(): void
    {
        config([
            'covers.search_results_per_store' => 30,
            'covers.candidates_per_store' => 3,
            'covers.stores' => [
                ['key' => 'ibnaljawzi', 'store_identifier' => '551154196', 'origin' => 'https://ibnaljawzi.com'],
            ],
        ]);

        $product = fn (string $id, string $name) => [
            'id' => $id,
            'name' => $name,
            'url' => 'https://ibnaljawzi.com/p/'.$id,
            'image' => ['url' => 'https://cdn.salla.sa/'.$id.'.jpg'],
            'original_image' => 'https://cdn.salla.sa/'.$id.'.jpg',
        ];

        $firstPage = [];

        for ($i = 1; $i <= 15; $i++) {
            $firstPage[] = $product((string) (100 + $i), 'كتاب آخر '.$i);
        }

        Http::fake([
            'https://api.salla.dev/store/v1/products*' => function (Request $request) use ($firstPage, $product) {
                if (str_contains($request->url(), 'page=2')) {
                    return Http::response(['data' => [
                        $product('999', 'احكام النزول في الانجاب 1-3'),
                    ]]);
                }

                return Http::response([
                    'data' => $firstPage,
                    'cursor' => [
                        'next' => 'https://api.salla.dev/store/v1/products?source=search&source_value=x&cursor=abc&page=2',
                    ],
                ]);
            },
        ]);

        $candidates = app(SallaStoreSearch::class)->search('أحكام النوازل في الإنجاب');

        $this->assertCount(3, $candidates);
        $this->assertSame('999', $candidates[0]['product_id']);
        $this->assertSame('احكام النزول في الانجاب 1-3', $candidates[0]['title']);
        Http::assertSentCount(2);
    }

    public function test_a_failing_store_does_not_stop_the_other_store(): void
    {
        config([
            'covers.candidates_per_store' => 5,
            'covers.stores' => [
                ['key' => 'almohadith', 'store_identifier' => '1113378127', 'origin' => 'https://almohadith.com'],
                ['key' => 'ibnaljawzi', 'store_identifier' => '551154196', 'origin' => 'https://ibnaljawzi.com'],
            ],
        ]);

        Http::fake([
            'https://api.salla.dev/store/v1/products*' => function (Request $request) {
                if ($request->hasHeader('store-identifier', '1113378127')) {
                    return Http::response('down', 500);
                }

                return Http::response(['data' => [[
                    'id' => '42',
                    'name' => 'كتاب',
                    'url' => 'https://ibnaljawzi.com/p',
                    'image' => ['url' => 'https://cdn.salla.sa/cover.jpg'],
                    'original_image' => 'https://cdn.salla.sa/cover.jpg',
                    'price' => 25,
                    'currency' => 'SAR',
                ]]]);
            },
        ]);

        $candidates = app(SallaStoreSearch::class)->search('كتاب');

        $this->assertCount(1, $candidates);
        $this->assertSame('ibnaljawzi:42', $candidates[0]['id']);
    }

    public function test_maison_ennour_searches_its_html_results_page(): void
    {
        config([
            'covers.search_results_per_store' => 30,
            'covers.candidates_per_store' => 3,
            'covers.stores' => [
                [
                    'platform' => 'maisondennour',
                    'key' => 'maisondennour',
                    'store_identifier' => 'maisondennour',
                    'base_url' => 'https://www.maisondennour.com',
                ],
            ],
        ]);

        $html = <<<'HTML'
<html><body>
<article class="card">
  <a href="/produit/other-book" class="card__img"><img src="https://www.maisondennour.com/wp-content/uploads/other.jpg"></a>
  <div class="card__body">
    <h3 class="card__title"><a href="/produit/other-book">كتاب آخر</a></h3>
    <p class="card__price"><ins>20,00 €</ins></p>
  </div>
</article>
<article class="card">
  <a href="/produit/%D8%A7%D9%84%D8%B5%D8%B1%D9%81-%D8%A7%D9%84%D9%85%D9%8A%D8%B3%D8%B1" class="card__img"><img src="https://www.maisondennour.com/wp-content/uploads/2026/08/sarf.jpeg"></a>
  <div class="card__body">
    <h3 class="card__title"><a href="/produit/%D8%A7%D9%84%D8%B5%D8%B1%D9%81-%D8%A7%D9%84%D9%85%D9%8A%D8%B3%D8%B1">الصرف الميسر</a></h3>
    <p class="card__price"><ins>12,00 €</ins></p>
    <form><input type="hidden" name="id" value="14180"></form>
  </div>
</article>
</body></html>
HTML;

        Http::fake(['https://www.maisondennour.com/recherche*' => Http::response($html)]);

        $candidates = app(MaisonEnnourSearch::class)->search('الصرف الميسر');

        $this->assertCount(2, $candidates);
        $this->assertSame('maisondennour:14180', $candidates[0]['id']);
        $this->assertSame('الصرف الميسر', $candidates[0]['title']);
        $this->assertSame('https://www.maisondennour.com/wp-content/uploads/2026/08/sarf.jpeg', $candidates[0]['image_url']);
        $this->assertSame(
            'https://www.maisondennour.com/produit/%D8%A7%D9%84%D8%B5%D8%B1%D9%81-%D8%A7%D9%84%D9%85%D9%8A%D8%B3%D8%B1',
            $candidates[0]['url'],
        );
        $this->assertSame(12.0, $candidates[0]['price']);
        $this->assertSame('EUR', $candidates[0]['currency']);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/recherche')
            && $request['q'] === 'الصرف الميسر');
    }

    public function test_zakariyya_books_searches_ajax_suggest_and_upgrades_thumbnails(): void
    {
        config([
            'covers.candidates_per_store' => 5,
            'covers.stores' => [[
                'platform' => 'zakariyyabooks',
                'key' => 'zakariyyabooks',
                'store_identifier' => 'zakariyyabooks',
                'base_url' => 'https://www.zakariyyabooks.com',
            ]],
        ]);

        Http::fake([
            'https://www.zakariyyabooks.com/wp-admin/admin-ajax.php*' => Http::response([
                'products' => [
                    [
                        't' => 'كتاب آخر',
                        'u' => 'https://www.zakariyyabooks.com/product/other/',
                        'p' => '<span>&pound;10.00</span>',
                        'i' => 'https://www.zakariyyabooks.com/wp-content/uploads/other-247x352.jpg',
                    ],
                    [
                        't' => 'المعجم الصغير',
                        'u' => 'https://www.zakariyyabooks.com/product/'.rawurlencode('المعجم-الصغير').'/',
                        'p' => '<span class="woocommerce-Price-amount"><span>&pound;</span>36.70</span>',
                        'i' => 'https://www.zakariyyabooks.com/wp-content/uploads/'.rawurlencode('المعجم-الصغير-scaled-247x352.jpg'),
                    ],
                    ['t' => 'بدون صورة', 'u' => 'https://www.zakariyyabooks.com/product/no-image/', 'i' => ''],
                ],
            ]),
            'https://www.zakariyyabooks.com/wp-admin/admin-ajax.php' => Http::response([
                'products' => [[
                    't' => 'المعجم الصغير',
                    'u' => 'https://www.zakariyyabooks.com/product/'.rawurlencode('المعجم-الصغير').'/',
                    'p' => '<span>&pound;36.70</span>',
                    'i' => 'https://www.zakariyyabooks.com/wp-content/uploads/'.rawurlencode('المعجم-الصغير-scaled-247x352.jpg'),
                ]],
            ]),
        ]);

        $candidates = app(ZakariyyaBooksSearch::class)->search('المعجم الصغير');

        $this->assertCount(2, $candidates);
        $this->assertSame('zakariyyabooks:المعجم-الصغير', $candidates[0]['id']);
        $this->assertSame('المعجم الصغير', $candidates[0]['title']);
        $this->assertStringNotContainsString('-247x352', $candidates[0]['image_url']);
        $this->assertSame($candidates[0]['image_url'], $candidates[0]['original_image']);
        $this->assertSame(36.7, $candidates[0]['price']);
        $this->assertSame('GBP', $candidates[0]['currency']);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'admin-ajax.php')
            && $request['action'] === 'zb_suggest'
            && $request['q'] === 'المعجم الصغير');
    }

    public function test_it_sends_every_post_photo_to_the_matcher_together(): void
    {
        Storage::fake('public');

        [$import, $candidate] = $this->candidate();
        $png = base64_decode(self::PNG);
        Storage::disk('public')->put('imports/'.$import->id.'/candidate-1.jpg', $png);
        Storage::disk('public')->put('imports/'.$import->id.'/candidate-1-photo-1.jpg', $png);

        config([
            'covers.stores' => [[
                'key' => 'ibnaljawzi',
                'store_identifier' => '551154196',
                'origin' => 'https://ibnaljawzi.com',
            ]],
        ]);

        Http::fake([
            'https://api.salla.dev/store/v1/products*' => Http::response(['data' => [[
                'id' => '42',
                'name' => 'قلب الأدلة',
                'image' => ['url' => 'https://cdn.salla.sa/cover.jpg'],
                'original_image' => 'https://cdn.salla.sa/cover.jpg',
            ]]]),
            'https://cdn.salla.sa/*' => Http::response($png),
        ]);

        $matcher = Mockery::mock(CoverMatcher::class);
        $matcher->shouldReceive('bestMatches')->once()->withArgs(function (array $requests) use ($png) {
            $request = reset($requests);

            return is_array($request)
                && count($request['photos'] ?? []) === 2
                && $request['photos'][0] === $png
                && $request['photos'][1] === $png;
        })->andReturnUsing(function (array $requests) {
            $key = array_key_first($requests);

            return [$key => [
                'id' => 'ibnaljawzi:42',
                'score' => 50.0,
                'inliers' => 40,
                'good_matches' => 50,
                'inlier_ratio' => 0.8,
                'correlation' => 0.9,
                'coverage' => 0.5,
                'area_fraction' => 0.2,
                'quality' => 0.8,
                'width' => 500,
                'height' => 700,
            ]];
        });
        $this->app->instance(CoverMatcher::class, $matcher);

        $result = app(StoreCoverFinder::class)->findItems($import, [[
            'key' => 1,
            'title' => 'قلب الأدلة على الطوائف المضلة',
            'photos' => [
                'imports/'.$import->id.'/candidate-1.jpg',
                'imports/'.$import->id.'/candidate-1-photo-1.jpg',
            ],
        ]]);

        $this->assertArrayHasKey(1, $result);
        $this->assertSame('ibnaljawzi', $result[1]['match']['store']);
    }

    public function test_http_matcher_prefers_the_better_quality_cover_among_matches(): void
    {
        config([
            'covers.matcher_url' => 'http://covers.test',
            'covers.matcher_token' => 'secret-token',
        ]);

        Http::fake([
            'http://covers.test/match' => Http::response([
                'best' => ['id' => 'low:1', 'inliers' => 100],
                'matches' => [
                    [
                        'id' => 'low:1',
                        'matched' => true,
                        'score' => 100,
                        'inliers' => 100,
                        'good_matches' => 110,
                        'inlier_ratio' => 0.9,
                        'correlation' => 0.95,
                        'coverage' => 0.5,
                        'area_fraction' => 0.2,
                        'quality' => 0.2,
                        'width' => 200,
                        'height' => 500,
                    ],
                    [
                        'id' => 'high:2',
                        'matched' => true,
                        'score' => 45,
                        'inliers' => 40,
                        'good_matches' => 50,
                        'inlier_ratio' => 0.8,
                        'correlation' => 0.9,
                        'coverage' => 0.5,
                        'area_fraction' => 0.2,
                        'quality' => 0.9,
                        'width' => 800,
                        'height' => 1100,
                    ],
                ],
            ]),
        ]);

        $result = app(HttpCoverMatcher::class)->bestMatch('photo', [
            ['id' => 'low:1', 'image' => 'low'],
            ['id' => 'high:2', 'image' => 'high'],
        ]);

        $this->assertSame('high:2', $result['id']);
        $this->assertSame(0.9, $result['quality']);
        $this->assertSame(800, $result['width']);
    }

    public function test_it_saves_the_matched_store_cover_and_returns_match_metadata(): void
    {
        Storage::fake('public');

        [$import, $candidate] = $this->candidate();
        $photo = base64_decode(self::PNG);
        Storage::disk('public')->put($candidate->cover_path, $photo);

        config([
            'covers.stores' => [
                ['key' => 'almohadith', 'store_identifier' => '1113378127', 'origin' => 'https://almohadith.com'],
                ['key' => 'ibnaljawzi', 'store_identifier' => '551154196', 'origin' => 'https://ibnaljawzi.com'],
            ],
        ]);

        Http::fake([
            'https://api.salla.dev/store/v1/products*' => function (Request $request) {
                if ($request->hasHeader('store-identifier', '1113378127')) {
                    return Http::response(['data' => [[
                        'id' => '10',
                        'name' => 'عنوان آخر',
                        'url' => 'https://almohadith.com/p10',
                        'image' => ['url' => 'https://cdn.salla.sa/a.jpg'],
                        'original_image' => 'https://cdn.salla.sa/a.jpg',
                    ]]]);
                }

                return Http::response(['data' => [[
                    'id' => '42',
                    'name' => 'قلب الأدلة على الطوائف المضلة',
                    'url' => 'https://ibnaljawzi.com/p42',
                    'image' => ['url' => 'https://cdn.salla.sa/match.jpg'],
                    'original_image' => 'https://cdn.salla.sa/original.jpg',
                    'price' => 149.5,
                    'currency' => 'SAR',
                ]]]);
            },
            'https://cdn.salla.sa/*' => Http::response(base64_decode(self::PNG)),
        ]);

        $matcher = Mockery::mock(CoverMatcher::class);
        $matcher->shouldReceive('bestMatches')->once()->withArgs(function (array $requests) use ($photo) {
            $request = reset($requests);

            return is_array($request)
                && $request['photo'] === $photo
                && count($request['candidates']) === 2
                && $request['candidates'][0]['id'] === 'almohadith:10'
                && $request['candidates'][1]['id'] === 'ibnaljawzi:42'
                && $request['candidates'][1]['image'] === base64_decode(self::PNG);
        })->andReturnUsing(function (array $requests) {
            $key = array_key_first($requests);

            return [$key => [
                'id' => 'ibnaljawzi:42',
                'score' => 120.5,
                'inliers' => 80,
                'good_matches' => 90,
                'inlier_ratio' => 0.88,
                'correlation' => 0.97,
                'coverage' => 0.62,
                'area_fraction' => 0.2,
            ]];
        });

        $this->app->instance(CoverMatcher::class, $matcher);

        $result = app(StoreCoverFinder::class)->find($import, $candidate);

        $this->assertNotNull($result);
        $this->assertSame("imports/{$import->id}/candidate-{$candidate->id}-store.png", $result['path']);
        Storage::disk('public')->assertExists($result['path']);
        $this->assertSame('ibnaljawzi', $result['match']['store']);
        $this->assertSame('42', $result['match']['product_id']);
        $this->assertSame('https://ibnaljawzi.com/p42', $result['match']['url']);
        $this->assertSame('https://cdn.salla.sa/original.jpg', $result['match']['image_url']);
        $this->assertSame(80, $result['match']['inliers']);
        $this->assertSame(120.5, $result['match']['score']);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://cdn.salla.sa/original.jpg');
    }

    public function test_salla_search_removes_punctuation_from_the_query(): void
    {
        config([
            'covers.stores' => [[
                'key' => 'ibnaljawzi',
                'store_identifier' => '551154196',
                'origin' => 'https://ibnaljawzi.com',
            ]],
        ]);

        Http::fake([
            'https://api.salla.dev/store/v1/products*' => Http::response(['data' => []]),
        ]);

        app(SallaStoreSearch::class)->search('الواضح (مختصر في أصول الفقه)');

        Http::assertSent(fn (Request $request) => $request['source_value'] === 'الواضح مختصر في أصول الفقه');
    }

    public function test_ziydia_searches_the_livewire_books_filter(): void
    {
        config([
            'covers.stores' => [[
                'platform' => 'ziydia',
                'key' => 'ziydia',
                'store_identifier' => 'ziydia',
                'base_url' => 'https://ziydia.com',
            ]],
        ]);

        $snapshot = htmlspecialchars(
            json_encode(['data' => ['query' => ''], 'memo' => ['name' => 'books-filter-component']], JSON_UNESCAPED_UNICODE),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8',
        );

        $pageHtml = '<html><head><meta name="csrf-token" content="csrf-123"></head><body>'
            .'<div wire:snapshot="'.$snapshot.'"></div></body></html>';

        $resultsHtml = '<div wire:key="book-584"><div class="zi-book-card group">'
            .'<a href="https://ziydia.com/book/584" class="zi-book-card__link">'
            .'<div class="zi-book-cover"><img src="https://ziydia.com/book/image/584?v=1" alt=""></div>'
            .'<div class="zi-book-card__meta"><h3>الواضح مختصر في أصول الفقه</h3></div>'
            .'</a></div></div>';

        Http::fake([
            'https://ziydia.com/*' => function (Request $request) use ($pageHtml, $resultsHtml) {
                if (str_contains($request->url(), '/livewire/update')) {
                    return Http::response([
                        'components' => [[
                            'snapshot' => '{}',
                            'effects' => ['html' => $resultsHtml],
                        ]],
                    ]);
                }

                return Http::response($pageHtml, 200, [
                    'Set-Cookie' => 'XSRF-TOKEN=abc%3D; path=/; httponly',
                ]);
            },
        ]);

        $candidates = app(ZiydiaBooksSearch::class)->search('الواضح (مختصر في أصول الفقه)');

        $this->assertCount(1, $candidates);
        $this->assertSame('ziydia:584', $candidates[0]['id']);
        $this->assertSame('الواضح مختصر في أصول الفقه', $candidates[0]['title']);
        $this->assertSame('https://ziydia.com/book/584', $candidates[0]['url']);
        $this->assertSame('https://ziydia.com/book/image/584?v=1', $candidates[0]['image_url']);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/livewire/update')
            && $request['_token'] === 'csrf-123'
            && $request['components'][0]['updates']['query'] === 'الواضح مختصر في أصول الفقه'
            && $request->hasHeader('X-Livewire'));
    }

    public function test_it_upgrades_a_matched_salla_product_to_a_better_gallery_image(): void
    {
        Storage::fake('public');

        [$import, $candidate] = $this->candidate();
        $png = base64_decode(self::PNG);
        Storage::disk('public')->put($candidate->cover_path, $png);

        config([
            'covers.stores' => [[
                'key' => 'ibnaljawzi',
                'store_identifier' => '551154196',
                'origin' => 'https://ibnaljawzi.com',
            ]],
        ]);

        $galleryHtml = "<salla-slider id=\"details-slider-42\" data-images='"
            .'[{&quot;url&quot;:&quot;https://cdn.salla.sa/search.jpg&quot;},'
            .'{&quot;url&quot;:&quot;https://cdn.salla.sa/gallery-2.jpg&quot;}]'
            ."'></salla-slider>";

        Http::fake([
            'https://api.salla.dev/store/v1/products*' => Http::response(['data' => [[
                'id' => '42',
                'name' => 'قلب الأدلة على الطوائف المضلة',
                'url' => 'https://ibnaljawzi.com/ReBwbz',
                'image' => ['url' => 'https://cdn.salla.sa/search.jpg'],
                'original_image' => 'https://cdn.salla.sa/search.jpg',
            ]]]),
            'https://cdn.salla.sa/*' => Http::response($png),
            'https://ibnaljawzi.com/ReBwbz' => Http::response($galleryHtml),
        ]);

        $matcher = Mockery::mock(CoverMatcher::class);
        $matcher->shouldReceive('bestMatches')->twice()->andReturnUsing(function (array $requests) {
            $key = array_key_first($requests);
            $request = $requests[$key];
            $ids = array_column($request['candidates'], 'id');

            if (in_array('ibnaljawzi:42#1', $ids, true)) {
                return [$key => [
                    'id' => 'ibnaljawzi:42#1',
                    'score' => 250.0,
                    'inliers' => 200,
                    'good_matches' => 250,
                    'inlier_ratio' => 0.8,
                    'correlation' => 0.95,
                    'coverage' => 0.6,
                    'area_fraction' => 0.3,
                    'quality' => 0.97,
                    'width' => 1100,
                    'height' => 1600,
                ]];
            }

            return [$key => [
                'id' => 'ibnaljawzi:42',
                'score' => 110.0,
                'inliers' => 100,
                'good_matches' => 150,
                'inlier_ratio' => 0.66,
                'correlation' => 0.75,
                'coverage' => 0.5,
                'area_fraction' => 0.4,
                'quality' => 0.5,
                'width' => 500,
                'height' => 700,
            ]];
        });
        $this->app->instance(CoverMatcher::class, $matcher);

        $result = app(StoreCoverFinder::class)->find($import, $candidate);

        $this->assertNotNull($result);
        $this->assertSame('https://cdn.salla.sa/gallery-2.jpg', $result['match']['image_url']);
        $this->assertSame(0.97, $result['match']['quality']);
        $this->assertSame(200, $result['match']['inliers']);
    }

    public function test_it_returns_null_when_the_matcher_finds_nothing_or_fails(): void
    {
        Storage::fake('public');

        [$import, $candidate] = $this->candidate();
        Storage::disk('public')->put($candidate->cover_path, base64_decode(self::PNG));

        config([
            'covers.stores' => [
                ['key' => 'ibnaljawzi', 'store_identifier' => '551154196', 'origin' => 'https://ibnaljawzi.com'],
            ],
        ]);

        Http::fake([
            'https://api.salla.dev/store/v1/products*' => Http::response(['data' => [[
                'id' => '42',
                'name' => 'كتاب',
                'image' => ['url' => 'https://cdn.salla.sa/match.jpg'],
                'original_image' => 'https://cdn.salla.sa/match.jpg',
            ]]]),
            'https://cdn.salla.sa/*' => Http::response(base64_decode(self::PNG)),
        ]);

        $matcher = Mockery::mock(CoverMatcher::class);
        $matcher->shouldReceive('bestMatches')->once()->andReturn([]);
        $this->app->instance(CoverMatcher::class, $matcher);

        $this->assertNull(app(StoreCoverFinder::class)->find($import, $candidate));

        $matcher = Mockery::mock(CoverMatcher::class);
        $matcher->shouldReceive('bestMatches')->once()->andThrow(CoverMatcherException::unavailable());
        $this->app->instance(CoverMatcher::class, $matcher);

        $this->assertNull(app(StoreCoverFinder::class)->find($import, $candidate));
    }

    public function test_http_matcher_sends_base64_images_and_validates_the_response(): void
    {
        config([
            'covers.matcher_url' => 'http://covers.test',
            'covers.matcher_token' => 'secret-token',
        ]);

        Http::fake([
            'http://covers.test/match' => Http::response([
                'best' => [
                    'id' => 'ibnaljawzi:42',
                    'score' => 99.5,
                    'inliers' => 55,
                    'good_matches' => 60,
                    'inlier_ratio' => 0.92,
                    'correlation' => 0.98,
                    'coverage' => 0.5,
                    'area_fraction' => 0.1,
                ],
            ]),
        ]);

        $result = app(HttpCoverMatcher::class)->bestMatch('photo-bytes', [
            ['id' => 'almohadith:10', 'image' => 'candidate-1'],
            ['id' => 'ibnaljawzi:42', 'image' => 'candidate-2'],
        ]);

        $this->assertSame('ibnaljawzi:42', $result['id']);
        $this->assertSame(55, $result['inliers']);
        $this->assertSame(99.5, $result['score']);

        Http::assertSent(fn (Request $request) => $request->url() === 'http://covers.test/match'
            && $request->hasHeader('Authorization', 'Bearer secret-token')
            && $request['photo'] === base64_encode('photo-bytes')
            && $request['candidates'][0] === ['id' => 'almohadith:10', 'image' => base64_encode('candidate-1')]
            && $request['candidates'][1] === ['id' => 'ibnaljawzi:42', 'image' => base64_encode('candidate-2')]);
    }

    public function test_http_matcher_returns_null_when_no_candidate_matches(): void
    {
        config([
            'covers.matcher_url' => 'http://covers.test',
            'covers.matcher_token' => 'secret-token',
        ]);

        Http::fake(['http://covers.test/match' => Http::response(['best' => null, 'matches' => []])]);

        $this->assertNull(app(HttpCoverMatcher::class)->bestMatch('photo', [
            ['id' => 's:1', 'image' => 'image'],
        ]));
    }

    public function test_http_matcher_sends_several_books_in_one_pool(): void
    {
        config([
            'covers.matcher_url' => 'http://covers.test',
            'covers.matcher_token' => 'secret-token',
        ]);

        Http::fake([
            'http://covers.test/match' => function (Request $request) {
                $firstId = $request['candidates'][0]['id'];

                return Http::response(['best' => [
                    'id' => $firstId,
                    'score' => 10,
                    'inliers' => 20,
                    'good_matches' => 25,
                    'inlier_ratio' => 0.8,
                    'correlation' => 0.9,
                    'coverage' => 0.5,
                    'area_fraction' => 0.1,
                ]]);
            },
        ]);

        $results = app(HttpCoverMatcher::class)->bestMatches([
            'a' => ['photo' => 'photo-a', 'candidates' => [['id' => 's:1', 'image' => 'img-1']]],
            'b' => ['photo' => 'photo-b', 'candidates' => [['id' => 's:2', 'image' => 'img-2']]],
        ]);

        $this->assertSame('s:1', $results['a']['id']);
        $this->assertSame('s:2', $results['b']['id']);
        Http::assertSentCount(2);
    }

    public function test_http_matcher_rejects_an_unknown_candidate_id(): void
    {
        config([
            'covers.matcher_url' => 'http://covers.test',
            'covers.matcher_token' => 'secret-token',
        ]);

        Http::fake(['http://covers.test/match' => Http::response(['best' => ['id' => 'unknown:1']])]);

        $this->expectException(CoverMatcherException::class);

        app(HttpCoverMatcher::class)->bestMatch('photo', [
            ['id' => 's:1', 'image' => 'image'],
        ]);
    }

    /** @return array{TelegramImport, TelegramImportBook} */
    private function candidate(): array
    {
        $library = Library::factory()->create();
        $import = TelegramImport::factory()->create([
            'library_id' => $library->id,
            'channel' => 'ilmsafi',
            'status' => TelegramImport::STATUS_EXTRACTING,
        ]);
        $candidate = TelegramImportBook::factory()->create([
            'telegram_import_id' => $import->id,
            'library_id' => $library->id,
            'title' => 'قلب الأدلة على الطوائف المضلة',
            'cover_path' => "imports/{$import->id}/candidate-1.png",
        ]);

        return [$import, $candidate];
    }
}
