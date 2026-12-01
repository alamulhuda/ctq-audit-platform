<?php

namespace App\Filament\Resources\TqcDailyChecks\Pages;

use App\Filament\Resources\TqcDailyChecks\TqcDailyCheckResource;
use Filament\Resources\Pages\ListRecords;

class ListTqcDailyChecks extends ListRecords
{
    protected static string $resource = TqcDailyCheckResource::class;

    protected static ?string $title = 'Kalender Produksi TQC';
}
