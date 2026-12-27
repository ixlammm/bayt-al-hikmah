<?php

namespace Database\Factories;

use App\Models\Library;
use App\Models\TelegramImport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TelegramImport>
 */
class TelegramImportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'library_id' => Library::factory(),
            'channel' => 'ilmsafi',
            'channel_title' => null,
            'status' => TelegramImport::STATUS_REVIEW,
            'requested_limit' => 30,
            'posts_scanned' => 0,
            'books_found' => 0,
            'points_spent' => 0,
            'failed_posts' => 0,
            'limit_reached' => false,
            'error' => null,
            'started_at' => now(),
            'finished_at' => now(),
        ];
    }
}
