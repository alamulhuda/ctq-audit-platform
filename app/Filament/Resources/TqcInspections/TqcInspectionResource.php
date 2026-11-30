<?php

namespace App\Filament\Resources\TqcInspections;

use App\Filament\Resources\TqcInspections\Pages\EditTqcInspection;
use App\Filament\Resources\TqcInspections\Pages\ListTqcInspections;
use App\Filament\Resources\TqcInspections\Pages\ViewTqcInspection;
use App\Filament\Resources\TqcInspections\Schemas\TqcInspectionForm;
use App\Filament\Resources\TqcInspections\Schemas\TqcInspectionInfolist;
use App\Filament\Resources\TqcInspections\Tables\TqcInspectionsTable;
use App\Models\TqcInspection;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model as EloquentModel;

/**
 * Data TQC hasil impor. Admin boleh mengoreksi pemeriksaan dan defect
 * langsung; koreksi tidak menimpa file sumber.
 */
class TqcInspectionResource extends Resource
{
    protected static ?string $model = TqcInspection::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|\UnitEnum|null $navigationGroup = 'TQC';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Data TQC';

    protected static ?string $modelLabel = 'Pemeriksaan TQC';

    protected static ?string $pluralModelLabel = 'Data TQC';

    protected static ?string $recordTitleAttribute = 'id';

    public static function form(Schema $schema): Schema
    {
        return TqcInspectionForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return TqcInspectionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TqcInspectionsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        if (! auth()->user()?->isAdmin()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->withSum('defects', 'qty')->withCount('defects');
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
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTqcInspections::route('/'),
            'view' => ViewTqcInspection::route('/{record}'),
            'edit' => EditTqcInspection::route('/{record}/edit'),
        ];
    }
}
