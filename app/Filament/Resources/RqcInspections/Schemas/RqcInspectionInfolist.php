<?php

namespace App\Filament\Resources\RqcInspections\Schemas;

use App\Models\RqcInspection;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class RqcInspectionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(5)
            ->components([
                Section::make('Informasi Sesi')
                    ->columns(3)
                    ->description('Informasi sesi')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->iconColor('primary')
                    ->columnSpan(3)
                    ->components([
                        TextEntry::make('user.name')
                            ->icon('heroicon-o-user')
                            ->iconColor('primary')

                            ->label('Roving'),
                        TextEntry::make('inspected_date')
                            ->icon('heroicon-o-calendar')
                            ->label('Tanggal')
                            ->formatStateUsing(fn ($state): string => $state?->format('d M Y') ?? '-'),
                        TextEntry::make('checking_time')
                            ->icon('heroicon-o-clock')
                            ->label('Checking Time')
                            ->formatStateUsing(fn (?string $state): string => RqcInspection::checkingTimeOptions()[$state] ?? '-'),
                        TextEntry::make('cell.name')->label('Cell'),
                        TextEntry::make('model.name')->label('Model'),
                        TextEntry::make('areas.name')
                            ->label('Area')
                            ->state(fn (RqcInspection $record): string => $record->areas->pluck('name')->implode(', ')),
                        TextEntry::make('purchaseOrder.po_number')->label('PO'),
                        TextEntry::make('purchaseOrder.article')->label('Article'),
                        TextEntry::make('purchaseOrder.qty_order')->label('Qty order'),
                        TextEntry::make('total_defect')
                            ->label('Total defect')
                            ->state(fn (RqcInspection $record): int => $record->total_defect),
                        TextEntry::make('sample_size')
                            ->label('Total sampel (pcs)')
                            ->state(fn (RqcInspection $record): int => $record->sample_size),

                        TextEntry::make('note')
                            ->label('Catatan')
                            ->formatStateUsing(fn (?string $state): string => $state ?: '-')
                            ->columnSpanFull(),
                    ]),
                Section::make('Hasil inspeksi')
                    ->columns(2)
                    ->columnSpan(2)
                    ->description('Hasil inspeksi dan ringkasan defect')
                    ->icon('heroicon-o-chart-bar')
                    ->iconColor('warning')
                    ->components([
                        TextEntry::make('defect_rate')
                            ->label('Defect rate')
                            ->state(fn (RqcInspection $record): string => number_format($record->defect_rate * 100, 1).'%'),
                        TextEntry::make('pass_rate')
                            ->label('Pass rate')
                            ->state(fn (RqcInspection $record): string => number_format($record->pass_rate * 100, 1).'%'),
                    ]),
                Section::make('Proses dan defect')
                    ->columnSpanFull()
                    ->components([
                        RepeatableEntry::make('items')
                            ->hiddenLabel()
                            ->columns(5)
                            ->schema([
                                TextEntry::make('process.area.name')->label('Area'),
                                TextEntry::make('process.name')->label('Proses'),
                                TextEntry::make('ctqType.name')->label('Tipe CTQ'),
                                TextEntry::make('qty_check')->label('Qty check'),
                                TextEntry::make('qty_defect')->label('Qty defect'),
                                RepeatableEntry::make('defects')
                                    ->label('Defect')
                                    ->columns(2)
                                    ->columnSpanFull()
                                    ->schema([
                                        TextEntry::make('processDefect.name')->label('Nama defect'),
                                        TextEntry::make('qty')->label('Qty'),
                                        TextEntry::make('root_cause')
                                            ->label('Root cause')
                                            ->formatStateUsing(fn (?string $state): string => $state ?: '-'),
                                        TextEntry::make('action_plan')
                                            ->label('Action plan')
                                            ->formatStateUsing(fn (?string $state): string => $state ?: '-'),
                                        TextEntry::make('stop_line_duration')
                                            ->label('Durasi stop line')
                                            ->formatStateUsing(fn (?string $state): string => $state ?: '-'),
                                        TextEntry::make('corrective')
                                            ->label('Corrective')
                                            ->formatStateUsing(fn (?string $state): string => $state ?: '-'),
                                        ImageEntry::make('photo')
                                            ->label('Foto defect')
                                            ->disk('public')
                                            ->height(100),
                                        ImageEntry::make('photo_action_plan')
                                            ->label('Foto action plan')
                                            ->disk('public')
                                            ->height(100),
                                    ]),
                            ]),
                    ]),
            ]);
    }
}
