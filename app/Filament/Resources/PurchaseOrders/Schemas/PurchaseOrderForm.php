<?php

namespace App\Filament\Resources\PurchaseOrders\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class PurchaseOrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas PO')
                    ->description('Nomor PO bersifat alfanumerik dan dipakai untuk mencocokkan data impor TQC.')
                    ->icon(Heroicon::OutlinedTruck)
                    ->columns(2)
                    ->components([
                        TextInput::make('po_number')
                            ->label('Nomor PO')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : trim($state))
                            ->helperText('Contoh 902069753 atau MTF-0046039874.'),
                        Select::make('model_id')
                            ->label('Model')
                            ->relationship('model', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        TextInput::make('pwi_no')
                            ->label('PWI No')
                            ->maxLength(255),
                        TextInput::make('qty_order')
                            ->label('Qty order')
                            ->numeric()
                            ->integer()
                            ->minValue(0),
                    ]),
                Section::make('Detail produk')
                    ->description('Informasi pendukung dari order. Tidak dipakai untuk penghitungan pass rate.')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->columns(2)
                    ->components([
                        TextInput::make('article')
                            ->label('Article')
                            ->maxLength(255),
                        TextInput::make('destination')
                            ->label('Destination')
                            ->maxLength(255),
                    ]),
            ]);
    }
}
