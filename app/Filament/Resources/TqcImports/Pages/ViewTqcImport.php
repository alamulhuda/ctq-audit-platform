<?php

namespace App\Filament\Resources\TqcImports\Pages;

use App\Filament\Resources\TqcImports\TqcImportResource;
use Filament\Resources\Pages\ViewRecord;

class ViewTqcImport extends ViewRecord
{
    protected static string $resource = TqcImportResource::class;

    protected static ?string $title = 'Detail unggahan TQC';
}
