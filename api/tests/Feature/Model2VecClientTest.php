<?php

namespace Tests\Feature;

use App\Exceptions\EmbeddingException;
use App\Services\Embeddings\EmbeddingClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Model2VecClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'embeddings.url' => 'http://embeddings.test:8091',
            'embeddings.token' => 'secret',
            'embeddings.model' => 'minishlab/potion-multilingual-128M',
            'embeddings.dimensions' => 3,
            'embeddings.timeout' => 5,
        ]);
    }

    public function test_it_embeds_texts_through_the_local_service(): void
    {
        Http::fake([
            '*' => Http::response([
                'model' => 'minishlab/potion-multilingual-128M',
                'dimensions' => 3,
                'vectors' => [[0.1, 0.2, 0.3]],
            ]),
        ]);

        $vectors = app(EmbeddingClient::class)->embed(['ابن الجوزي', '']);

        $this->assertSame([[0.1, 0.2, 0.3]], $vectors);

        Http::assertSent(function ($request) {
            return $request->url() === 'http://embeddings.test:8091/embed'
                && $request->hasHeader('Authorization', 'Bearer secret')
                && $request['texts'] === ['ابن الجوزي'];
        });
    }

    public function test_it_rejects_a_wrong_model_or_dimension(): void
    {
        Http::fake(['*' => Http::response([
            'model' => 'some-other-model',
            'dimensions' => 3,
            'vectors' => [[0.1, 0.2, 0.3]],
        ])]);

        $this->expectException(EmbeddingException::class);
        app(EmbeddingClient::class)->embed(['ابن الجوزي']);
    }

    public function test_it_reports_an_unavailable_service(): void
    {
        Http::fake(['*' => Http::response([], 500)]);

        try {
            app(EmbeddingClient::class)->embed(['ابن الجوزي']);
            $this->fail('A failed service should throw.');
        } catch (EmbeddingException $exception) {
            $this->assertSame(EmbeddingException::UNAVAILABLE, $exception->errorCode);
        }
    }
}
