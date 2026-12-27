<?php

namespace Database\Factories;

use App\Models\Library;
use App\Models\TelegramImport;
use App\Models\TelegramImportBook;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TelegramImportBook>
 */
class TelegramImportBookFactory extends Factory
{
    public function definition(): array
    {
        return [
            'telegram_import_id' => TelegramImport::factory(),
            'library_id' => Library::factory(),
            'channel' => 'ilmsafi',
            'message_id' => $this->faker->unique()->numberBetween(1, 99999),
            'book_index' => 0,
            'message_url' => 'https://t.me/ilmsafi/1',
            'posted_at' => now(),
            'source_text' => 'عنوان كتاب تأليف مؤلف',
            'title' => $this->faker->sentence(3),
            'volumes_count' => 1,
            'paper_quality' => null,
            'verifier' => null,
            'publisher' => null,
            'price' => null,
            'details' => null,
            'category_id' => null,
            'author_matches' => [],
            'cover_path' => null,
            'status' => TelegramImportBook::STATUS_EXTRACTED,
            'book_id' => null,
        ];
    }
}
