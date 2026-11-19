<?php

namespace App\Filament\Resources\ModelProcesses\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class ModelProcessForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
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
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                            ->where('model_id', $get('model_id'))
                            ->where('area_id', $get('area_id')),
                    ),
                Select::make('ctq_type_id')
                    ->label('Tipe CTQ')
                    ->relationship('ctqType', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('qty_check_default')
                    ->label('Qty check bawaan')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->default(20)
                    ->required()
                    ->helperText('RQC selalu memakai 20 pcs per proses. Nilai ini tidak lagi memengaruhi input RQC baru.'),
                TextInput::make('sort_order')
                    ->label('Urutan')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(0)
                    ->required(),
                Toggle::make('is_usp')
                    ->label('USP')
                    ->helperText('Aktifkan bila proses ini unique selling point')
                    ->default(false),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true)
                    ->required()
                    ->columnSpanFull(),
            ]);
    }
}
