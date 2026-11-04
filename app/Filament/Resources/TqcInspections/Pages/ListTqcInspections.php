<?php

namespace App\Filament\Resources\TqcInspections\Pages;

use App\Filament\Resources\TqcInspections\TqcInspectionResource;
use Filament\Resources\Pages\ListRecords;

class ListTqcInspections extends ListRecords
{
    protected static string $resource = TqcInspectionResource::class;

    protected static ?string $title = 'Data TQC';
}
