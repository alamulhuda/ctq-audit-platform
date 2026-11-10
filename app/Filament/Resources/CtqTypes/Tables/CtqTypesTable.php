<?php

namespace App\Filament\Resources\CtqTypes\Tables;

use App\Support\MasterDeletion;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CtqTypesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->checkIfRecordIsSelectableUsing(
                fn (Model $record): bool => MasterDeletion::allowed($record),
            )
            ->columns([
                TextColumn::make('name')
                    ->label('Nama tipe CTQ')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('processes_count')
                    ->label('Jumlah proses')
                    ->counts('processes')
                    ->alignCenter(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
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
