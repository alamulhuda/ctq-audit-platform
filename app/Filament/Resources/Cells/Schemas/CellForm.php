<?php

namespace App\Filament\Resources\Cells\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rules\Unique;

class CellForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas cell')
                    ->description('Nama cell unik dalam satu factory.')
                    ->icon(Heroicon::OutlinedBuildingOffice2)
                    ->columns(2)
                    ->components([
                        TextInput::make('factory')
                            ->label('Factory')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('name')
                            ->label('Nama cell')
                            ->required()
                            ->maxLength(255)
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('factory', $get('factory')),
                            ),
                    ]),
            ]);
    }
}
