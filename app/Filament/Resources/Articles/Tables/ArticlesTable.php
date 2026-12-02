<?php

namespace App\Filament\Resources\Articles\Tables;

use App\Support\MasterDeletion;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ArticlesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->checkIfRecordIsSelectableUsing(
                fn (Model $record): bool => MasterDeletion::allowed($record),
            )
            ->columns([
                TextColumn::make('code')
                    ->label('Kode artikel')
                    ->icon(Heroicon::OutlinedTag)
                    ->weight('bold')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Nama/keterangan')
                    ->placeholder('-')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('models.name')
                    ->label('Model RQC')
                    ->badge()
                    ->separator(', ')
                    ->placeholder('Belum dipetakan'),
                TextColumn::make('purchase_orders_count')
                    ->label('PO')
                    ->alignCenter()
                    ->sortable(),
                TextColumn::make('tqc_inspections_count')
                    ->label('Baris TQC')
                    ->alignCenter()
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('models')
                    ->label('Model')
                    ->relationship('models', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('is_active')
                    ->label('Status')
                    ->options([
                        '1' => 'Aktif',
                        '0' => 'Nonaktif',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (Model $record): bool => ! MasterDeletion::allowed($record))
                    ->tooltip(fn (Model $record): ?string => MasterDeletion::reason($record)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
