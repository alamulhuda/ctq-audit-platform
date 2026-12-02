<?php

namespace App\Filament\Resources\PurchaseOrders\Tables;

use App\Models\PurchaseOrder;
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

class PurchaseOrdersTable
{
    public static function configure(Table $table): Table
    {
        $modelGroup = Group::make('model_id')
            ->label('Model')
            ->titlePrefixedWithLabel(false)
            ->getTitleFromRecordUsing(fn (Model $record): string => $record->model?->name ?? 'Tanpa model')
            ->getDescriptionFromRecordUsing(function (Model $record): string {
                $orders = PurchaseOrder::query()->where('model_id', $record->model_id);

                return $orders->count().' PO · qty order '.number_format((int) $orders->sum('qty_order'));
            })
            ->collapsible();

        return $table
            ->defaultSort('po_number')
            ->groups([$modelGroup])
            ->defaultGroup($modelGroup)
            ->checkIfRecordIsSelectableUsing(
                fn (Model $record): bool => MasterDeletion::allowed($record),
            )
            ->columns([
                TextColumn::make('po_number')
                    ->label('Nomor PO')
                    ->icon(Heroicon::OutlinedTruck)
                    ->weight('bold')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('model.name')
                    ->label('Model')
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('article')
                    ->label('Artikel')
                    ->state(fn (PurchaseOrder $record): ?string => $record->articleMaster?->code ?? $record->article)
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('pwi_no')
                    ->label('PWI No')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('qty_order')
                    ->label('Qty order')
                    ->numeric()
                    ->suffix(' pcs')
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('destination')
                    ->label('Destination')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('updated_at')
                    ->label('Diperbarui')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('model_id')
                    ->label('Model')
                    ->relationship('model', 'name')
                    ->searchable()
                    ->preload(),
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
