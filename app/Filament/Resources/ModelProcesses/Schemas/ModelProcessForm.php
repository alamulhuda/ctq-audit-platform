<?php

namespace App\Filament\Resources\ModelProcesses\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rules\Unique;

class ModelProcessForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Model dan lokasi')
                    ->description('Nama proses harus unik dalam satu area pada model yang sama.')
                    ->icon(Heroicon::OutlinedCube)
                    ->columns(2)
                    ->components([
                        Select::make('model_id')
                            ->label('Model')
                            ->relationship('model', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make('area_id')
                            ->label('Area')
                            ->relationship('area', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        TextInput::make('name')
                            ->label('Nama proses')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull()
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                                    ->where('model_id', $get('model_id'))
                                    ->where('area_id', $get('area_id')),
                            ),
                    ]),
                Section::make('Parameter RQC')
                    ->description('Tipe CTQ dan qty check menentukan sampel RQC untuk proses ini.')
                    ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                    ->columns(3)
                    ->components([
                        Select::make('ctq_type_id')
                            ->label('Tipe CTQ')
                            ->relationship('ctqType', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        TextInput::make('qty_check_default')
                            ->label('Qty check per proses')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->default(20)
                            ->required()
                            ->helperText('Bawaan 20 pcs.'),
                        TextInput::make('sort_order')
                            ->label('Urutan')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->default(0)
                            ->required(),
                    ]),
                Section::make('Status')
                    ->description('Proses nonaktif hilang dari input RQC dan dashboard model ini, tetapi riwayatnya tetap tersimpan.')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->columns(2)
                    ->components([
                        Toggle::make('is_usp')
                            ->label('USP')
                            ->helperText('Aktifkan bila proses ini unique selling point.')
                            ->default(false),
                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true)
                            ->required(),
                    ]),
            ]);
    }
}
