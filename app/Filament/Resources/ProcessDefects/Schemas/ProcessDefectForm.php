<?php

namespace App\Filament\Resources\ProcessDefects\Schemas;

use App\Models\ModelProcess;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ProcessDefectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('model_process_id')
                    ->label('Proses')
                    ->relationship('process', 'name')
                    ->getOptionLabelFromRecordUsing(
                        fn (ModelProcess $record): string => "{$record->model->name} · {$record->area->name} · {$record->name}",
                    )
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('name')
                    ->label('Nama defect')
                    ->required()
                    ->maxLength(255),
                TextInput::make('sort_order')
                    ->label('Urutan')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(0)
                    ->required(),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->default(true)
                    ->required(),
            ]);
    }
}
