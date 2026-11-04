<?php

namespace App\Filament\Resources\TqcDailyChecks\Pages;

use App\Filament\Resources\TqcDailyChecks\TqcDailyCheckResource;
use Filament\Resources\Pages\EditRecord;

class EditTqcDailyCheck extends EditRecord
{
    protected static string $resource = TqcDailyCheckResource::class;

    protected static ?string $title = 'Ubah hari produksi TQC';
}
