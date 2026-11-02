<?php

namespace App\Filament\Resources\ProcessDefects\Pages;

use App\Filament\Resources\ProcessDefects\ProcessDefectResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditProcessDefect extends EditRecord
{
    protected static string $resource = ProcessDefectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
