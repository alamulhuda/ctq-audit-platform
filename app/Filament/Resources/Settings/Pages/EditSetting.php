<?php

namespace App\Filament\Resources\Settings\Pages;

use App\Filament\Resources\Settings\SettingResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditSetting extends EditRecord
{
    protected static string $resource = SettingResource::class;

    protected static ?string $title = 'Ubah Parameter';

    public function getSubheading(): string
    {
        return 'Key tidak dapat diubah. Perubahan nilai langsung dipakai aplikasi setelah disimpan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->label('Hapus')
                ->icon(Heroicon::OutlinedTrash),
        ];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()
            ->label('Simpan perubahan')
            ->icon(Heroicon::OutlinedCheck);
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Parameter diperbarui';
    }
}
