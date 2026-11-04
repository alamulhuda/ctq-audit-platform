<?php

namespace App\Filament\Resources\TqcDailyChecks\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Rincian defect TQC pada tanggal + cell + model baris kalender ini.
 */
class TqcDefectsRelationManager extends RelationManager
{
    protected static string $relationship = 'defects';

    protected static ?string $title = 'Defect TQC';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('inspection.time_start')
                    ->label('Jam')
                    ->placeholder('-'),
                TextColumn::make('inspection.seq')
                    ->label('Seq')
                    ->alignCenter(),
                TextColumn::make('type')
                    ->label('Tipe')
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('defect_name')
                    ->label('Nama defect')
                    ->searchable(),
                TextColumn::make('defect_code')
                    ->label('Kode')
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('qty')
                    ->label('Qty')
                    ->alignCenter(),
            ]);
    }
}
