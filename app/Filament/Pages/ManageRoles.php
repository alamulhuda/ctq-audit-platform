<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Models\User;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Referensi peran. Peran adalah enum tetap, bukan tabel, jadi halaman ini
 * hanya-baca dan menjelaskan hak akses tiap peran.
 */
class ManageRoles extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'User Management';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Role';

    protected static ?string $title = 'Peran dan Hak Akses';

    protected static ?string $slug = 'roles';

    protected string $view = 'filament.pages.roles';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function getSubheading(): string
    {
        return 'Peran bersifat tetap. Ubah peran pengguna di menu Pengguna.';
    }

    /**
     * @return array<int, array{label: string, value: string, description: string, access: array<int, string>, users: int}>
     */
    public function getRoles(): array
    {
        return collect(UserRole::cases())
            ->map(fn (UserRole $role): array => [
                'label' => $role->label(),
                'value' => $role->value,
                'description' => match ($role) {
                    UserRole::Admin => 'Mengelola setup, input, dan data. Satu-satunya peran yang bisa membuka panel admin.',
                    UserRole::Roving => 'Mengisi RQC dan melihat riwayat sesinya sendiri lewat halaman /rqc.',
                    UserRole::Auditor => 'Membaca dashboard tanpa bisa membuat, mengubah, atau menghapus data.',
                },
                'access' => array_values(array_filter([
                    $role->canAccessPanel() ? 'Panel admin /admin' : null,
                    $role->canAccessDashboard() ? 'Dashboard auditor /' : null,
                    $role === UserRole::Roving ? 'Input RQC /rqc' : null,
                ])),
                'users' => User::query()->where('role', $role->value)->count(),
            ])
            ->all();
    }
}
