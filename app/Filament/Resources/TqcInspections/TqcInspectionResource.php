<?php

namespace App\Filament\Resources\TqcInspections;

use App\Filament\Resources\TqcInspections\Pages\ListTqcInspections;
use App\Filament\Resources\TqcInspections\Tables\TqcInspectionsTable;
use App\Models\TqcDefect;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Support\Facades\DB;

/**
 * Data TQC datar: satu baris = satu defect hasil impor ERP.
 *
 * Baris disusun dari `tqc_defects` yang di-join ke pemeriksaannya, supaya
 * admin melihat dan mengoreksi data persis seperti file sumber.
 */
class TqcInspectionResource extends Resource
{
    protected static ?string $model = TqcDefect::class;

    protected static ?string $slug = 'tqc-inspections';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|\UnitEnum|null $navigationGroup = 'TQC';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Data TQC';

    protected static ?string $modelLabel = 'Defect TQC';

    protected static ?string $pluralModelLabel = 'Data TQC';

    protected static ?string $recordTitleAttribute = 'defect_name';

    public static function table(Table $table): Table
    {
        return TqcInspectionsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->join('tqc_inspections', 'tqc_inspections.id', '=', 'tqc_defects.tqc_inspection_id')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'tqc_inspections.purchase_order_id')
            ->leftJoin('articles', 'articles.id', '=', 'tqc_inspections.article_id')
            ->leftJoin('article_model', 'article_model.article_id', '=', 'tqc_inspections.article_id')
            ->leftJoin('models as assigned_models', 'assigned_models.id', '=', 'article_model.model_id')
            ->leftJoin('models as po_models', 'po_models.id', '=', 'purchase_orders.model_id')
            ->join('cells', 'cells.id', '=', 'tqc_inspections.cell_id')
            ->select([
                'tqc_defects.*',
                'tqc_inspections.inspected_date as source_date',
                'tqc_inspections.time_start as source_time',
                'tqc_inspections.seq as source_seq',
                'tqc_inspections.category as source_category',
                'cells.name as source_cell',
                'cells.factory as source_building',
                'purchase_orders.po_number as source_po',
                'purchase_orders.destination as source_destination',
                DB::raw('COALESCE(assigned_models.name, po_models.name) as source_model'),
                DB::raw('COALESCE(articles.code, purchase_orders.article) as source_article'),
            ]);
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public static function canView(EloquentModel $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(EloquentModel $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(EloquentModel $record): bool
    {
        return static::canViewAny();
    }

    public static function canDeleteAny(): bool
    {
        return static::canViewAny();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTqcInspections::route('/'),
        ];
    }
}
