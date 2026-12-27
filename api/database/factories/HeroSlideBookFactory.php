<?php

namespace Database\Factories;

use App\Models\Book;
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
            'book_id' => Book::factory(),
            'color' => '#e9ddcb',
            'rotation' => 0,
            'position' => 0,
        ];
    }
}
