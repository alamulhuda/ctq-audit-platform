<?php

namespace App\Filament\Resources\TqcImports\Pages;

use App\Filament\Resources\TqcImports\TqcImportResource;
use Filament\Resources\Pages\ListRecords;

class ListTqcImports extends ListRecords
{
    protected static string $resource = TqcImportResource::class;

    protected static ?string $title = 'Riwayat Unggah TQC';
}
