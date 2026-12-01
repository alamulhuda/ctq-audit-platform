<?php

namespace App\Filament\Resources\ModelProcesses\Tables;

use App\Models\ModelProcess;
use App\Support\MasterDeletion;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ModelProcessesTable
{
    private static function modelSummary(Model $record): string
    {
        $processes = ModelProcess::query()
            ->where('model_id', $record->model_id)
            ->get(['is_active', 'is_usp', 'area_id']);

        return $processes->count().' proses · '
            .$processes->pluck('area_id')->unique()->count().' area · '
            .$processes->where('is_active', true)->count().' aktif';
    }

    public static function configure(Table $table): Table
    {
        $modelGroup = Group::make('model_id')
            ->label('Model')
            ->titlePrefixedWithLabel(false)
            ->getTitleFromRecordUsing(fn (Model $record): string => $record->model?->name ?? 'Tanpa model')
            ->getDescriptionFromRecordUsing(fn (Model $record): string => self::modelSummary($record))
            ->collapsible();

        return $table
            ->defaultSort('model.name')
            ->groups([$modelGroup])
            ->defaultGroup($modelGroup)
            ->columns([
                TextColumn::make('model.name')
                    ->label('Model')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('area.name')
                    ->label('Area')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('gray'),
                TextColumn::make('name')
                    ->label('Nama proses')
                    ->searchable()
                    ->sortable()
                    ->description(fn (ModelProcess $record): ?string => $record->is_usp ? 'USP' : null),
                TextColumn::make('ctqType.name')
                    ->label('Tipe CTQ')
                    ->sortable()
                    ->badge()
                    ->color('gray')
                    ->toggleable(),
                TextColumn::make('qty_check_default')
                    ->label('Qty check')
                    ->suffix(' pcs')
                    ->alignCenter(),
                TextColumn::make('sort_order')
                    ->label('Urutan')
                    ->alignCenter()
                    ->sortable(),
                TextColumn::make('defects_count')
                    ->label('Defect')
                    ->counts('defects')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray')
                    ->alignCenter(),
                IconColumn::make('is_usp')
                    ->label('USP')
                    ->boolean()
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
                SelectFilter::make('area_id')
                    ->label('Area')
                    ->relationship('area', 'name')
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('is_active')
                    ->label('Status aktif'),
                TernaryFilter::make('is_usp')
                    ->label('USP'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (Model $record): bool => ! MasterDeletion::allowed($record))
                    ->tooltip(fn (Model $record): ?string => MasterDeletion::reason($record)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('activate')
                        ->label('Aktifkan')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->action(fn ($records) => $records->each->update(['is_active' => true]))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('deactivate')
                        ->label('Nonaktifkan')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->action(fn ($records) => $records->each->update(['is_active' => false]))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords(fn (Model $record): bool => MasterDeletion::allowed($record)),
                ]),
            ]);
    }
}
