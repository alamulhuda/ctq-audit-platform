<?php

namespace App\Filament\Resources\Models\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ModelForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas model')
                    ->description('Nama model dipakai di picker RQC, impor TQC, dan dashboard.')
                    ->icon(Heroicon::OutlinedCube)
                    ->components([
                        TextInput::make('name')
                            ->label('Nama model')
                            ->placeholder('Nama model')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                    ]),
                Section::make('Foto')
                    ->description('Ditampilkan di dashboard Vue: pemilih model dan header dashboard.')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->components([
                        FileUpload::make('photo_path')
                            ->label('Foto model')
                            ->image()
                            ->disk('public')
                            ->directory('model-images')
                            ->visibility('public')
                            ->maxSize(4096),
                    ]),
                Section::make('Status')
                    ->description('Model nonaktif tetap menyimpan riwayat, tapi hilang dari pilihan model roving, form input, dan tab riwayat RQC.')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->components([
                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true)
                            ->required(),
                    ]),
            ]);
    }
}
