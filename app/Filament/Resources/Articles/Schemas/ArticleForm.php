<?php

namespace App\Filament\Resources\Articles\Schemas;

use App\Models\Model as ProductionModel;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ArticleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas artikel')
                    ->description('Kode artikel unik dan hanya boleh menempel ke satu model RQC.')
                    ->icon(Heroicon::OutlinedTag)
                    ->columns(2)
                    ->components([
                        TextInput::make('code')
                            ->label('Kode artikel')
                            ->placeholder('LA0078')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->helperText('Kode dari file TQC/ERP. Huruf besar dan spasi dirapikan otomatis.'),
                        TextInput::make('name')
                            ->label('Nama/keterangan')
                            ->maxLength(255)
                            ->placeholder('Taekwondo Full Grain'),
                        Select::make('model_id')
                            ->label('Model RQC')
                            ->options(fn (): array => ProductionModel::query()
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->preload()
                            ->nullable()
                            ->dehydrated(false)
                            ->helperText('Kosongkan bila artikel belum dipetakan. Satu artikel hanya boleh punya satu model.'),
                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true)
                            ->required(),
                    ]),
            ]);
    }
}
