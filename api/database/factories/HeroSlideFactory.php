<?php

namespace Database\Factories;

use App\Models\HeroSlide;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HeroSlide>
 */
class HeroSlideFactory extends Factory
{
    public function definition(): array
    {
        return [
            'theme' => 'sage',
            'eyebrow' => $this->faker->optional()->words(2, true),
            'title' => $this->faker->words(3, true),
            'subtitle' => $this->faker->optional()->sentence(),
            'note' => null,
            'cta' => $this->faker->optional()->words(2, true),
            'href' => '#',
            'is_visible' => true,
            'position' => 0,
        ];
    }
}
