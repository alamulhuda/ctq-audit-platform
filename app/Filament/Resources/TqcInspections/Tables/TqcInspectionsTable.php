<?php

namespace App\Filament\Resources\TqcInspections\Tables;

use App\Filament\Resources\TqcInspections\Schemas\TqcDefectForm;
use App\Models\Article;
use App\Models\Cell;
use App\Models\Model as ProductionModel;
use App\Models\PurchaseOrder;
use App\Models\TqcDefect;
use App\Models\TqcInspection;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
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
            ->defaultSort('source_date', 'desc')
            ->recordUrl(null)
            ->columns([
                TextColumn::make('source_date')
                    ->label('Tanggal')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('source_time')
                    ->label('Jam')
                    ->state(fn (TqcDefect $record): string => TqcInspection::hourFrom($record->source_time) ?? '-')
                    ->alignCenter(),
                TextColumn::make('source_cell')
                    ->label('Cell')
                    ->description(fn (TqcDefect $record): ?string => $record->source_building ?: null)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        'cells.name',
                        'like',
                        "%{$search}%",
                    ))
                    ->sortable(),
                TextColumn::make('source_model')
                    ->label('Model RQC')
                    ->description(fn (TqcDefect $record): ?string => $record->source_article ?: null)
                    ->placeholder('-')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        fn (Builder $query) => $query
                            ->where('assigned_models.name', 'like', "%{$search}%")
                            ->orWhere('po_models.name', 'like', "%{$search}%"),
                    ))
                    ->sortable(),
                TextColumn::make('source_po')
                    ->label('PO')
                    ->description(fn (TqcDefect $record): string => trim('Seq '.$record->source_seq.' · '.($record->source_category ?? ''), ' ·'))
                    ->fontFamily('mono')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        'purchase_orders.po_number',
                        'like',
                        "%{$search}%",
                    ))
                    ->sortable(),
                TextColumn::make('defect_name')
                    ->label('Nama defect')
                    ->description(fn (TqcDefect $record): ?string => $record->defect_code ?: null)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('qty')
                    ->label('Qty')
                    ->alignCenter()
                    ->weight('semibold')
                    ->sortable(),
                TextColumn::make('source_category')
                    ->label('Kategori')
                    ->placeholder('-')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source_building')
                    ->label('Building')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source_destination')
                    ->label('Destination')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source_article')
                    ->label('Artikel')
                    ->placeholder('-')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(
                        fn (Builder $query) => $query
                            ->where('articles.code', 'like', "%{$search}%")
                            ->orWhere('purchase_orders.article', 'like', "%{$search}%"),
                    ))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source_seq')
                    ->label('Seq')
                    ->alignCenter()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('defect_code')
                    ->label('Kode')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('inspected_date')
                    ->label('Rentang tanggal')
                    ->form([
                        DatePicker::make('from')->label('Dari'),
                        DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date): Builder => $q->whereDate('tqc_inspections.inspected_date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date): Builder => $q->whereDate('tqc_inspections.inspected_date', '<=', $date))),
                SelectFilter::make('cell_id')
                    ->label('Cell')
                    ->options(fn (): array => Cell::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['value'] ?? null, fn (Builder $q, $cellId): Builder => $q->where('tqc_inspections.cell_id', $cellId))),
                SelectFilter::make('model_id')
                    ->label('Model RQC')
                    ->options(fn (): array => ProductionModel::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['value'] ?? null, fn (Builder $q, $modelId): Builder => $q->where(function (Builder $q) use ($modelId): void {
                            $q->where('article_model.model_id', $modelId)
                                ->orWhere(function (Builder $q) use ($modelId): void {
                                    $q->whereNull('tqc_inspections.article_id')
                                        ->where('purchase_orders.model_id', $modelId);
                                });
                        }))),
                SelectFilter::make('article_id')
                    ->label('Artikel')
                    ->options(fn (): array => Article::query()->orderBy('code')->pluck('code', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['value'] ?? null, fn (Builder $q, $articleId): Builder => $q->where('tqc_inspections.article_id', $articleId))),
                SelectFilter::make('category')
                    ->label('Kategori')
                    ->options(fn (): array => TqcInspection::query()
                        ->whereNotNull('category')
                        ->where('category', '!=', '')
                        ->distinct()
                        ->orderBy('category')
                        ->pluck('category', 'category')
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['value'] ?? null, fn (Builder $q, $category): Builder => $q->where('tqc_inspections.category', $category))),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()
                        ->label('Ubah defect')
                        ->form(fn ($schema) => TqcDefectForm::configure($schema)),
                    self::inspectionAction(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Koreksi tanggal, jam, cell, PO, seq, dan kategori pemeriksaan induk.
     */
    private static function inspectionAction(): Action
    {
        return Action::make('inspection')
            ->label('Header')
            ->icon('heroicon-o-pencil-square')
            ->modalHeading(fn (TqcDefect $record): string => 'Pemeriksaan · '.($record->inspection?->cell?->name ?? '-'))
            ->modalDescription('Tanggal, jam, cell, PO, seq, dan kategori dipakai bersama oleh semua defect pada pemeriksaan ini.')
            ->fillForm(fn (TqcDefect $record): array => [
                'inspected_date' => $record->inspection?->inspected_date?->toDateString(),
                'time_start' => $record->inspection?->time_start,
                'cell_id' => $record->inspection?->cell_id,
                'purchase_order_id' => $record->inspection?->purchase_order_id,
                'seq' => $record->inspection?->seq,
                'category' => $record->inspection?->category,
            ])
            ->form([
                DatePicker::make('inspected_date')
                    ->label('Tanggal')
                    ->required(),
                TextInput::make('time_start')
                    ->label('Jam (kode ERP)')
                    ->helperText('Contoh A008 = 08:00. Dipakai sebagai kunci pemeriksaan.')
                    ->maxLength(8)
                    ->required(),
                // Record tabel adalah TqcDefect, jadi relasi cell/PO milik
                // pemeriksaan induk diambil lewat opsi, bukan relationship().
                Select::make('cell_id')
                    ->label('Cell')
                    ->options(fn (): array => Cell::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->required(),
                Select::make('purchase_order_id')
                    ->label('PO')
                    ->options(fn (): array => PurchaseOrder::query()
                        ->with('model:id,name')
                        ->orderBy('po_number')
                        ->get()
                        ->mapWithKeys(fn (PurchaseOrder $order): array => [
                            $order->getKey() => $order->po_number.' · '.($order->model?->name ?? '-'),
                        ])
                        ->all())
                    ->searchable()
                    ->required(),
                TextInput::make('seq')
                    ->label('Seq')
                    ->integer()
                    ->minValue(0)
                    ->required(),
                TextInput::make('category')
                    ->label('Kategori')
                    ->maxLength(255),
            ])
            ->action(function (TqcDefect $record, array $data): void {
                $inspection = $record->inspection;

                if ($inspection === null) {
                    return;
                }

                $purchaseOrder = PurchaseOrder::query()->find($data['purchase_order_id'], ['id', 'article_id']);
                $poChanged = (int) $inspection->purchase_order_id !== (int) $data['purchase_order_id'];
                $articleId = $poChanged || $inspection->article_id === null
                    ? $purchaseOrder?->article_id
                    : $inspection->article_id;

                $duplicate = TqcInspection::query()
                    ->whereKeyNot($inspection->getKey())
                    ->whereDate('inspected_date', $data['inspected_date'])
                    ->where('time_start', $data['time_start'])
                    ->where('cell_id', $data['cell_id'])
                    ->where('purchase_order_id', $data['purchase_order_id'])
                    ->where('seq', $data['seq'])
                    ->when(
                        $articleId === null,
                        fn (Builder $query) => $query->whereNull('article_id'),
                        fn (Builder $query) => $query->where('article_id', $articleId),
                    )
                    ->exists();

                if ($duplicate) {
                    Notification::make()
                        ->title('Pemeriksaan sudah ada')
                        ->body('Kombinasi tanggal, jam, cell, PO, artikel, dan seq ini sudah dipakai.')
                        ->danger()
                        ->send();

                    return;
                }

                $inspection->update([
                    'inspected_date' => $data['inspected_date'],
                    'time_start' => $data['time_start'],
                    'cell_id' => $data['cell_id'],
                    'purchase_order_id' => $data['purchase_order_id'],
                    'article_id' => $articleId,
                    'seq' => $data['seq'],
                    'category' => $data['category'],
                ]);

                Notification::make()
                    ->title('Pemeriksaan diperbarui')
                    ->success()
                    ->send();
            });
    }
}
