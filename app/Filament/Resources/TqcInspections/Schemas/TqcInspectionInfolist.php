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
            ->columns(5)
            ->components([
                Section::make('Pemeriksaan')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->iconColor('primary')
                    ->description('Informasi pemeriksaan')
                    ->columns(3)
                    ->columnSpan(3)
                    ->components([
                        TextEntry::make('inspected_date')
                            ->label('Tanggal')
                            ->formatStateUsing(fn ($state): string => $state?->format('d M Y') ?? '-'),
                        TextEntry::make('cell.name')
                            ->label('Cell'),
                        TextEntry::make('time_start')
                            ->icon('heroicon-o-clock')
                            ->iconColor('primary')
                            ->label('Jam mulai'),
                        TextEntry::make('time_end')
                            ->icon('heroicon-o-clock')
                            ->iconColor('primary')
                            ->label('Jam akhir')
                            ->placeholder('-'),
                        TextEntry::make('purchaseOrder.po_number')
                            ->label('PO'),
                        TextEntry::make('purchaseOrder.model.name')
                            ->badge('primary')
                            ->icon('heroicon-o-cube')
                            ->label('Model'),
                        TextEntry::make('purchaseOrder.destination')
                            ->label('Destination')
                            ->placeholder('-'),
                        TextEntry::make('seq')
                            ->label('Seq'),
                        TextEntry::make('category')
                            ->label('Kategori')
                            ->placeholder('-'),
                    ]),

                    Section::make('Ringkasan')
                        ->icon('heroicon-o-chart-bar')
                        ->iconColor('warning')
                        ->description('Ringkasan defect dan sumber data')
                        ->columns(1)
                        ->columnSpan(2)
                        ->components([
                            TextEntry::make('defects_count')
                                ->label('Baris defect')
                                ->state(fn (TqcInspection $record): int => $record->defects()->count()),
                            TextEntry::make('defects_qty')
                                ->label('Total qty defect')
                                ->badge()
                                ->color('danger')
                                ->state(fn (TqcInspection $record): int => (int) $record->defects()->sum('qty')),
                            TextEntry::make('import.file_name')
                                ->label('File impor'),
                        ]),
                Section::make('Defect')
                    ->icon('heroicon-o-exclamation-triangle')
                    ->description('Informasi defect yang ditemukan pada pemeriksaan')
                    ->iconColor('danger')
                    ->columnSpanFull()
                    ->components([
                        RepeatableEntry::make('defects')
                            ->hiddenLabel()
                            ->columns(4)
                            ->schema([
                                TextEntry::make('type')
                                    ->label('Tipe')
                                    ->placeholder('-'),
                                TextEntry::make('defect_name')
                                    ->badge('danger')
                                    ->label('Nama defect'),
                                TextEntry::make('defect_code')
                                    ->label('Kode')
                                    ->placeholder('-'),
                                TextEntry::make('qty')
                                    ->label('Qty'),
                            ]),
                    ]),
            ]);
    }
}
