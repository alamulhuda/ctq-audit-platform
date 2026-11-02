<?php

namespace App\Filament\Resources\CtqTypes\Pages;

use App\Filament\Resources\CtqTypes\CtqTypeResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditCtqType extends EditRecord
{
    protected static string $resource = CtqTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
