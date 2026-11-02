<?php

namespace App\Filament\Resources\RqcInspections\Pages;

use App\Filament\Resources\RqcInspections\RqcInspectionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRqcInspections extends ListRecords
{
    protected static string $resource = RqcInspectionResource::class;

    public function getTitle(): string
    {
        return auth()->user()?->isAdmin()
            ? 'Riwayat Input RQC'
            : 'Riwayat Input Saya';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Input sesi baru'),
        ];
    }
}
