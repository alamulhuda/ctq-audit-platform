<?php

namespace App\Filament\Resources\UspGroups\Schemas;

use App\Models\Model as ProductionModel;
use App\Support\DefectName;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Unique;

/**
 * Form grup USP yang dipakai tab USP di halaman Model dan resource USP.
 * Model hanya ditampilkan saat form dibuka dari resource (bukan dari satu
 * model), supaya tab di halaman Model tetap ringkas.
 */
final class UspGroupForm
{
    public static function configure(Schema $schema, ?ProductionModel $ownerModel = null): Schema
    {
        $fields = [];

        if ($ownerModel === null) {
            $fields[] = Select::make('model_id')
                ->label('Model')
                ->relationship('model', 'name')
                ->searchable()
                ->preload()
                ->required()
                ->live();
        }

        $fields[] = TextInput::make('name')
            ->label('Nama grup')
            ->required()
            ->maxLength(255)
            ->unique(
                ignoreRecord: true,
                modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                    ->where('model_id', $ownerModel?->getKey() ?? $get('model_id')),
            );

        $fields[] = TextInput::make('sort_order')
            ->label('Urutan tab')
            ->numeric()
            ->integer()
            ->minValue(0)
            ->default(0)
            ->required();

        $fields[] = Toggle::make('is_active')
            ->label('Aktif')
            ->default(true)
            ->required();

        return $schema
            ->components([
                Section::make('Grup USP')
                    ->icon(Heroicon::OutlinedTag)
                    ->columns(3)
                    ->components($fields),
                Section::make('Proses')
                    ->icon(Heroicon::OutlinedWrenchScrewdriver)
                    ->components([
                        Select::make('processes')
                            ->label('Proses dalam grup')
                            ->relationship(
                                'processes',
                                'name',
                                modifyQueryUsing: function (Builder $query, Select $component, Get $get) use ($ownerModel): Builder {
                                    $modelId = $ownerModel?->getKey() ?? $get('model_id');
                                    $group = $component->getRecord();

                                    return $query
                                        ->when(
                                            $modelId,
                                            fn (Builder $query, int $id) => $query->where('model_id', $id),
                                            fn (Builder $query) => $query->whereRaw('1 = 0'),
                                        )
                                        ->where(function (Builder $query) use ($group): void {
                                            $query->whereNull('usp_group_id');

                                            if ($group?->getKey()) {
                                                $query->orWhere('usp_group_id', $group->getKey());
                                            }
                                        });
                                },
                            )
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->helperText('Satu proses hanya boleh masuk satu grup USP.'),
                    ]),
                Section::make('Defect TQC terkait')
                    ->description('Pilih defect TQC dari data model ini. Satu grup boleh punya beberapa defect.')
                    ->icon(Heroicon::OutlinedBugAnt)
                    ->components([
                        Repeater::make('tqcDefects')
                            ->relationship()
                            ->label('Defect TQC')
                            ->addActionLabel('Tambah defect TQC')
                            ->defaultItems(0)
                            ->columns(2)
                            ->schema([
                                Select::make('defect_name')
                                    ->label('Nama defect TQC')
                                    ->options(function (Get $get) use ($ownerModel): array {
                                        $modelId = $ownerModel?->getKey() ?? (int) $get('../../model_id');
                                        $options = self::tqcDefectOptions($modelId);
                                        $current = trim((string) ($get('defect_name') ?? ''));

                                        if ($current !== '' && ! array_key_exists($current, $options)) {
                                            $options[$current] = $current;
                                        }

                                        return $options;
                                    })
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, Get $get, ?string $state) use ($ownerModel): void {
                                        $modelId = $ownerModel?->getKey() ?? (int) $get('../../model_id');
                                        $set('defect_code', self::tqcDefectCode($modelId, $state));
                                    })
                                    ->helperText('Defect TQC yang diimpor untuk model ini. Jika kosong, impor TQC dulu.'),
                                TextInput::make('defect_code')
                                    ->label('Kode defect')
                                    ->readOnly()
                                    ->dehydrated()
                                    ->afterStateHydrated(function (TextInput $component, ?string $state, Get $get) use ($ownerModel): void {
                                        if (filled($state)) {
                                            return;
                                        }

                                        $modelId = $ownerModel?->getKey() ?? (int) $get('../../model_id');
                                        $component->state(self::tqcDefectCode($modelId, $get('defect_name')));
                                    })
                                    ->helperText('Terisi otomatis dari defect yang dipilih.'),
                            ]),
                    ]),
            ]);
    }

    /**
     * Opsi dropdown defect TQC milik satu model.
     *
     * @return array<string, string>
     */
    public static function tqcDefectOptions(?int $modelId): array
    {
        if (! $modelId) {
            return [];
        }

        return DB::table('tqc_defects')
            ->join('tqc_inspections', 'tqc_inspections.id', '=', 'tqc_defects.tqc_inspection_id')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'tqc_inspections.purchase_order_id')
            ->where('purchase_orders.model_id', $modelId)
            ->select('tqc_defects.defect_name', 'tqc_defects.defect_code')
            ->distinct()
            ->orderBy('tqc_defects.defect_name')
            ->get()
            ->mapWithKeys(function (object $row): array {
                $label = $row->defect_name;

                if (filled($row->defect_code)) {
                    $label .= " ({$row->defect_code})";
                }

                return [$row->defect_name => $label];
            })
            ->all();
    }

    /**
     * Kode defect TQC untuk nama terpilih. Null bila tidak ada atau ambigu.
     */
    public static function tqcDefectCode(?int $modelId, ?string $name): ?string
    {
        if (! $modelId || blank($name)) {
            return null;
        }

        $codes = DB::table('tqc_defects')
            ->join('tqc_inspections', 'tqc_inspections.id', '=', 'tqc_defects.tqc_inspection_id')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'tqc_inspections.purchase_order_id')
            ->where('purchase_orders.model_id', $modelId)
            ->whereRaw('LOWER(TRIM(tqc_defects.defect_name)) = ?', [DefectName::normalize($name)])
            ->whereNotNull('tqc_defects.defect_code')
            ->distinct()
            ->pluck('tqc_defects.defect_code');

        return $codes->count() === 1 ? $codes->first() : null;
    }
}
