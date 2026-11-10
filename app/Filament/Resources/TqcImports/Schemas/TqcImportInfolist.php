<?php

namespace App\Filament\Resources\TqcImports\Schemas;

use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class TqcImportInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                Section::make('Ringkasan unggahan')
                    ->columns(4)
                    ->columnSpanFull()
                    ->components([
                        TextEntry::make('file_name')->label('File'),
                        TextEntry::make('user.name')->label('Diunggah oleh'),
                        TextEntry::make('imported_at')
                            ->label('Waktu')
                            ->dateTime('d M Y H:i'),
                        TextEntry::make('rows_read')->label('Baris dibaca'),
                        TextEntry::make('rows_imported')->label('Baris diproses'),
                        TextEntry::make('rows_created')->label('Pemeriksaan baru'),
                        TextEntry::make('rows_skipped')->label('Dilewati'),
                        TextEntry::make('rows_failed')->label('Baris gagal'),
                        TextEntry::make('defect_qty')->label('Qty defect'),
                    ]),

                Section::make('Baris gagal')
                    ->columnSpanFull()
                    ->components([
                        RepeatableEntry::make('failed_rows')
                            ->hiddenLabel()
                            ->columns(2)
                            ->schema([
                                TextEntry::make('row')->label('Baris'),
                                TextEntry::make('reason')->label('Alasan'),
                            ])
                            ->placeholder('Tidak ada baris gagal.'),
                    ]),
            ]);
            
    }
}
