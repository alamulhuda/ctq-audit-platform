<?php

namespace App\Filament\Resources\ModelProcesses\Pages;

use App\Filament\Resources\ModelProcesses\ModelProcessResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListModelProcesses extends ListRecords
{
    protected static string $resource = ModelProcessResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Create Model Process')
                ->url($this->getResource()::getUrl('create'))
                ->icon('heroicon-o-plus'),
        ];
    }
}
