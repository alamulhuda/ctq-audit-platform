<?php

namespace App\Filament\Resources\TqcInspections\Pages;

use App\Filament\Resources\TqcInspections\TqcInspectionResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewTqcInspection extends ViewRecord
{
    protected static string $resource = TqcInspectionResource::class;

    protected static ?string $title = 'Detail pemeriksaan TQC';

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
