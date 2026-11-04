<?php

namespace App\Filament\Resources\TqcDailyChecks\Schemas;

use App\Models\TqcDailyCheck;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class TqcDailyCheckInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('TQC Denominator')
                    ->columns(3)
                    ->columnSpanFull()
                    ->components([
                        TextEntry::make('check_date')
                            ->label('Date')
                            ->formatStateUsing(fn ($state): string => $state?->format('d M Y') ?? '-'),
                        TextEntry::make('cell.name')->label('Cell'),
                        TextEntry::make('model.name')->label('Model'),
                        TextEntry::make('target_per_hour')->label('Target per Hour'),
                        TextEntry::make('hours')->label('Working Hours'),
                        TextEntry::make('qty_check')->label('Check Quantity'),
                        TextEntry::make('origin')
                            ->label('Origin')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => TqcDailyCheck::originOptions()[$state] ?? $state)
                            ->color(fn (string $state): string => $state === TqcDailyCheck::ORIGIN_MANUAL ? 'warning' : 'gray'),
                        TextEntry::make('updated_at')
                            ->label('Updated At')
                            ->dateTime('d M Y H:i'),
                    ]),
                Section::make('Related TQC Data')
                    ->description('Inspections and defects for the above date, cell, and model.')
                    ->columns(4)
                    ->columnSpanFull()
                    ->components([
                        TextEntry::make('inspections_count')
                            ->label('Inspections')
                            ->state(fn (TqcDailyCheck $record): int => $record->inspections()->count()),
                        TextEntry::make('defects_count')
                            ->label('Defect Rows')
                            ->state(fn (TqcDailyCheck $record): int => $record->defects()->count()),
                        TextEntry::make('defect_qty')
                            ->label('Defect Quantity')
                            ->state(fn (TqcDailyCheck $record): int => (int) $record->defects()->sum('qty')),
                        TextEntry::make('defect_rate')
                            ->label('Defect Rate')
                            ->state(function (TqcDailyCheck $record): string {
                                if ((int) $record->qty_check <= 0) {
                                    return '-';
                                }

                                $rate = (int) $record->defects()->sum('qty') / (int) $record->qty_check;

                                return number_format($rate * 100, 2).'%';
                            }),
                    ]),
            ]);
    }
}
