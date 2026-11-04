<?php

namespace App\Filament\Resources\TqcDailyChecks\Pages;

use App\Filament\Resources\TqcDailyChecks\TqcDailyCheckResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTqcDailyCheck extends CreateRecord
{
    protected static string $resource = TqcDailyCheckResource::class;

    protected static ?string $title = 'Tambah hari produksi TQC';
}
