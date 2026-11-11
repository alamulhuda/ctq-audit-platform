<?php

namespace App\Filament\Resources\TqcDailyChecks\Schemas;

use App\Models\TqcDailyCheck;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

class TqcDailyCheckForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Hari produksi')
                    ->description('Satu baris per tanggal, cell, dan model. Catat hanya tanggal yang benar-benar berproduksi; hari jeda tidak boleh diisi. Penyebut = target per jam × jam kerja.')
                    ->columnSpanFull()
                    ->columns(2)
                    ->components([
                        DatePicker::make('check_date')
                            ->label('Tanggal')
                            ->required(),
                        Select::make('cell_id')
                            ->label('Cell')
                            ->relationship('cell', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make('model_id')
                            ->label('Model')
                            ->relationship('model', 'name')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->rule(fn (Get $get, ?TqcDailyCheck $record) => Rule::unique('tqc_daily_checks', 'model_id')
                                ->where(fn ($query) => $query
                                    ->where('check_date', $get('check_date'))
                                    ->where('cell_id', $get('cell_id')))
                                ->ignore($record?->getKey()))
                            ->validationMessages([
                                'unique' => 'Hari produksi untuk tanggal, cell, dan model ini sudah ada.',
                            ]),
                        TextInput::make('target_per_hour')
                            ->label('Target per jam')
                            ->integer()
                            ->minValue(1)
                            ->default(120)
                            ->required()
                            ->suffix('pcs'),
                        TextInput::make('hours')
                            ->label('Jam kerja')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(24)
                            ->default(8)
                            ->required()
                            ->helperText('Qty check = target per jam × jam kerja (bawaan 960).'),
                        Select::make('origin')
                            ->label('Asal')
                            ->options(TqcDailyCheck::originOptions())
                            ->default(TqcDailyCheck::ORIGIN_MANUAL)
                            ->required()
                            ->helperText('Baris manual tidak ditimpa impor.'),
                    ]),
            ]);
    }
}
