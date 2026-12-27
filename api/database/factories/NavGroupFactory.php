<?php

namespace Database\Factories;

use App\Models\NavGroup;
use App\Models\NavItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NavGroup>
 */
class NavGroupFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nav_item_id' => NavItem::factory(),
            'title' => $this->faker->words(2, true),
            'position' => 0,
        ];
    }
}
