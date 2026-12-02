<?php

namespace App\Filament\Resources\UspGroups\Pages;

use App\Filament\Resources\UspGroups\UspGroupResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditUspGroup extends EditRecord
{
    protected static string $resource = UspGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
