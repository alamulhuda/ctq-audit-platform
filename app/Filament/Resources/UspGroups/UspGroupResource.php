<?php

namespace App\Filament\Resources\UspGroups;

use App\Filament\Resources\MasterResource;
use App\Filament\Resources\UspGroups\Pages\CreateUspGroup;
use App\Filament\Resources\UspGroups\Pages\EditUspGroup;
use App\Filament\Resources\UspGroups\Pages\ListUspGroups;
use App\Filament\Resources\UspGroups\Schemas\UspGroupForm;
use App\Filament\Resources\UspGroups\Tables\UspGroupsTable;
use App\Models\UspGroup;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class UspGroupResource extends MasterResource
{
    protected static ?string $model = UspGroup::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|\UnitEnum|null $navigationGroup = 'Setup CTQ';

    protected static ?int $navigationSort = -2;

    protected static ?string $navigationLabel = 'USP';

    protected static ?string $modelLabel = 'Grup USP';

    protected static ?string $pluralModelLabel = 'Grup USP';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return UspGroupForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UspGroupsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUspGroups::route('/'),
            'create' => CreateUspGroup::route('/create'),
            'edit' => EditUspGroup::route('/{record}/edit'),
        ];
    }
}
