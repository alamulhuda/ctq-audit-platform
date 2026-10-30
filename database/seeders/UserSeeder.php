<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Seed the application's users.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'huda@user.com'],
            [
                'name' => 'Huda',
                'password' => 'huda1234',
                'email_verified_at' => now(),
            ],
        );
    }
}
