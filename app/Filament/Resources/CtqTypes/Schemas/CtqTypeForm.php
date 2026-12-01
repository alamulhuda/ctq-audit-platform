<?php

namespace App\Filament\Resources\CtqTypes\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class CtqTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas tipe CTQ')
                    ->description('Tipe CTQ dipasang pada setiap proses dan menjadi snapshot di sesi RQC.')
                    ->icon(Heroicon::OutlinedTag)
                    ->components([
                        TextInput::make('name')
                            ->label('Nama tipe CTQ')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                    ]),
            ]);
    }
}
