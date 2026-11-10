<?php

namespace App\Filament\Resources\Settings\Pages;

use App\Filament\Resources\Settings\SettingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListSettings extends ListRecords
{
    protected static string $resource = SettingResource::class;

    protected static ?string $title = 'Parameter Sistem';

    public function getSubheading(): string
    {
        return 'Nilai domain aplikasi: sampel RQC, jam kerja TQC, dan parameter lain yang dipakai perhitungan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah parameter')
                ->icon(Heroicon::OutlinedPlus),
        ];
    }
}
