<?php

namespace App\Filament\Resources\Models\Schemas;

use Filament\Forms\Components\FileUpload;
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
                FileUpload::make('photo_path')
                    ->label('Foto model')
                    ->image()
                    ->disk('public')
                    ->directory('model-images')
                    ->visibility('public')
                    ->maxSize(4096)
                    ->helperText('Ditampilkan di dashboard Vue: pemilih model dan header dashboard.')
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->helperText('Model nonaktif tetap menyimpan riwayat, tapi hilang dari pilihan model roving, form input, dan tab riwayat RQC.')
                    ->default(true)
                    ->required(),
            ]);
    }
}
