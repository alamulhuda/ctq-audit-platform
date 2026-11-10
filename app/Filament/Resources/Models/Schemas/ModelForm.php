<?php

namespace App\Filament\Resources\Models\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ModelForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nama Model')
                    ->placeholder('Nama Model')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->helperText('Model nonaktif tetap menyimpan riwayat, tapi hilang dari pilihan model roving, form input, dan tab riwayat RQC.')
                    ->default(true)
                    ->required(),
            ]);
    }
}
