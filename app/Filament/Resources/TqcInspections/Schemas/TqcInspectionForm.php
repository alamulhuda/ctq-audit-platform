<?php

namespace App\Filament\Resources\TqcInspections\Schemas;

use App\Models\PurchaseOrder;
use App\Models\TqcInspection;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

class TqcInspectionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Pemeriksaan')
                    ->description('Koreksi data TQC hasil impor. Mengubah tanggal, jam, cell, atau PO tidak memindahkan baris Kalender Produksi TQC; sesuaikan kalender secara terpisah bila penyebut ikut berubah.')
                    ->columnSpanFull()
                    ->columns(3)
                    ->components([
                        DatePicker::make('inspected_date')
                            ->label('Tanggal')
                            ->required(),
                        TimePicker::make('time_start')
                            ->label('Jam mulai')
                            ->seconds(true)
                            ->format('H:i:s')
                            ->displayFormat('H:i:s')
                            ->default('00:00:00')
                            ->required(),
                        TimePicker::make('time_end')
                            ->label('Jam akhir')
                            ->seconds(true)
                            ->format('H:i:s')
                            ->displayFormat('H:i:s'),
                        Select::make('cell_id')
                            ->label('Cell')
                            ->relationship('cell', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make('purchase_order_id')
                            ->label('PO')
                            ->relationship('purchaseOrder', 'po_number')
                            ->getOptionLabelFromRecordUsing(
                                fn (PurchaseOrder $record): string => $record->po_number.' · '.($record->model?->name ?? '-'),
                            )
                            ->searchable()
                            ->preload()
                            ->required(),
                        TextInput::make('seq')
                            ->label('Seq')
                            ->integer()
                            ->minValue(0)
                            ->default(0)
                            ->required()
                            ->rule(fn (Get $get, ?TqcInspection $record) => Rule::unique('tqc_inspections', 'seq')
                                ->where('inspected_date', $get('inspected_date'))
                                ->where('time_start', $get('time_start'))
                                ->where('cell_id', $get('cell_id'))
                                ->where('purchase_order_id', $get('purchase_order_id'))
                                ->ignore($record?->getKey()))
                            ->validationMessages([
                                'unique' => 'Pemeriksaan dengan tanggal, jam, cell, PO, dan seq ini sudah ada.',
                            ]),
                        TextInput::make('category')
                            ->label('Kategori')
                            ->maxLength(255),
                    ]),
            ]);
    }
}
