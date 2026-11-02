<?php

namespace App\Filament\Resources\RqcInspections;

use App\Filament\Resources\RqcInspections\Pages\CreateRqcInspection;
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

    protected static string|\UnitEnum|null $navigationGroup = 'Input';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Input RQC';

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

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isAdmin()) {
            return $query;
        }

        if ($user->isRoving()) {
            return $query->forUser($user);
        }

        return $query->whereRaw('1 = 0');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->isAdmin()
            || (bool) auth()->user()?->isRoving();
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canView(EloquentModel $record): bool
    {
        $user = auth()->user();

        if (! $user || ! $record instanceof RqcInspection) {
            return false;
        }

        return $user->isAdmin()
            || ($user->isRoving() && (int) $record->user_id === (int) $user->getKey());
    }

    public static function canEdit(EloquentModel $record): bool
    {
        return false;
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
            'index' => ListRqcInspections::route('/'),
            'create' => CreateRqcInspection::route('/create'),
            'view' => ViewRqcInspection::route('/{record}'),
        ];
    }
}
