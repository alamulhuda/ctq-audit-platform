<?php

namespace App\Filament\Resources\TqcInspections\Pages;

use App\Filament\Resources\TqcInspections\TqcInspectionResource;
use Filament\Resources\Pages\ListRecords;

class ListTqcInspections extends ListRecords
{
    protected static string $resource = TqcInspectionResource::class;

    protected static ?string $title = 'Data TQC';

    public function getSubheading(): ?string
    {
        return 'Satu baris = satu defect hasil impor ERP. Ubah qty/nama defect lewat aksi Ubah defect; tanggal, jam, cell, dan PO lewat aksi Header.';
    }
}
