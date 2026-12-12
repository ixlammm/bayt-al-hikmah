<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Services\Ai\AiClient;
use App\Services\Embeddings\EmbeddingClient;
use App\Services\Telegram\AuthorMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeAiClient;
use Tests\Support\FakeEmbeddingClient;
use Tests\TestCase;

class AuthorMatcherTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(EmbeddingClient::class, new FakeEmbeddingClient);
    }

    public function test_an_exact_normalized_name_matches_without_calling_the_model(): void
    {
        $author = Author::factory()->create(['display_name' => 'صالح الفوزان']);
        $fake = new FakeAiClient;
        $this->app->instance(AiClient::class, $fake);

        $result = app(AuthorMatcher::class)->matchMany([
            ['name' => 'صالح الفوزان حفظه الله', 'title' => 'المنحة الربانية'],
        ]);

        $this->assertSame('matched', $result[0]['status']);
        $this->assertSame($author->id, $result[0]['matched']['id']);
        $this->assertSame(1.0, $result[0]['matched']['confidence']);
        $this->assertSame([], $fake->calls);
    }

    public function test_it_asks_the_model_to_choose_among_lineage_candidates(): void
    {
        $ibnAlJawzi = Author::factory()->create(['display_name' => 'ابن الجوزي']);
        Author::factory()->create(['display_name' => 'سبط ابن الجوزي']);
        Author::factory()->create(['display_name' => 'خالد المشيقح']);

        $fake = new FakeAiClient;
        $fake->queueJson([
            'decisions' => [
                ['index' => 0, 'choice_id' => $ibnAlJawzi->id, 'confidence' => 0.93, 'reason' => 'lineage'],
                ['index' => 1, 'choice_id' => null, 'confidence' => 0.0, 'reason' => 'different given name'],
            ],
        ]);
        $this->app->instance(AiClient::class, $fake);

        $results = app(AuthorMatcher::class)->matchMany([
            ['name' => 'أبو الفرج ابن الجوزي', 'title' => 'بستان الواعظين'],
            ['name' => 'أحمد المشيقح', 'title' => 'كتاب آخر'],
            ['name' => 'النكزاوي', 'title' => 'الاقتداء'],
        ]);

        $this->assertSame('matched', $results[0]['status']);
        $this->assertSame($ibnAlJawzi->id, $results[0]['matched']['id']);
        $this->assertSame('unmatched', $results[1]['status']);
        $this->assertSame('unmatched', $results[2]['status']);
        $this->assertCount(1, $fake->calls);
        $this->assertStringContainsString('أحمد المشيقح', $fake->calls[0]['prompt']);
        $this->assertStringContainsString('خالد المشيقح', $fake->calls[0]['prompt']);
    }

    public function test_it_finds_a_family_name_when_the_post_adds_a_nisba(): void
    {
        $author = Author::factory()->create(['display_name' => 'ابن أبي زمنين']);

        $fake = new FakeAiClient;
        $fake->queueJson([
            'decisions' => [
                ['index' => 0, 'choice_id' => $author->id, 'confidence' => 0.9, 'reason' => 'lineage'],
            ],
        ]);
        $this->app->instance(AiClient::class, $fake);

        $result = app(AuthorMatcher::class)->matchMany([
            ['name' => 'أبو عبدالله محمد بن أبي زمنين الأندلسي', 'title' => 'أصول السنة'],
        ]);

        $this->assertSame('matched', $result[0]['status']);
        $this->assertSame($author->id, $result[0]['matched']['id']);
        $this->assertStringContainsString('ابن أبي زمنين', $fake->calls[0]['prompt']);
    }

    public function test_an_author_with_no_candidates_is_unmatched_without_calling_the_model(): void
    {
        Author::factory()->create(['display_name' => 'ابن الجوزي']);

        $fake = new FakeAiClient;
        $this->app->instance(AiClient::class, $fake);

        $result = app(AuthorMatcher::class)->matchMany([
            ['name' => 'عبد الله النكزاوي', 'title' => 'الاقتداء'],
        ]);

        $this->assertSame('unmatched', $result[0]['status']);
        $this->assertNull($result[0]['matched']);
        $this->assertSame([], $fake->calls);
    }
}
