<?php

namespace App\Filament\Resources\TqcInspections\Pages;

use App\Filament\Resources\TqcInspections\RelationManagers\DefectsRelationManager;
use App\Filament\Resources\TqcInspections\TqcInspectionResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditTqcInspection extends EditRecord
{
    protected static string $resource = TqcInspectionResource::class;

    protected static ?string $title = 'Ubah data TQC';

    /**
     * @return array<int, class-string>
     */
    public function getRelationManagers(): array
    {
        return [
            DefectsRelationManager::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }
}
