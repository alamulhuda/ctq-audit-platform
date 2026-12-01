<?php

namespace App\Filament\Resources\Areas\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class AreaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas area')
                    ->description('Area dipakai sebagai pengelompokan proses di setup model dan input RQC.')
                    ->icon(Heroicon::OutlinedMapPin)
                    ->components([
                        TextInput::make('name')
                            ->label('Nama area')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                    ]),
            ]);
    }
}
