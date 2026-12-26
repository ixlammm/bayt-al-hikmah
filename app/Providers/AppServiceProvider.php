<?php

namespace App\Providers;

use App\Services\Ai\AiClient;
use App\Services\Ai\DeepSeekClient;
use App\Services\Ai\FallbackAiClient;
use App\Services\Ai\GeminiClient;
use App\Services\Covers\CoverMatcher;
use App\Services\Covers\CoverNormalizer;
use App\Services\Covers\HttpCoverMatcher;
use App\Services\Covers\HttpCoverNormalizer;
use App\Services\Covers\PartnerStoreSearch;
use App\Services\Covers\StoreSearch;
use App\Services\Embeddings\EmbeddingClient;
use App\Services\Embeddings\Model2VecClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AiClient::class, fn () => new FallbackAiClient(
            $this->app->make(DeepSeekClient::class),
            $this->app->make(GeminiClient::class),
            'ai.gemini.key',
        ));
        $this->app->bind(CoverMatcher::class, HttpCoverMatcher::class);
        $this->app->bind(CoverNormalizer::class, HttpCoverNormalizer::class);
        $this->app->bind(StoreSearch::class, PartnerStoreSearch::class);
        $this->app->bind(EmbeddingClient::class, Model2VecClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
