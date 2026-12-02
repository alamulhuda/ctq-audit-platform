<?php

namespace App\Filament\Resources\UspGroups\Pages;

use App\Filament\Resources\UspGroups\UspGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListUspGroups extends ListRecords
{
    protected static string $resource = UspGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah grup USP'),
        ];
    }
}
