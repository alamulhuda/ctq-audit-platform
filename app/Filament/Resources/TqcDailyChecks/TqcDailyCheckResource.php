<?php

namespace App\Filament\Resources\TqcDailyChecks;

use App\Filament\Resources\TqcDailyChecks\Pages\CreateTqcDailyCheck;
use App\Filament\Resources\TqcDailyChecks\Pages\EditTqcDailyCheck;
use App\Filament\Resources\TqcDailyChecks\Pages\ListTqcDailyChecks;
use App\Filament\Resources\TqcDailyChecks\Pages\ViewTqcDailyCheck;
use App\Filament\Resources\TqcDailyChecks\Schemas\TqcDailyCheckForm;
use App\Filament\Resources\TqcDailyChecks\Schemas\TqcDailyCheckInfolist;
use App\Filament\Resources\TqcDailyChecks\Tables\TqcDailyChecksTable;
use App\Models\TqcDailyCheck;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model as EloquentModel;

/**
 * Kalender produksi TQC: penyebut per cell per tanggal (target/jam x jam kerja).
 *
 * Isinya tanggal yang benar-benar berproduksi. Hari jeda tidak boleh dicatat
 * karena akan menggelembungkan penyebut. Baris manual tidak ditimpa impor.
 */
class TqcDailyCheckResource extends Resource
{
    protected static ?string $model = TqcDailyCheck::class;

        protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|\UnitEnum|null $navigationGroup = 'Setup CTQ';

    protected static ?int $navigationSort = 2;

        protected static ?string $navigationLabel = 'TQC Production Calendar';

        protected static ?string $modelLabel = 'TQC Production Calendar';

        protected static ?string $pluralModelLabel = 'TQC Production Calendar';

    protected static ?string $recordTitleAttribute = 'id';

    public static function form(Schema $schema): Schema
    {
        return TqcDailyCheckForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return TqcDailyCheckInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TqcDailyChecksTable::configure($table);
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
        return static::canViewAny();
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
            'index' => ListTqcDailyChecks::route('/'),
            'create' => CreateTqcDailyCheck::route('/create'),
            'view' => ViewTqcDailyCheck::route('/{record}'),
            'edit' => EditTqcDailyCheck::route('/{record}/edit'),
        ];
    }
}
