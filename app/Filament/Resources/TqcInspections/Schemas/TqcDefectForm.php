<?php

namespace App\Filament\Resources\TqcInspections\Schemas;

use App\Models\TqcDefect;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class TqcDefectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Defect')
                    ->description('Satu baris Data TQC = satu defect. Tanggal, jam, cell, dan PO diubah lewat aksi Header.')
                    ->columnSpanFull()
                    ->columns(2)
                    ->components([
                        TextInput::make('defect_name')
                            ->label('Nama defect')
                            ->required()
                            ->maxLength(255)
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule, ?TqcDefect $record) => $rule
                                    ->where('tqc_inspection_id', $record?->tqc_inspection_id),
                            ),
                        TextInput::make('defect_code')
                            ->label('Kode defect')
                            ->maxLength(255),
                        TextInput::make('qty')
                            ->label('Qty defect')
                            ->integer()
                            ->minValue(1)
                            ->required(),
                    ]),
            ]);
    }
}
