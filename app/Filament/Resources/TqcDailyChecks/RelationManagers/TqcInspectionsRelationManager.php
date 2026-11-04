<?php

namespace App\Filament\Resources\TqcDailyChecks\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pemeriksaan TQC pada tanggal + cell + model baris kalender ini.
 */
class TqcInspectionsRelationManager extends RelationManager
{
    protected static string $relationship = 'inspections';

    protected static ?string $title = 'Pemeriksaan TQC';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->withCount('defects')
                ->withSum('defects', 'qty'))
            ->defaultSort('time_start')
            ->columns([
                TextColumn::make('time_start')
                    ->label('Jam mulai')
                    ->sortable(),
                TextColumn::make('time_end')
                    ->label('Jam akhir')
                    ->placeholder('-'),
                TextColumn::make('seq')
                    ->label('Seq')
                    ->alignCenter(),
                TextColumn::make('category')
                    ->label('Kategori')
                    ->placeholder('-'),
                TextColumn::make('defects_count')
                    ->label('Jenis defect')
                    ->alignCenter(),
                TextColumn::make('defects_sum_qty')
                    ->label('Qty defect')
                    ->alignCenter(),
                TextColumn::make('import.file_name')
                    ->label('File impor')
                    ->placeholder('-')
                    ->toggleable(),
            ]);
    }
}
