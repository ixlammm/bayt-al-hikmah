<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        User::updateOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@bayt-al-hikmah.test')],
            [
                'name' => env('ADMIN_NAME', 'Site Admin'),
                'password' => env('ADMIN_PASSWORD', 'password'),
                'role' => User::ROLE_ADMIN,
                'permissions' => [],
                'is_active' => true,
            ]
        );

        $this->call(SiteContentSeeder::class);
        $this->call(CatalogueSeeder::class);
    }
}
