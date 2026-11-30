<?php

namespace App\Filament\Resources\TqcInspections\Tables;

use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TqcInspectionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('inspected_date', 'desc')
            ->columns([
                TextColumn::make('inspected_date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('time_start')
                    ->label('Jam')
                    ->sortable(),
                TextColumn::make('cell.name')
                    ->label('Cell')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('purchaseOrder.po_number')
                    ->label('PO')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('purchaseOrder.model.name')
                    ->label('Model')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('category')
                    ->label('Kategori')
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('seq')
                    ->label('Seq')
                    ->alignCenter()
                    ->toggleable(),
                TextColumn::make('defects_count')
                    ->label('Defect')
                    ->alignCenter(),
                TextColumn::make('defects_sum_qty')
                    ->label('Qty defect')
                    ->alignCenter(),
            ])
            ->filters([
                Filter::make('inspected_date')
                    ->label('Rentang tanggal')
                    ->form([
                        DatePicker::make('from')->label('Dari'),
                        DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date): Builder => $q->whereDate('inspected_date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date): Builder => $q->whereDate('inspected_date', '<=', $date))),
                SelectFilter::make('cell_id')
                    ->label('Cell')
                    ->relationship('cell', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('purchase_order_id')
                    ->label('PO')
                    ->relationship('purchaseOrder', 'po_number')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }
}
