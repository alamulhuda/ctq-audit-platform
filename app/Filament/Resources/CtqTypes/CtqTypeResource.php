<?php

namespace App\Filament\Resources\CtqTypes;

use App\Filament\Resources\CtqTypes\Pages\CreateCtqType;
use App\Filament\Resources\CtqTypes\Pages\EditCtqType;
use App\Filament\Resources\CtqTypes\Pages\ListCtqTypes;
use App\Filament\Resources\CtqTypes\Schemas\CtqTypeForm;
use App\Filament\Resources\CtqTypes\Tables\CtqTypesTable;
use App\Filament\Resources\MasterResource;
use App\Models\CtqType;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class CtqTypeResource extends MasterResource
{
    protected static ?string $model = CtqType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|\UnitEnum|null $navigationGroup = 'Master';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Tipe CTQ';

    protected static ?string $modelLabel = 'Tipe CTQ';

    protected static ?string $pluralModelLabel = 'Tipe CTQ';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return CtqTypeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CtqTypesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCtqTypes::route('/'),
            'create' => CreateCtqType::route('/create'),
            'edit' => EditCtqType::route('/{record}/edit'),
        ];
    }
}
