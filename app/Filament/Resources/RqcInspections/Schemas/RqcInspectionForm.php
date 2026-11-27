<?php

namespace App\Filament\Resources\RqcInspections\Schemas;

use App\Enums\UserRole;
use App\Models\CtqType;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\User;
use App\Support\RqcSetup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class RqcInspectionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Informasi Sesi')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        Select::make('user_id')
                            ->label('Roving')
                            ->options(fn (?RqcInspection $record): array => User::query()
                                ->where(function ($query) use ($record): void {
                                    $query->where(function ($query): void {
                                        $query->where('role', UserRole::Roving)->where('is_active', true);
                                    });

                                    if ($record?->user_id) {
                                        $query->orWhere('id', $record->user_id);
                                    }
                                })
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get, ?RqcInspection $record, ?int $state): void {
                                if ($record !== null || blank($state)) {
                                    return;
                                }

                                $modelId = $get('model_id');

                                $stillAssigned = filled($modelId)
                                    && ProductionModel::query()
                                        ->whereKey($modelId)
                                        ->whereHas('rovers', fn ($rovers) => $rovers->whereKey($state))
                                        ->exists();

                                if ($stillAssigned) {
                                    return;
                                }

                                $set('model_id', null);
                                $set('purchase_order_id', null);
                                $set('items', []);
                            })
                            ->helperText('Sesi dicatat atas nama roving ini, bukan atas nama Anda.'),
                        DatePicker::make('inspected_date')
                            ->label('Tanggal')
                            ->default(today())
                            ->required(),
                        Select::make('checking_time')
                            ->label('Checking Time')
                            ->options(RqcInspection::checkingTimeOptions())
                            ->required(),
                        Select::make('cell_id')
                            ->label('Cell')
                            ->relationship('cell', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make('model_id')
                            ->label('Model')
                            ->options(function (Get $get, ?RqcInspection $record): array {
                                $rovingId = $get('user_id');

                                if (blank($rovingId) && ! $record?->model_id) {
                                    return [];
                                }

                                return ProductionModel::query()
                                    ->where(function ($query) use ($rovingId, $record): void {
                                        if (filled($rovingId)) {
                                            $query->where(function ($query) use ($rovingId): void {
                                                $query->where('is_active', true)
                                                    ->whereHas('rovers', fn ($rovers) => $rovers->whereKey($rovingId));
                                            });
                                        }

                                        if ($record?->model_id) {
                                            $query->orWhere('id', $record->model_id);
                                        }
                                    })
                                    ->orderBy('name')
                                    ->pluck('name', 'id')
                                    ->all();
                            })
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->disabledOn('edit')
                            ->dehydrated()
                            ->helperText(fn (Get $get): string => blank($get('user_id'))
                                ? 'Pilih roving terlebih dahulu. Hanya model yang ditugaskan ke roving itu yang muncul.'
                                : 'Hanya model yang ditugaskan ke roving ini. Model dikunci saat koreksi.')
                            ->afterStateUpdated(function (Set $set): void {
                                $set('area_ids', []);
                                $set('purchase_order_id', null);
                                $set('items', []);
                            }),
                        Select::make('purchase_order_id')
                            ->label('PO')
                            ->options(fn (Get $get): array => self::purchaseOrderOptions(
                                $get('model_id') ? (int) $get('model_id') : null
                            ))
                            ->searchable()
                            ->required()
                            ->live()
                            ->disabled(fn (Get $get): bool => blank($get('model_id')))
                            ->helperText(fn (Get $get): ?string => blank($get('model_id'))
                                ? 'Pilih model terlebih dahulu.'
                                : null)
                            ->getSearchResultsUsing(fn (string $search, Get $get): array => self::purchaseOrderOptions(
                                $get('model_id') ? (int) $get('model_id') : null,
                                $search,
                            ))
                            ->getOptionLabelUsing(function (?string $value): ?string {
                                $purchaseOrder = PurchaseOrder::query()->find($value);

                                return $purchaseOrder
                                    ? trim("{$purchaseOrder->po_number} — {$purchaseOrder->article}")
                                    : null;
                            })
                            ->afterStateUpdated(function (Get $get, Set $set, ?RqcInspection $record): void {
                                if ($record !== null) {
                                    return;
                                }

                                $set('items', RqcSetup::mergeFormItems(
                                    $get('items') ?? [],
                                    $get('model_id') ? (int) $get('model_id') : null,
                                    $get('area_ids') ?? [],
                                ));
                            }),
                        Placeholder::make('article')
                            ->label('Article')
                            ->content(fn (Get $get): string => PurchaseOrder::query()
                                ->find($get('purchase_order_id'))
                                ?->article ?? '-'),
                        Placeholder::make('qty_order')
                            ->label('Qty order')
                            ->content(fn (Get $get): string => (string) (PurchaseOrder::query()
                                ->find($get('purchase_order_id'))
                                ?->qty_order ?? '-')),
                        Select::make('area_ids')
                            ->label('Area')
                            ->multiple()
                            ->options(fn (Get $get, ?RqcInspection $record): array => self::areaOptions(
                                $get('model_id') ? (int) $get('model_id') : null,
                                $record,
                            ))
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->helperText('Satu sesi boleh mencakup beberapa area. Area bisa ditambah atau dihapus saat koreksi.')
                            ->afterStateUpdated(function (Get $get, Set $set, ?RqcInspection $record): void {
                                if ($record !== null && blank($get('items'))) {
                                    return;
                                }

                                $set('items', RqcSetup::mergeFormItems(
                                    $get('items') ?? [],
                                    $get('model_id') ? (int) $get('model_id') : $record?->model_id,
                                    $get('area_ids') ?? [],
                                ));
                            }),
                        Textarea::make('note')
                            ->label('Catatan')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make('Proses dan defect per area')
                    ->description('Setiap proses diberi label area asalnya. Qty defect dan proses bisa dikoreksi; qty check mengikuti setup CTQ dan tidak bisa diubah dari sini. Mengubah proses akan memuat ulang daftar defect proses tersebut. Total sampel sesi mengikuti jumlah qty check seluruh proses dari area yang dipilih.')
                    ->columnSpanFull()
                    ->components([
                        Placeholder::make('session_sample')
                            ->label('Sampel sesi')
                            ->content(fn (Get $get): string => collect($get('items') ?? [])
                                ->sum(fn (mixed $item): int => is_array($item) ? (int) ($item['qty_check'] ?? 0) : 0).' pcs')
                            ->visible(fn (Get $get): bool => filled($get('items')))
                            ->columnSpanFull(),

                        Repeater::make('items')
                            ->label('Proses per area')
                            ->addable()
                            ->deletable()
                            ->reorderable()
                            ->collapsible()
                            ->itemLabel(function (Get $get): string {
                                $process = ModelProcess::query()
                                    ->with('area:id,name')
                                    ->find($get('model_process_id'));
                                $name = ($process?->name ?? 'Proses').($process?->is_usp ? ' · USP' : '');
                                $areaName = $process?->area?->name ?? 'Tanpa Area';

                                return "[{$areaName}] {$name}";
                            })
                            ->schema([
                                Hidden::make('ctq_type_id'),
                                Hidden::make('qty_check'),
                                Placeholder::make('area_display')
                                    ->label('Area')
                                    ->content(fn (Get $get): string => ModelProcess::query()
                                        ->with('area:id,name')
                                        ->find($get('model_process_id'))
                                        ?->area?->name ?? '-'),
                                Select::make('model_process_id')
                                    ->label('Proses')
                                    ->options(function (Get $get): array {
                                        $modelId = $get('../../model_id');
                                        $areaIds = $get('../../area_ids') ?? [];

                                        if (blank($modelId)) {
                                            return [];
                                        }

                                        $options = ModelProcess::query()
                                            ->with('area:id,name')
                                            ->where('model_id', $modelId)
                                            ->active()
                                            ->when(
                                                $areaIds !== [],
                                                fn ($query) => $query->whereIn('area_id', $areaIds),
                                            )
                                            ->orderBy('name')
                                            ->get()
                                            ->mapWithKeys(fn (ModelProcess $process): array => [
                                                $process->getKey() => trim(
                                                    ($process->area?->name ? "{$process->area->name} · " : '').$process->name,
                                                ),
                                            ])
                                            ->all();

                                        $currentId = (int) $get('model_process_id');

                                        if ($currentId && ! array_key_exists($currentId, $options)) {
                                            $current = ModelProcess::query()
                                                ->with('area:id,name')
                                                ->find($currentId);

                                            if ($current) {
                                                $options[$currentId] = trim(
                                                    ($current->area?->name ? "{$current->area->name} · " : '').$current->name,
                                                );
                                            }
                                        }

                                        return $options;
                                    })
                                    ->required()
                                    ->searchable()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, ?int $state): void {
                                        if (blank($state)) {
                                            $set('ctq_type_id', null);
                                            $set('defects', []);

                                            return;
                                        }

                                        $process = ModelProcess::query()
                                            ->with(['defects' => fn ($query) => $query->active()])
                                            ->find($state);

                                        if (! $process) {
                                            return;
                                        }

                                        $set('ctq_type_id', $process->ctq_type_id);
                                        $set('qty_check', $process->qty_check_default);
                                        $set('defects', $process->defects
                                            ->mapWithKeys(fn (ProcessDefect $defect): array => [
                                                (int) $defect->getKey() => [
                                                    'process_defect_id' => $defect->getKey(),
                                                    'qty' => 0,
                                                    'photo' => null,
                                                    'action_plan' => null,
                                                    'photo_action_plan' => null,
                                                    'stop_line_duration' => null,
                                                    'root_cause' => null,
                                                    'corrective' => null,
                                                ],
                                            ])
                                            ->all());
                                    }),
                                Placeholder::make('ctq_type')
                                    ->label('Tipe CTQ')
                                    ->content(fn (Get $get): string => CtqType::query()
                                        ->find($get('ctq_type_id'))
                                        ?->name ?? '-'),
                                Placeholder::make('qty_check_display')
                                    ->label('Qty check')
                                    ->content(fn (Get $get): string => (string) ($get('qty_check') ?? '-'))
                                    ->helperText('Mengikuti setup CTQ; ubah di setup proses.'),
                                Placeholder::make('is_usp_display')
                                    ->label('USP')
                                    ->content(fn (Get $get): string => ModelProcess::query()
                                        ->find($get('model_process_id'))
                                        ?->is_usp ? 'Ya' : 'Tidak'),
                                Placeholder::make('qty_defect_display')
                                    ->label('Qty defect')
                                    ->content(fn (Get $get): string => (string) collect($get('defects') ?? [])
                                        ->sum(fn (array $defect): int => (int) ($defect['qty'] ?? 0))),
                                Placeholder::make('defect_rate_display')
                                    ->label('Defect rate')
                                    ->content(function (Get $get): string {
                                        $qtyCheck = (int) ($get('qty_check') ?? 0);
                                        $qtyDefect = (int) collect($get('defects') ?? [])
                                            ->sum(fn (array $defect): int => (int) ($defect['qty'] ?? 0));

                                        return $qtyCheck > 0
                                            ? number_format(($qtyDefect / $qtyCheck) * 100, 1).'%'
                                            : '-';
                                    }),
                                Repeater::make('defects')
                                    ->label('Defect')
                                    ->addable(false)
                                    ->deletable(false)
                                    ->reorderable(false)
                                    ->columns(2)
                                    ->columnSpanFull()
                                    ->schema([
                                        Hidden::make('process_defect_id'),
                                        Placeholder::make('name')
                                            ->label('Nama defect')
                                            ->content(fn (Get $get): string => ProcessDefect::query()
                                                ->find($get('process_defect_id'))
                                                ?->name ?? '-'),
                                        TextInput::make('qty')
                                            ->label('Qty defect')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(0)
                                            ->default(0)
                                            ->live(),
                                        FileUpload::make('photo')
                                            ->label('Foto defect')
                                            ->image()
                                            ->disk('public')
                                            ->directory('rqc/defect-photos')
                                            ->maxSize(5120)
                                            ->visible(fn (Get $get): bool => (int) ($get('qty') ?? 0) > 0),
                                        FileUpload::make('photo_action_plan')
                                            ->label('Foto action plan')
                                            ->image()
                                            ->disk('public')
                                            ->directory('rqc/action-plan-photos')
                                            ->maxSize(5120)
                                            ->visible(fn (Get $get): bool => (int) ($get('qty') ?? 0) > 0),
                                        Textarea::make('action_plan')
                                            ->label('Action plan')
                                            ->rows(2)
                                            ->required(fn (Get $get): bool => (int) ($get('qty') ?? 0) > 0)
                                            ->visible(fn (Get $get): bool => (int) ($get('qty') ?? 0) > 0)
                                            ->columnSpanFull(),
                                        TextInput::make('stop_line_duration')
                                            ->label('Durasi stop line')
                                            ->maxLength(255)
                                            ->visible(fn (Get $get): bool => (int) ($get('qty') ?? 0) > 0),
                                        Textarea::make('root_cause')
                                            ->label('Root cause')
                                            ->rows(2)
                                            ->required(fn (Get $get): bool => (int) ($get('qty') ?? 0) > 0)
                                            ->visible(fn (Get $get): bool => (int) ($get('qty') ?? 0) > 0)
                                            ->columnSpanFull(),
                                        Textarea::make('corrective')
                                            ->label('Corrective')
                                            ->rows(2)
                                            ->visible(fn (Get $get): bool => (int) ($get('qty') ?? 0) > 0)
                                            ->columnSpanFull(),
                                    ]),
                            ])
                            ->columns(2)
                            ->columnSpanFull()
                            ->visible(fn (Get $get): bool => filled($get('model_id')) && count($get('area_ids') ?? []) > 0),
                        Placeholder::make('setup_hint')
                            ->content('Belum ada proses. Pilih PO dan area yang sudah punya setup CTQ.')
                            ->visible(fn (Get $get): bool => blank($get('model_id')) || count($get('area_ids') ?? []) === 0),
                    ]),
            ]);
    }

    /**
     * @return array<int, string>
     */
    protected static function areaOptions(?int $modelId, ?RqcInspection $record = null): array
    {
        $modelId ??= $record?->model_id;

        if (! $modelId) {
            return [];
        }

        $selectedIds = $record
            ? $record->areas()->pluck('areas.id')->all()
            : [];

        return RqcSetup::areas((int) $modelId, $selectedIds)
            ->mapWithKeys(fn ($area): array => [$area->id => $area->name])
            ->all();
    }

    /**
     * PO options for the selected model. This is also the initial list shown
     * when the dropdown opens, because Filament only queries search results
     * once the user types.
     *
     * @return array<int, string>
     */
    protected static function purchaseOrderOptions(?int $modelId, ?string $search = null): array
    {
        if (! $modelId) {
            return [];
        }

        return PurchaseOrder::query()
            ->where('model_id', $modelId)
            ->when(filled($search), fn ($query) => $query->where(function ($query) use ($search): void {
                $query
                    ->where('po_number', 'like', "%{$search}%")
                    ->orWhere('article', 'like', "%{$search}%");
            }))
            ->orderBy('po_number')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (PurchaseOrder $purchaseOrder): array => [
                $purchaseOrder->getKey() => trim("{$purchaseOrder->po_number} — {$purchaseOrder->article}"),
            ])
            ->all();
    }
}
