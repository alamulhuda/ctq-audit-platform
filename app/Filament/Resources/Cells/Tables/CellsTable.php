<?php

namespace App\Filament\Resources\Cells\Tables;

use App\Models\Cell;
use App\Support\MasterDeletion;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CellsTable
{
    public static function configure(Table $table): Table
    {
        $factoryGroup = Group::make('factory')
            ->label('Factory')
            ->titlePrefixedWithLabel(false)
            ->getDescriptionFromRecordUsing(fn (Model $record): string => Cell::query()
                ->where('factory', $record->factory)
                ->count().' cell')
            ->collapsible();

        return $table
            ->defaultSort('name')
            ->groups([$factoryGroup])
            ->defaultGroup($factoryGroup)
            ->checkIfRecordIsSelectableUsing(
                fn (Model $record): bool => MasterDeletion::allowed($record),
            )
            ->columns([
                TextColumn::make('name')
                    ->label('Nama cell')
                    ->icon(Heroicon::OutlinedBuildingOffice2)
                    ->weight('bold')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('factory')
                    ->label('Factory')
                    ->badge()
                    ->color('gray')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('factory')
                    ->label('Factory')
                    ->options(fn (): array => Cell::query()
                        ->distinct()
                        ->orderBy('factory')
                        ->pluck('factory', 'factory')
                        ->all()),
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
