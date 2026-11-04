<?php

namespace App\Filament\Resources\TqcDailyChecks\Pages;

use App\Filament\Resources\TqcDailyChecks\RelationManagers\TqcDefectsRelationManager;
use App\Filament\Resources\TqcDailyChecks\RelationManagers\TqcInspectionsRelationManager;
use App\Filament\Resources\TqcDailyChecks\TqcDailyCheckResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewTqcDailyCheck extends ViewRecord
{
    protected static string $resource = TqcDailyCheckResource::class;

    protected static ?string $title = 'TQC Production Calendar Details';

    /**
     * @return array<int, class-string>
     */
    public function getRelationManagers(): array
    {
        return [
            TqcInspectionsRelationManager::class,
            TqcDefectsRelationManager::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
