<?php

namespace App\Filament\Resources\Models\Pages;

use App\Filament\Resources\Models\ModelResource;
use Filament\Resources\Pages\CreateRecord;

class CreateModel extends CreateRecord
{
    protected static string $resource = ModelResource::class;

    // protected function getHeaderActions(): array
    // {
    //     return [

    //     CreateAction::make()
    //         ->label('Tambah model')
    //             ->icon('heroicon-o-plus'),

    //     ];
    // }

}
