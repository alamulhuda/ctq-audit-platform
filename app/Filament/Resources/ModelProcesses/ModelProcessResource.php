<?php

namespace App\Filament\Resources\ModelProcesses;

use App\Filament\Resources\MasterResource;
use App\Filament\Resources\ModelProcesses\Pages\CreateModelProcess;
use App\Filament\Resources\ModelProcesses\Pages\EditModelProcess;
use App\Filament\Resources\ModelProcesses\Pages\ListModelProcesses;
use App\Filament\Resources\ModelProcesses\RelationManagers\DefectsRelationManager;
use App\Filament\Resources\ModelProcesses\Schemas\ModelProcessForm;
use App\Filament\Resources\ModelProcesses\Tables\ModelProcessesTable;
use App\Models\ModelProcess;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ModelProcessResource extends MasterResource
{
    protected static ?string $model = ModelProcess::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = 'Setup CTQ';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Proses per Model';

    protected static ?string $modelLabel = 'Proses';

    protected static ?string $pluralModelLabel = 'Proses';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return ModelProcessForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ModelProcessesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            DefectsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListModelProcesses::route('/'),
            'create' => CreateModelProcess::route('/create'),
            'edit' => EditModelProcess::route('/{record}/edit'),
        ];
    }
}
