<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\NavItem;
use App\Services\Ai\AiClient;
use App\Services\Telegram\BookExtractor;
use App\Support\StoreCategoryTree;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeAiClient;
use Tests\TestCase;

class BookExtractorTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::factory()->create(['name' => 'الوقف والابتداء', 'slug' => 'waqf']);
        $item = NavItem::factory()->create(['label' => 'القرآن وعلومه']);
        $group = $item->groups()->create(['title' => 'علوم القرآن', 'position' => 0]);
        $group->links()->create([
            'label' => 'الوقف والابتداء',
            'category_id' => $this->category->id,
            'position' => 0,
        ]);
    }

    public function test_it_builds_candidates_and_normalizes_the_model_output(): void
    {
        $fake = new FakeAiClient;
        $fake->queueJson([
            'results' => [
                [
                    'message_id' => 1,
                    'books' => [
                        [
                            'title' => 'الاقتداء في معرفة الوقف والابتداء',
                            'authors' => ['أبي محمد عبدالله بن عمر النكزاوي', 'صالح الفوزان حفظه الله'],
                            'verifier' => 'خالد أبو الجود',
                            'volumes_count' => 4,
                            'paper_quality' => 'ورق أصفر',
                            'publisher' => 'دار اللؤلؤة',
                            'price' => 11500,
                            'details' => 'نسخة محققة، للتواصل 0665966923',
                            'category_id' => $this->category->id,
                        ],
                        [
                            'title' => 'كتاب ثان',
                            'authors' => [],
                            'verifier' => null,
                            'volumes_count' => 1,
                            'paper_quality' => 'ورق شاموا',
                            'publisher' => null,
                            'price' => '١٢٠٠ دج',
                            'details' => null,
                            'category_id' => 999999,
                        ],
                    ],
                ],
                ['message_id' => 2, 'books' => []],
            ],
        ]);

        $this->app->instance(AiClient::class, $fake);

        $result = app(BookExtractor::class)->extract([
            ['id' => 1, 'text' => 'الاقتداء … [رقم محذوف]'],
            ['id' => 2, 'text' => 'إعلان عن إجازة'],
        ]);

        $this->assertSame([], $result['failed']);
        $this->assertCount(2, $result['books'][1]);
        $this->assertSame([], $result['books'][2]);

        $book = $result['books'][1][0];
        $this->assertSame('الاقتداء في معرفة الوقف والابتداء', $book['title']);
        $this->assertSame(['أبي محمد عبدالله بن عمر النكزاوي', 'صالح الفوزان'], $book['authors']);
        $this->assertSame(4, $book['volumes_count']);
        $this->assertSame('ورق أصفر', $book['paper_quality']);
        $this->assertSame($this->category->id, $book['category_id']);
        $this->assertSame(11500, $book['price']);
        $this->assertStringNotContainsString('0665966923', $book['details']);

        $second = $result['books'][1][1];
        $this->assertSame('شاموا', $second['paper_quality']);
        $this->assertSame(1200, $second['price']);
        $this->assertNull($second['category_id']);

        $this->assertStringContainsString('الوقف والابتداء', $fake->calls[0]['prompt']);
        $this->assertStringContainsString((string) $this->category->id, $fake->calls[0]['prompt']);
        $this->assertStringContainsString('Allowed paper qualities', $fake->calls[0]['prompt']);
        $this->assertStringContainsString('price is the listed price', $fake->calls[0]['system']);
    }

    public function test_it_marks_a_batch_failed_without_paying_when_the_model_fails(): void
    {
        $fake = new FakeAiClient;
        $fake->fail = true;
        $this->app->instance(AiClient::class, $fake);

        $result = app(BookExtractor::class)->extract([
            ['id' => 10, 'text' => 'كتاب'],
        ]);

        $this->assertSame([], $result['books']);
        $this->assertSame([10], $result['failed']);
    }

    public function test_it_sends_all_batches_in_one_parallel_model_call(): void
    {
        config(['ai.extraction_batch' => 2]);

        $fake = new FakeAiClient;
        $fake->queueJson(['results' => [
            ['message_id' => 1, 'books' => [['title' => 'الكتاب الأول', 'authors' => [], 'volumes_count' => 1]]],
        ]]);
        $fake->queueJson(['results' => [
            ['message_id' => 3, 'books' => [['title' => 'الكتاب الثالث', 'authors' => [], 'volumes_count' => 1]]],
        ]]);
        $this->app->instance(AiClient::class, $fake);

        $result = app(BookExtractor::class)->extract([
            ['id' => 1, 'text' => 'الأول'],
            ['id' => 2, 'text' => 'الثاني'],
            ['id' => 3, 'text' => 'الثالث'],
        ]);

        $this->assertSame([2], $result['failed']);
        $this->assertSame('الكتاب الأول', $result['books'][1][0]['title']);
        $this->assertSame('الكتاب الثالث', $result['books'][3][0]['title']);
        $this->assertSame([2], $fake->manyCalls);
        $this->assertCount(2, $fake->calls);
    }

    public function test_it_reports_each_extracted_batch_through_the_callback(): void
    {
        config(['ai.extraction_batch' => 1]);

        $fake = new FakeAiClient;
        $fake->queueJson(['results' => [
            ['message_id' => 1, 'books' => [['title' => 'الكتاب الأول', 'authors' => [], 'volumes_count' => 1]]],
        ]]);
        $fake->queueJson(['results' => [
            ['message_id' => 2, 'books' => [['title' => 'الكتاب الثاني', 'authors' => [], 'volumes_count' => 1]]],
        ]]);
        $this->app->instance(AiClient::class, $fake);

        $seen = [];
        app(BookExtractor::class)->extract(
            [['id' => 1, 'text' => 'الأول'], ['id' => 2, 'text' => 'الثاني']],
            function (array $batchBooks) use (&$seen): void {
                $seen[] = array_keys($batchBooks);
            },
        );

        $this->assertSame([[1], [2]], $seen);
    }

    public function test_it_marks_a_missing_message_as_failed(): void
    {
        $fake = new FakeAiClient;
        $fake->queueJson(['results' => []]);
        $this->app->instance(AiClient::class, $fake);

        $result = app(BookExtractor::class)->extract([
            ['id' => 11, 'text' => 'كتاب'],
        ]);

        $this->assertSame([], $result['books']);
        $this->assertSame([11], $result['failed']);
    }

    public function test_the_prompt_uses_the_same_category_tree_as_the_seller_form(): void
    {
        $tree = app(StoreCategoryTree::class);

        $this->assertSame([$this->category->id], $tree->ids());
        $this->assertSame(
            [$this->category->id.': القرآن وعلومه > علوم القرآن > الوقف والابتداء'],
            $tree->promptLines(),
        );
    }
}
