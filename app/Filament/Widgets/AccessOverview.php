<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Ringkasan akses: siapa yang bisa memakai panel, dashboard, dan input RQC.
 *
 * Sengaja berupa angka ringkas, bukan analitik. Klik stat membuka daftar
 * pengguna untuk tindak lanjut.
 */
class AccessOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 6;

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = 'Akses & pengguna';

    public function getDescription(): string
    {
        return 'Status akun yang bisa memakai panel admin, dashboard, dan input RQC.';
    }

    protected function getStats(): array
    {
        $counts = User::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN is_active = 1 AND role = 'admin' THEN 1 ELSE 0 END) as admin")
            ->selectRaw("SUM(CASE WHEN is_active = 1 AND role = 'roving' THEN 1 ELSE 0 END) as roving")
            ->selectRaw("SUM(CASE WHEN is_active = 1 AND role = 'auditor' THEN 1 ELSE 0 END) as auditor")
            ->selectRaw('SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active')
            ->first();

        $url = UserResource::getUrl('index');

        $total = (int) ($counts->total ?? 0);
        $active = (int) ($counts->active ?? 0);
        $inactive = max(0, $total - $active);

        return [
            Stat::make('Pengguna aktif', (string) $active)
                ->description($inactive > 0
                    ? $inactive.' dari '.$total.' akun nonaktif'
                    : $total.' akun terdaftar')
                ->descriptionIcon('heroicon-m-users')
                ->color($inactive > 0 ? 'warning' : 'success')
                ->url($url),
            Stat::make('Roving aktif', (string) ($counts->roving ?? 0))
                ->description('Input RQC lewat /rqc')
                ->descriptionIcon('heroicon-m-clipboard-document-check')
                ->color('success')
                ->url($url),
            Stat::make('Admin aktif', (string) ($counts->admin ?? 0))
                ->description('Panel Filament & seluruh dashboard')
                ->descriptionIcon('heroicon-m-shield-check')
                ->color('primary')
                ->url($url),
            Stat::make('Auditor aktif', (string) ($counts->auditor ?? 0))
                ->description('Dashboard baca-saja')
                ->descriptionIcon('heroicon-m-eye')
                ->color('info')
                ->url($url),
        ];
    }
}
