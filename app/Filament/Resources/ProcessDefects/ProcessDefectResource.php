<?php

namespace App\Filament\Resources\ProcessDefects;

use App\Filament\Resources\MasterResource;
use App\Filament\Resources\ProcessDefects\Pages\CreateProcessDefect;
use App\Filament\Resources\ProcessDefects\Pages\EditProcessDefect;
use App\Filament\Resources\ProcessDefects\Pages\ListProcessDefects;
use App\Filament\Resources\ProcessDefects\Schemas\ProcessDefectForm;
use App\Filament\Resources\ProcessDefects\Tables\ProcessDefectsTable;
use App\Models\ProcessDefect;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ProcessDefectResource extends MasterResource
{
    protected static ?string $model = ProcessDefect::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Defect per Proses';

    protected static ?string $modelLabel = 'Defect';

    protected static ?string $pluralModelLabel = 'Defect';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return ProcessDefectForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProcessDefectsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProcessDefects::route('/'),
            'create' => CreateProcessDefect::route('/create'),
            'edit' => EditProcessDefect::route('/{record}/edit'),
        ];
    }
}
