<?php

namespace App\Filament\Resources\CtqTypes\Pages;

use App\Filament\Resources\CtqTypes\CtqTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCtqTypes extends ListRecords
{
    protected static string $resource = CtqTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
