<?php

namespace Database\Factories;

use App\Models\NavGroup;
use App\Models\NavLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NavLink>
 */
class NavLinkFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nav_group_id' => NavGroup::factory(),
            'label' => $this->faker->words(2, true),
            'href' => null,
            'position' => 0,
        ];
    }
}
