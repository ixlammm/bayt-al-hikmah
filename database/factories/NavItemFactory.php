<?php

namespace Database\Factories;

use App\Models\NavItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NavItem>
 */
class NavItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'label' => $this->faker->unique()->words(2, true),
            'href' => null,
            'is_visible' => true,
            'position' => 0,
        ];
    }
}
