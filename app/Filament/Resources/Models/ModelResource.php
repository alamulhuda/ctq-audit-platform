<?php

namespace App\Filament\Resources\Models;

use App\Filament\Resources\MasterResource;
use App\Filament\Resources\Models\Pages\CreateModel;
use App\Filament\Resources\Models\Pages\EditModel;
use App\Filament\Resources\Models\Pages\ListModels;
use App\Filament\Resources\Models\RelationManagers\CellsRelationManager;
use App\Filament\Resources\Models\RelationManagers\ProcessesRelationManager;
use App\Filament\Resources\Models\RelationManagers\UspGroupsRelationManager;
use App\Filament\Resources\Models\Schemas\ModelForm;
use App\Filament\Resources\Models\Tables\ModelsTable;
use App\Models\Model;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ModelResource extends MasterResource
{
    protected static ?string $model = Model::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|\UnitEnum|null $navigationGroup = 'Master';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Model';

    protected static ?string $modelLabel = 'Model';

    protected static ?string $pluralModelLabel = 'Model';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return ModelForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ModelsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ProcessesRelationManager::class,
            UspGroupsRelationManager::class,
            CellsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListModels::route('/'),
            'create' => CreateModel::route('/create'),
            'edit' => EditModel::route('/{record}/edit'),
        ];
    }
}
