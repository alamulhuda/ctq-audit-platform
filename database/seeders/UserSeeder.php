<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Model as ProductionModel;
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
            ['nik' => '264168'],
            [
                'name' => 'Huda',
                'email' => 'huda@user.com',
                'password' => 'huda1234',
                'role' => UserRole::Admin,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $roving = User::updateOrCreate(
            ['nik' => '264169'],
            [
                'name' => 'Roving Contoh',
                'email' => 'roving@user.com',
                'password' => 'roving1234',
                'role' => UserRole::Roving,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $roving->models()->syncWithoutDetaching(
            ProductionModel::query()
                ->where('is_active', true)
                ->whereHas('processes', fn ($query) => $query->active())
                ->pluck('id')
                ->all(),
        );

        User::updateOrCreate(
            ['nik' => '264170'],
            [
                'name' => 'Auditor Contoh',
                'email' => 'auditor@user.com',
                'password' => 'auditor1234',
                'role' => UserRole::Auditor,
                'is_active' => true,
                'can_access_dashboard' => true,
                'can_access_documents' => true,
                'email_verified_at' => now(),
            ],
        );

        User::updateOrCreate(
            ['nik' => '264171'],
            [
                'name' => 'Document Contoh',
                'email' => 'document@user.com',
                'password' => 'document1234',
                'role' => UserRole::Document,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );
    }
}
