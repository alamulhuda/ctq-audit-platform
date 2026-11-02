<?php

namespace App\Filament\Resources\ModelProcesses\Pages;

use App\Filament\Resources\ModelProcesses\ModelProcessResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditModelProcess extends EditRecord
{
    protected static string $resource = ModelProcessResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
