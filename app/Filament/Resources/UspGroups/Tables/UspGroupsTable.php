<?php

namespace App\Filament\Resources\UspGroups\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

final class UspGroupsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('model_id')
            ->columns([
                TextColumn::make('model.name')
                    ->label('Model')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Grup USP')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('processes.name')
                    ->label('Proses')
                    ->badge()
                    ->separator(', ')
                    ->limitList(3)
                    ->placeholder('Belum ada proses'),
                TextColumn::make('tqc_defects_count')
                    ->label('Defect TQC')
                    ->counts('tqcDefects')
                    ->alignCenter(),
                TextColumn::make('sort_order')
                    ->label('Urutan')
                    ->sortable()
                    ->alignCenter(),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean()
                    ->alignCenter(),
            ])
            ->filters([
                SelectFilter::make('model_id')
                    ->label('Model')
                    ->relationship('model', 'name')
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('is_active')
                    ->label('Status'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
