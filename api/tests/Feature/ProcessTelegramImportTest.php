<?php

namespace Tests\Feature;

use App\Jobs\ProcessTelegramImport;
use App\Models\Author;
use App\Models\Category;
use App\Models\Library;
use App\Models\NavItem;
use App\Models\PointTransaction;
use App\Models\TelegramImport;
use App\Models\TelegramImportBook;
use App\Services\Ai\AiClient;
use App\Services\Covers\StoreCoverFinder;
use App\Services\PointLedger;
use App\Services\Telegram\AuthorMatcher;
use App\Services\Telegram\BookExtractor;
use App\Services\Telegram\CoverDownloader;
use App\Services\Telegram\TelegramScraper;
use App\Support\Telegram\PostSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\Support\FakeAiClient;
use Tests\Support\FakeEmbeddingClient;
use Tests\TestCase;

class ProcessTelegramImportTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private Library $library;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->app->instance(EmbeddingClient::class, new FakeEmbeddingClient);
        config([
            'points.telegram_book' => 25,
            'ai.extraction_batch' => 5,
            'ai.author_batch' => 8,
        ]);

        $this->category = Category::factory()->create(['name' => 'الوقف والابتداء']);
        $item = NavItem::factory()->create(['label' => 'القرآن وعلومه']);
        $group = $item->groups()->create(['title' => 'علوم القرآن', 'position' => 0]);
        $group->links()->create([
            'label' => 'الوقف والابتداء',
            'category_id' => $this->category->id,
            'position' => 0,
        ]);

        $this->library = Library::factory()->create([
            'firebase_uid' => 'firebase-uid-1',
            'points_balance' => 500,
        ]);
    }

    public function test_it_scrapes_extracts_verifies_and_charges_per_book(): void
    {
        $ibnAlJawzi = Author::factory()->create(['display_name' => 'ابن الجوزي']);
        Author::factory()->create(['display_name' => 'خالد المشيقح']);

        $fake = $this->fakeAi($ibnAlJawzi->id);
        $import = $this->queuedImport();
        $this->runJob($import, $this->fakeScraper($this->posts()), $fake);

        $import->refresh();
        $this->assertSame(TelegramImport::STATUS_REVIEW, $import->status);
        $this->assertSame(2, $import->books_found);
        $this->assertSame(50, $import->points_spent);
        $this->assertSame(2, $import->posts_scanned);
        $this->assertSame(450, $this->library->fresh()->points_balance);
        $this->assertSame(2, PointTransaction::query()->count());

        $candidates = TelegramImportBook::query()->orderBy('id')->get();
        $this->assertCount(2, $candidates);
        $this->assertSame('الاقتداء في معرفة الوقف والابتداء', $candidates[0]->title);
        $this->assertSame('دار اللؤلؤة', $candidates[0]->publisher);
        $this->assertSame(11500, $candidates[0]->price);
        $this->assertSame(1200, $candidates[1]->price);
        $this->assertSame('ورق أصفر', $candidates[0]->paper_quality);
        $this->assertSame(4, $candidates[0]->volumes_count);
        $this->assertSame($this->category->id, $candidates[0]->category_id);
        $this->assertStringNotContainsString('0665966923', $candidates[0]->source_text);
        $this->assertStringNotContainsString('مكتبة العلم الصافي', $candidates[0]->source_text);
        $this->assertSame('matched', $candidates[0]->author_matches[0]['status']);
        $this->assertSame($ibnAlJawzi->id, $candidates[0]->author_matches[0]['matched']['id']);
        $this->assertSame('unmatched', $candidates[1]->author_matches[0]['status']);
    }

    public function test_a_second_import_of_the_same_channel_does_not_charge_again(): void
    {
        $this->fakeAi(Author::factory()->create(['display_name' => 'ابن الجوزي'])->id);

        $first = $this->queuedImport();
        $this->runJob($first, $this->fakeScraper($this->posts()), $this->lastFake);

        $second = $this->queuedImport();
        $this->runJob($second, $this->fakeScraper($this->posts()), $this->lastFake);

        $this->assertSame(450, $this->library->fresh()->points_balance);
        $this->assertSame(2, TelegramImportBook::query()->count());
        $this->assertSame(TelegramImport::STATUS_COMPLETED, $second->fresh()->status);
        $this->assertSame(0, $second->fresh()->books_found);
    }

    public function test_capacity_stops_the_import_at_the_remaining_points(): void
    {
        $this->library->forceFill(['points_balance' => 30])->save();
        $this->fakeAi(Author::factory()->create(['display_name' => 'ابن الجوزي'])->id);

        $import = $this->queuedImport();
        $this->runJob($import, $this->fakeScraper($this->posts()), $this->lastFake);

        $import->refresh();
        $this->assertSame(1, $import->books_found);
        $this->assertTrue($import->limit_reached);
        $this->assertSame(5, $this->library->fresh()->points_balance);
        $this->assertSame(1, TelegramImportBook::query()->count());
    }

    public function test_no_points_fails_without_reading_anything(): void
    {
        $this->library->forceFill(['points_balance' => 0])->save();
        $fake = new FakeAiClient;

        $import = $this->queuedImport();
        $this->runJob($import, $this->fakeScraper($this->posts()), $fake);

        $import->refresh();
        $this->assertSame(TelegramImport::STATUS_FAILED, $import->status);
        $this->assertStringContainsString('enough points', $import->error);
        $this->assertSame(0, TelegramImportBook::query()->count());
        $this->assertSame([], $fake->calls);
    }

    public function test_a_failed_extraction_costs_nothing(): void
    {
        $fake = new FakeAiClient;
        $fake->fail = true;

        $import = $this->queuedImport();
        $this->runJob($import, $this->fakeScraper($this->posts()), $fake);

        $import->refresh();
        $this->assertSame(TelegramImport::STATUS_FAILED, $import->status);
        $this->assertSame(500, $this->library->fresh()->points_balance);
        $this->assertSame(0, TelegramImportBook::query()->count());
    }

    public function test_multiple_books_in_one_post_get_separate_indexes(): void
    {
        $this->fakeAi(Author::factory()->create(['display_name' => 'ابن الجوزي'])->id);

        $fake = new FakeAiClient;
        $fake->queueJson([
            'results' => [[
                'message_id' => 101,
                'books' => [
                    ['title' => 'الكتاب الأول', 'authors' => [], 'verifier' => null, 'volumes_count' => 1, 'paper_quality' => null, 'publisher' => null, 'details' => null, 'category_id' => null],
                    ['title' => 'الكتاب الثاني', 'authors' => [], 'verifier' => null, 'volumes_count' => 1, 'paper_quality' => null, 'publisher' => null, 'details' => null, 'category_id' => null],
                ],
            ]],
        ]);

        $import = $this->queuedImport();
        $this->runJob($import, $this->fakeScraper([$this->posts()[0]]), $fake);

        $this->assertSame([0, 1], TelegramImportBook::query()->orderBy('id')->pluck('book_index')->all());
    }

    public function test_candidates_are_persisted_as_each_extraction_batch_completes(): void
    {
        config(['ai.extraction_batch' => 1]);

        $fake = new FakeAiClient;
        $fake->queueJson(['results' => [
            ['message_id' => 101, 'books' => [['title' => 'الكتاب الأول', 'authors' => [], 'volumes_count' => 1]]],
        ]]);
        $fake->queueJson(['results' => [
            ['message_id' => 102, 'books' => [['title' => 'الكتاب الثاني', 'authors' => [], 'volumes_count' => 1]]],
        ]]);

        $counts = [];
        $fake->afterResult = function () use (&$counts): void {
            $counts[] = TelegramImportBook::query()->count();
        };

        $import = $this->queuedImport();
        $this->runJob($import, $this->fakeScraper($this->posts()), $fake);

        $this->assertSame([1, 2], $counts);
        $this->assertSame(2, TelegramImportBook::query()->count());
        $this->assertSame(TelegramImport::STATUS_REVIEW, $import->fresh()->status);
    }

    public function test_it_keeps_reading_pages_until_the_requested_book_count_is_reached(): void
    {
        $import = $this->queuedImport();
        $import->update(['requested_limit' => 3]);

        $fake = new FakeAiClient;
        $fake->queueJson(['results' => [
            ['message_id' => 101, 'books' => [['title' => 'الكتاب الأول', 'authors' => [], 'volumes_count' => 1]]],
            ['message_id' => 102, 'books' => [['title' => 'الكتاب الثاني', 'authors' => [], 'volumes_count' => 1]]],
        ]]);
        $fake->queueJson(['results' => [
            ['message_id' => 103, 'books' => [['title' => 'الكتاب الثالث', 'authors' => [], 'volumes_count' => 1]]],
            ['message_id' => 104, 'books' => [['title' => 'الكتاب الرابع', 'authors' => [], 'volumes_count' => 1]]],
        ]]);

        $befores = [];
        $scraper = $this->fakeScraperPages([
            ['posts' => [$this->makePost(101), $this->makePost(102)], 'has_more' => true, 'next_before' => 101],
            ['posts' => [$this->makePost(103), $this->makePost(104)], 'has_more' => true, 'next_before' => 103],
        ], $befores);

        $this->runJob($import, $scraper, $fake);

        $import->refresh();
        $this->assertSame([null, 101], $befores);
        $this->assertSame(TelegramImport::STATUS_REVIEW, $import->status);
        $this->assertSame(3, $import->books_found);
        $this->assertSame(4, $import->posts_scanned);
        $this->assertFalse($import->limit_reached);
        $this->assertSame(3, TelegramImportBook::query()->count());
        $this->assertSame(75, $import->points_spent);
    }

    public function test_it_finishes_with_a_note_when_the_channel_runs_out_before_the_target(): void
    {
        $import = $this->queuedImport();
        $import->update(['requested_limit' => 5]);

        $fake = new FakeAiClient;
        $fake->queueJson(['results' => [
            ['message_id' => 101, 'books' => [['title' => 'الكتاب الأول', 'authors' => [], 'volumes_count' => 1]]],
            ['message_id' => 102, 'books' => [['title' => 'الكتاب الثاني', 'authors' => [], 'volumes_count' => 1]]],
        ]]);

        $this->runJob($import, $this->fakeScraper($this->posts()), $fake);

        $import->refresh();
        $this->assertSame(TelegramImport::STATUS_REVIEW, $import->status);
        $this->assertSame(2, $import->books_found);
        $this->assertFalse($import->limit_reached);
        $this->assertStringContainsString('Only 2 of 5 requested books', (string) $import->error);
    }

    public function test_a_candidate_is_created_only_after_author_and_cover_matching_are_done(): void
    {
        $fake = new FakeAiClient;
        $fake->queueJson(['results' => [
            ['message_id' => 101, 'books' => [['title' => 'الكتاب الأول', 'authors' => [], 'volumes_count' => 1]]],
        ]]);

        $import = $this->queuedImport();
        $import->update(['requested_limit' => 1]);
        $seenCounts = [];

        $this->runJob(
            $import,
            $this->fakeScraper([$this->posts()[0]]),
            $fake,
            function ($media, $jobImport, $item) use (&$seenCounts) {
                $seenCounts[] = TelegramImportBook::query()->count();
                $path = "imports/{$jobImport->id}/candidate-{$item['key']}.jpg";
                Storage::disk('public')->put($path, 'telegram-photo');

                return $path;
            },
            function ($jobImport, $item) use (&$seenCounts) {
                $seenCounts[] = TelegramImportBook::query()->count();
                $this->assertSame(['imports/'.$jobImport->id.'/candidate-'.$item['key'].'.jpg'], $item['photos']);
                $path = "imports/{$jobImport->id}/candidate-{$item['key']}-store.jpg";
                Storage::disk('public')->put($path, 'store-cover');

                return [
                    'path' => $path,
                    'match' => ['store' => 'alrawybookstore', 'product_id' => '757883083', 'inliers' => 80],
                ];
            },
        );

        $this->assertSame([0, 0], $seenCounts);
        $candidate = TelegramImportBook::query()->firstOrFail();
        $this->assertSame('imports/'.$import->id.'/candidate-101-0-store.jpg', $candidate->cover_path);
        $this->assertSame('alrawybookstore', $candidate->source_match['store']);
        $this->assertSame(1, $import->fresh()->books_found);
        $this->assertSame(TelegramImport::STATUS_REVIEW, $import->fresh()->status);
    }

    public function test_a_matched_store_cover_replaces_the_telegram_photo(): void
    {
        $this->fakeAi(Author::factory()->create(['display_name' => 'ابن الجوزي'])->id);

        $import = $this->queuedImport();
        $this->runJob(
            $import,
            $this->fakeScraper([$this->posts()[0]]),
            $this->lastFake,
            function ($media, $jobImport, $item) {
                $path = "imports/{$jobImport->id}/candidate-{$item['key']}.jpg";
                Storage::disk('public')->put($path, 'telegram-photo');

                return $path;
            },
            function ($jobImport, $item) {
                $this->assertSame('الاقتداء في معرفة الوقف والابتداء', $item['title']);
                $path = "imports/{$jobImport->id}/candidate-{$item['key']}-store.jpg";
                Storage::disk('public')->put($path, 'store-cover');

                return [
                    'path' => $path,
                    'match' => [
                        'store' => 'almohadith',
                        'product_id' => '123',
                        'inliers' => 40,
                    ],
                ];
            },
        );

        $candidate = TelegramImportBook::query()->firstOrFail();

        $this->assertSame("imports/{$import->id}/candidate-101-0-store.jpg", $candidate->cover_path);
        $this->assertSame('almohadith', $candidate->source_match['store']);
        Storage::disk('public')->assertExists($candidate->cover_path);
        Storage::disk('public')->assertMissing("imports/{$import->id}/candidate-101-0.jpg");
    }

    public function test_a_missing_store_match_keeps_the_telegram_photo(): void
    {
        $this->fakeAi(Author::factory()->create(['display_name' => 'ابن الجوزي'])->id);

        $import = $this->queuedImport();
        $this->runJob(
            $import,
            $this->fakeScraper([$this->posts()[0]]),
            $this->lastFake,
            function ($media, $jobImport, $item) {
                $path = "imports/{$jobImport->id}/candidate-{$item['key']}.jpg";
                Storage::disk('public')->put($path, 'telegram-photo');

                return $path;
            },
            fn () => null,
        );

        $candidate = TelegramImportBook::query()->firstOrFail();

        $this->assertStringEndsWith('.jpg', $candidate->cover_path);
        $this->assertStringNotContainsString('-store.', $candidate->cover_path);
        $this->assertNull($candidate->source_match);
        Storage::disk('public')->assertExists($candidate->cover_path);
    }

    /** @var list<FakeAiClient> */
    private array $fakes = [];

    private function fakeAi(int $authorId): FakeAiClient
    {
        $fake = new FakeAiClient;
        $fake->queueJson([
            'results' => [
                [
                    'message_id' => 101,
                    'books' => [[
                        'title' => 'الاقتداء في معرفة الوقف والابتداء',
                        'authors' => ['أبو الفرج ابن الجوزي'],
                        'verifier' => 'خالد أبو الجود',
                        'volumes_count' => 4,
                        'paper_quality' => 'ورق أصفر',
                        'publisher' => 'دار اللؤلؤة',
                        'price' => 11500,
                        'details' => null,
                        'category_id' => $this->category->id,
                    ]],
                ],
                [
                    'message_id' => 102,
                    'books' => [[
                        'title' => 'أحاديث الإيمان',
                        'authors' => ['أحمد المشيقح'],
                        'verifier' => null,
                        'volumes_count' => 1,
                        'paper_quality' => 'شاموا',
                        'publisher' => 'العالمية مصر',
                        'price' => 1200,
                        'details' => null,
                        'category_id' => null,
                    ]],
                ],
            ],
        ]);
        $fake->queueJson([
            'decisions' => [
                ['index' => 0, 'choice_id' => $authorId, 'confidence' => 0.9, 'reason' => 'lineage'],
                ['index' => 1, 'choice_id' => null, 'confidence' => 0.0, 'reason' => 'different person'],
            ],
        ]);

        $this->lastFake = $fake;

        return $fake;
    }

    private ?FakeAiClient $lastFake = null;

    private function queuedImport(): TelegramImport
    {
        return TelegramImport::factory()->create([
            'library_id' => $this->library->id,
            'channel' => 'ilmsafi',
            'status' => TelegramImport::STATUS_QUEUED,
            'requested_limit' => 10,
            'posts_scanned' => 0,
            'books_found' => 0,
            'points_spent' => 0,
            'started_at' => null,
            'finished_at' => null,
        ]);
    }

    /** @param list<array<string, mixed>> $posts */
    private function fakeScraper(array $posts): TelegramScraper
    {
        return $this->fakeScraperPages([
            ['posts' => $posts, 'has_more' => false, 'next_before' => null],
        ]);
    }

    /**
     * @param  list<array{posts: list<array<string, mixed>>, has_more: bool, next_before: ?int}>  $pages
     * @param  list<?int>|null  $befores
     */
    private function fakeScraperPages(array $pages, ?array &$befores = null): TelegramScraper
    {
        $mock = Mockery::mock(TelegramScraper::class);
        $mock->shouldReceive('fetchPage')->andReturnUsing(function ($channel, $limit, $before = null) use (&$pages, &$befores) {
            if ($befores !== null) {
                $befores[] = $before;
            }

            return array_shift($pages) ?? ['posts' => [], 'has_more' => false, 'next_before' => null];
        });

        return $mock;
    }

    /** @return array<string, mixed> */
    private function makePost(int $id, string $text = 'عنوان كتاب'): array
    {
        return [
            'id' => $id,
            'channel' => 'ilmsafi',
            'url' => 'https://t.me/ilmsafi/'.$id,
            'date' => '2026-12-11T09:00:00+00:00',
            'text' => $text,
            'media' => [],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function posts(): array
    {
        return [
            [
                'id' => 101,
                'channel' => 'ilmsafi',
                'url' => 'https://t.me/ilmsafi/101',
                'date' => '2026-12-11T10:00:00+00:00',
                'text' => "الاقتداء في معرفة الوقف والابتداء تأليف أبي محمد عبدالله بن عمر النكزاوي (4 مجلدات ورق أصفر) دار اللؤلؤة 11500دج\n\n(مكتبة العلم الصافي) الصنوبر البحري\n\nللطلب أو الاستفسار 0665966923",
                'media' => [],
            ],
            [
                'id' => 102,
                'channel' => 'ilmsafi',
                'url' => 'https://t.me/ilmsafi/102',
                'date' => '2026-12-11T09:00:00+00:00',
                'text' => "أحاديث الإيمان تأليف الشيخ عبدالرزاق البدر (مجلد واحد ورق أصفر) العالمية مصر 1200دج\n\nللطلب 0665966923",
                'media' => [],
            ],
        ];
    }

    private function runJob(
        TelegramImport $import,
        TelegramScraper $scraper,
        FakeAiClient $fake,
        ?callable $downloadCover = null,
        ?callable $findStoreCover = null,
    ): void {
        $this->app->instance(TelegramScraper::class, $scraper);
        $this->app->instance(AiClient::class, $fake);

        $covers = Mockery::mock(CoverDownloader::class);
        $covers->shouldReceive('downloadAllPhotos')->andReturnUsing(function ($jobImport, $items) use ($downloadCover) {
            $paths = [];

            foreach ($items as $item) {
                $path = ($downloadCover ?? fn () => null)($item['media'], $jobImport, $item);

                if ($path !== null) {
                    $paths[$item['key']] = is_array($path) ? $path : [$path];
                }
            }

            return $paths;
        });
        $this->app->instance(CoverDownloader::class, $covers);

        $storeCovers = Mockery::mock(StoreCoverFinder::class);
        $storeCovers->shouldReceive('findItems')->andReturnUsing(function ($jobImport, $items) use ($findStoreCover) {
            $results = [];

            foreach ($items as $item) {
                $result = ($findStoreCover ?? fn () => null)($jobImport, $item);

                if ($result !== null) {
                    $results[$item['key']] = $result;
                }
            }

            return $results;
        });
        $this->app->instance(StoreCoverFinder::class, $storeCovers);

        $job = new ProcessTelegramImport($import->id);
        $job->handle(
            app(TelegramScraper::class),
            app(PostSanitizer::class),
            app(BookExtractor::class),
            app(AuthorMatcher::class),
            app(PointLedger::class),
            app(CoverDownloader::class),
            app(StoreCoverFinder::class),
        );
    }
}
