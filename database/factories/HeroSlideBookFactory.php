<?php

namespace Database\Factories;

use App\Models\HeroSlide;
use App\Models\HeroSlideBook;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HeroSlideBook>
 */
class HeroSlideBookFactory extends Factory
{
    public function definition(): array
    {
        return [
            'hero_slide_id' => HeroSlide::factory(),
            'title' => $this->faker->optional()->words(2, true),
            'image' => 'https://placehold.co/300x450/e9ddcb/5c4a33?text=Book',
            'color' => '#e9ddcb',
            'rotation' => 0,
            'position' => 0,
        ];
    }
}
