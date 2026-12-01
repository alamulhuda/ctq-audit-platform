<?php

namespace App\Filament\Resources\TqcImports;

use App\Filament\Resources\TqcImports\Pages\ListTqcImports;
use App\Filament\Resources\TqcImports\Pages\ViewTqcImport;
use App\Filament\Resources\TqcImports\Schemas\TqcImportInfolist;
use App\Filament\Resources\TqcImports\Tables\TqcImportsTable;
use App\Models\TqcImport;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model as EloquentModel;

/**
 * Riwayat unggahan TQC beserta baris yang gagal.
 */
class TqcImportResource extends Resource
{
    protected static ?string $model = TqcImport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|\UnitEnum|null $navigationGroup = 'TQC';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Riwayat Unggah TQC';

    protected static ?string $modelLabel = 'Riwayat Unggah TQC';

    protected static ?string $pluralModelLabel = 'Riwayat Unggah TQC';

    protected static ?string $recordTitleAttribute = 'file_name';

    public static function infolist(Schema $schema): Schema
    {
        return TqcImportInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TqcImportsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        if (! auth()->user()?->isAdmin()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->with('user');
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
        return false;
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
            'index' => ListTqcImports::route('/'),
            'view' => ViewTqcImport::route('/{record}'),
        ];
    }
}
