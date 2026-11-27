<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\Category;
use App\Models\Library;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Book>
 */
class BookFactory extends Factory
{
    public function definition(): array
    {
        return [
            'library_id' => Library::factory(),
            'category_id' => Category::factory(),
            'title' => $this->faker->sentence(3),
            'volumes_count' => $this->faker->numberBetween(1, 12),
            'paper_quality' => $this->faker->optional()->randomElement(['ممتازة', 'جيدة', 'شاموا']),
            'verifier' => $this->faker->optional()->name(),
            'details' => $this->faker->optional()->paragraph(),
            'book_index' => $this->faker->optional()->paragraph(),
        ];
    }
}
