<?php

namespace App\Filament\Resources\Settings\Pages;

use App\Filament\Resources\Settings\SettingResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Icons\Heroicon;

class CreateSetting extends CreateRecord
{
    protected static string $resource = SettingResource::class;

    protected static ?string $title = 'Tambah Parameter';

    public function getSubheading(): string
    {
        return 'Gunakan key yang jelas dan nilai JSON yang valid.';
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->label('Simpan parameter')
            ->icon(Heroicon::OutlinedCheck);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Parameter disimpan';
    }
}
