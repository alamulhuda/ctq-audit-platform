<?php

namespace App\Filament\Resources\ProcessDefects\Pages;

use App\Filament\Resources\ProcessDefects\ProcessDefectResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProcessDefects extends ListRecords
{
    protected static string $resource = ProcessDefectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
