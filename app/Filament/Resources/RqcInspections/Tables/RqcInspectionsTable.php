<?php

namespace App\Filament\Resources\RqcInspections\Tables;

use App\Enums\UserRole;
use App\Filament\Resources\RqcInspections\RqcInspectionResource;
use App\Models\Area;
use App\Models\RqcInspection;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RqcInspectionsTable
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
                TextColumn::make('checking_time')
                    ->label('Checking Time')
                    ->formatStateUsing(fn (?string $state): string => RqcInspection::checkingTimeOptions()[$state] ?? '-'),
                TextColumn::make('cell.name')
                    ->label('Cell')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('model.name')
                    ->label('Model')
                    ->limit(30)
                    ->tooltip(fn (RqcInspection $record): string => $record->model?->name ?? '')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('areas.name')
                    ->label('Area')
                    ->state(fn (RqcInspection $record): string => $record->areas->pluck('name')->implode(', '))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->whereHas('areas', fn (Builder $query): Builder => $query->where('name', 'like', "%{$search}%")))
                    ->toggleable(),
                TextColumn::make('purchaseOrder.po_number')
                    ->label('PO')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('total_defect')
                    ->label('Total defect')
                    ->state(fn (RqcInspection $record): int => $record->total_defect)
                    ->alignCenter(),
                TextColumn::make('defect_rate')
                    ->label('Defect rate')
                    ->state(fn (RqcInspection $record): string => number_format($record->defect_rate * 100, 1).'%')
                    ->alignCenter(),
                TextColumn::make('items_count')
                    ->label('Proses')
                    ->counts('items')
                    ->alignCenter()
                    ->toggleable(),
                TextColumn::make('user.name')
                    ->label('Roving')
                    ->searchable()
                    ->sortable()
                    ->visible(fn (): bool => (bool) auth()->user()?->isAdmin()),
            ])
            ->filters([
                Filter::make('inspected_date')
                    ->label('Rentang tanggal')
                    ->schema([
                        DatePicker::make('from')->label('Dari'),
                        DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(
                            $data['from'] ?? null,
                            fn (Builder $query, string $date): Builder => $query->whereDate('inspected_date', '>=', $date),
                        )
                        ->when(
                            $data['until'] ?? null,
                            fn (Builder $query, string $date): Builder => $query->whereDate('inspected_date', '<=', $date),
                        )),
                SelectFilter::make('checking_time')
                    ->label('Checking Time')
                    ->options(RqcInspection::checkingTimeOptions()),
                SelectFilter::make('cell_id')
                    ->label('Cell')
                    ->relationship('cell', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('model_id')
                    ->label('Model')
                    ->relationship('model', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('area_ids')
                    ->label('Area')
                    ->options(fn (): array => Area::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->multiple()
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(
                            $data['values'] ?? [],
                            fn (Builder $query, array $areaIds): Builder => $query
                                ->whereHas('areas', fn (Builder $query): Builder => $query->whereIn('areas.id', $areaIds)),
                        )),
                SelectFilter::make('user_id')
                    ->label('Roving')
                    ->relationship(
                        'user',
                        'name',
                        fn (Builder $query): Builder => $query->where('role', UserRole::Roving),
                    )
                    ->searchable()
                    ->preload(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Hapus terpilih')
                        ->modalHeading('Hapus input RQC terpilih')
                        ->modalDescription('Item proses, defect, dan area dari sesi terpilih ikut terhapus. Tindakan ini tidak dapat dibatalkan.')
                        ->successNotificationTitle('Input RQC terpilih dihapus')
                        ->visible(fn (): bool => (bool) auth()->user()?->isAdmin()),
                ]),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()
                        ->label('Lihat')
                        ->url(fn (RqcInspection $record): string => RqcInspectionResource::getUrl('view', ['record' => $record])),
                    EditAction::make()
                        ->label('Edit')
                        ->url(fn (RqcInspection $record): string => RqcInspectionResource::getUrl('edit', ['record' => $record])),
                    DeleteAction::make()
                        ->label('Hapus')
                        ->requiresConfirmation()
                        ->modalHeading('Hapus input RQC')
                        ->modalDescription('Apakah Anda yakin ingin menghapus input RQC ini? Item proses, defect, dan area sesi ikut terhapus. Tindakan ini tidak dapat dibatalkan.')
                        ->successNotificationTitle('Input RQC dihapus')
                        ->color('danger')
                        ->visible(fn (): bool => (bool) auth()->user()?->isAdmin()),
                ]),
            ]);
    }
}
