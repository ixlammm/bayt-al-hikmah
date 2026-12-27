<?php

namespace Database\Factories;

use App\Models\Library;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Library>
 */
class LibraryFactory extends Factory
{
    public function definition(): array
    {
        $name = $this->faker->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.$this->faker->unique()->numberBetween(1, 9999),
            'picture' => null,
            'banner' => null,
            'has_physical_location' => false,
            'physical_location' => null,
            'email' => null,
            'phone' => null,
            'show_contact_details' => false,
            'is_verified' => false,
            'is_partner' => false,
            'points_balance' => 0,
        ];
    }
}
