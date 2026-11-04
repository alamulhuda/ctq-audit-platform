<?php

namespace App\Filament\Resources\TqcInspections\Schemas;

use App\Models\TqcInspection;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class TqcInspectionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Pemeriksaan')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        TextEntry::make('inspected_date')
                            ->label('Tanggal')
                            ->formatStateUsing(fn ($state): string => $state?->format('d M Y') ?? '-'),
                        TextEntry::make('time_start')->label('Jam mulai'),
                        TextEntry::make('time_end')->label('Jam akhir')->placeholder('-'),
                        TextEntry::make('cell.name')->label('Cell'),
                        TextEntry::make('purchaseOrder.po_number')->label('PO'),
                        TextEntry::make('purchaseOrder.model.name')->label('Model'),
                        TextEntry::make('purchaseOrder.destination')->label('Destination')->placeholder('-'),
                        TextEntry::make('seq')->label('Seq'),
                        TextEntry::make('category')->label('Kategori')->placeholder('-'),
                        TextEntry::make('defects_count')
                            ->label('Baris defect')
                            ->state(fn (TqcInspection $record): int => $record->defects()->count()),
                        TextEntry::make('defects_qty')
                            ->label('Total qty defect')
                            ->state(fn (TqcInspection $record): int => (int) $record->defects()->sum('qty')),
                        TextEntry::make('import.file_name')->label('File impor'),
                    ]),
                Section::make('Defect')
                    ->columnSpanFull()
                    ->components([
                        RepeatableEntry::make('defects')
                            ->hiddenLabel()
                            ->columns(4)
                            ->schema([
                                TextEntry::make('type')->label('Tipe')->placeholder('-'),
                                TextEntry::make('defect_name')->label('Nama defect'),
                                TextEntry::make('defect_code')->label('Kode')->placeholder('-'),
                                TextEntry::make('qty')->label('Qty'),
                            ]),
                    ]),
            ]);
    }
}
