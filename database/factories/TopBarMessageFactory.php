<?php

namespace Database\Factories;

use App\Models\TopBarMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TopBarMessage>
 */
class TopBarMessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'content' => '<strong>'.$this->faker->words(3, true).'</strong>',
            'is_active' => true,
            'position' => 0,
        ];
    }
}
