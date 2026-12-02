<?php

namespace App\Filament\Resources\TqcImports\Tables;

use App\Models\TqcImport;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TqcImportsTable
{
    private const DELETE_DESCRIPTION = 'Pemeriksaan TQC dan defect unggahan ini ikut dihapus. Baris kalender file yang tidak lagi dipakai pemeriksaan lain ikut dibersihkan; baris kalender manual tetap.';

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('imported_at', 'desc')
            ->columns([
                TextColumn::make('imported_at')
                    ->label('Diimpor')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('file_name')
                    ->label('File')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('user.name')
                    ->label('Oleh')
                    ->searchable(),
                TextColumn::make('rows_read')
                    ->label('Baris')
                    ->alignCenter(),
                TextColumn::make('rows_created')
                    ->label('Baru')
                    ->alignCenter(),
                TextColumn::make('rows_failed')
                    ->label('Gagal')
                    ->alignCenter()
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray'),
                TextColumn::make('defect_qty')
                    ->label('Qty defect')
                    ->alignCenter(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === TqcImport::STATUS_COMPLETED ? 'Selesai' : 'Gagal')
                    ->color(fn (string $state): string => $state === TqcImport::STATUS_COMPLETED ? 'success' : 'danger'),
            ])
            ->recordActions([
                ViewAction::make(),
                DeleteAction::make()
                    ->modalDescription(self::DELETE_DESCRIPTION)
                    ->successNotificationTitle('Riwayat unggahan dan data TQC terkait dihapus'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->modalDescription(self::DELETE_DESCRIPTION),
                ]),
            ]);
    }
}
