<?php

namespace App\Filament\Resources\Cells;

use App\Filament\Resources\Cells\Pages\CreateCell;
use App\Filament\Resources\Cells\Pages\EditCell;
use App\Filament\Resources\Cells\Pages\ListCells;
use App\Filament\Resources\Cells\Schemas\CellForm;
use App\Filament\Resources\Cells\Tables\CellsTable;
use App\Filament\Resources\MasterResource;
use App\Models\Cell;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class CellResource extends MasterResource
{
    protected static ?string $model = Cell::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|\UnitEnum|null $navigationGroup = 'Master';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Cell';

    protected static ?string $modelLabel = 'Cell';

    protected static ?string $pluralModelLabel = 'Cell';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return CellForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CellsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCells::route('/'),
            'create' => CreateCell::route('/create'),
            'edit' => EditCell::route('/{record}/edit'),
        ];
    }
}
