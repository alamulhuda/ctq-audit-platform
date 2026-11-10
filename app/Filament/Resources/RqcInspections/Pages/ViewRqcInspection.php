<?php

namespace App\Filament\Resources\RqcInspections\Pages;

use App\Filament\Resources\RqcInspections\RqcInspectionResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewRqcInspection extends ViewRecord
{
    protected static string $resource = RqcInspectionResource::class;

    public function getTitle(): string
    {
        return 'Detail Input RQC';
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->label('Koreksi')
                ->url(fn (): string => RqcInspectionResource::getUrl('edit', ['record' => $this->getRecord()])),
        ];
    }
}
