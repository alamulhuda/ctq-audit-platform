<?php

namespace App\Filament\Resources\RqcInspections;

use App\Filament\Resources\RqcInspections\Pages\CreateRqcInspection;
use App\Filament\Resources\RqcInspections\Pages\EditRqcInspection;
use App\Filament\Resources\RqcInspections\Pages\ListRqcInspections;
use App\Filament\Resources\RqcInspections\Pages\ViewRqcInspection;
use App\Filament\Resources\RqcInspections\Schemas\RqcInspectionForm;
use App\Filament\Resources\RqcInspections\Schemas\RqcInspectionInfolist;
use App\Filament\Resources\RqcInspections\Tables\RqcInspectionsTable;
use App\Models\RqcInspection;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model as EloquentModel;

class RqcInspectionResource extends Resource
{
    protected static ?string $model = RqcInspection::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'RQC';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Input Data RQC';

    protected static ?string $modelLabel = 'Input RQC';

    protected static ?string $pluralModelLabel = 'Riwayat Input RQC';

    protected static ?string $recordTitleAttribute = 'id';

    public static function form(Schema $schema): Schema
    {
        return RqcInspectionForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return RqcInspectionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RqcInspectionsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if (! $user || ! $user->isAdmin()) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->with('areas:id,name')
            ->withSum('items as items_sum_qty_check', 'qty_check');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canView(EloquentModel $record): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public static function canEdit(EloquentModel $record): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public static function canDelete(EloquentModel $record): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public static function canDeleteAny(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRqcInspections::route('/'),
            'create' => CreateRqcInspection::route('/create'),
            'view' => ViewRqcInspection::route('/{record}'),
            'edit' => EditRqcInspection::route('/{record}/edit'),
        ];
    }
}
