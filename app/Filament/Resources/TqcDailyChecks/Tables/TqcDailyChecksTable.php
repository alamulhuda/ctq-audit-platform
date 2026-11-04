<?php

namespace App\Filament\Resources\TqcDailyChecks\Tables;

use App\Models\TqcDailyCheck;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class TqcDailyChecksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('check_date', 'desc')
            ->columns([
                TextColumn::make('check_date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('cell.name')
                    ->label('Cell')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('model.name')
                    ->label('Model')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('target_per_hour')
                    ->label('Target/jam')
                    ->alignCenter()
                    ->toggleable(),
                TextColumn::make('hours')
                    ->label('Jam')
                    ->alignCenter()
                    ->toggleable(),
                TextColumn::make('qty_check')
                    ->label('Qty check')
                    ->alignCenter()
                    ->sortable(),
                TextColumn::make('origin')
                    ->label('Asal')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => TqcDailyCheck::originOptions()[$state] ?? $state)
                    ->color(fn (string $state): string => $state === TqcDailyCheck::ORIGIN_MANUAL ? 'warning' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('cell_id')
                    ->label('Cell')
                    ->relationship('cell', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('origin')
                    ->label('Asal')
                    ->options(TqcDailyCheck::originOptions()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }
}
