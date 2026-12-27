<?php

namespace Database\Factories;

use App\Models\Author;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Author>
 */
class AuthorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'display_name' => $this->faker->unique()->name(),
            'source' => null,
            'source_id' => null,
        ];
    }
}
