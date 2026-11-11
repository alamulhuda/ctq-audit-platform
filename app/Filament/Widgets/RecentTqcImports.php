<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\TqcImports\TqcImportResource;
use App\Models\TqcImport;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/**
 * Riwayat unggah TQC terakhir di dashboard, berdampingan dengan status input
 * RQC hari ini. Detail dan baris gagal tetap dibuka lewat resource.
 */
class RecentTqcImports extends TableWidget
{
    protected static ?int $sort = 5;

    protected ?string $pollingInterval = '60s';

    public function table(Table $table): Table
    {
        $failed = TqcImport::query()
            ->where('status', TqcImport::STATUS_FAILED)
            ->where('imported_at', '>=', now()->subDays(7))
            ->count();

        return $table
            ->heading(new HtmlString(e('Riwayat unggah TQC').' '.Blade::render(
                '<x-filament::badge :color="$color">{{ $text }}</x-filament::badge>',
                [
                    'color' => $failed > 0 ? 'danger' : 'success',
                    'text' => $failed > 0 ? $failed.' gagal 7 hari' : 'Tidak ada kegagalan',
                ],
            )))
            ->description('Klik baris untuk membuka detail unggahan.')
            ->paginated([5])
            ->defaultPaginationPageOption(5)
            ->recordUrl(fn (TqcImport $record): string => TqcImportResource::getUrl('view', ['record' => $record]))
            ->defaultSort('imported_at', 'desc')
            ->columns([
                TextColumn::make('imported_at')
                    ->label('Diimpor')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('file_name')
                    ->label('File')
                    ->limit(24)
                    ->tooltip(fn (TqcImport $record): string => $record->file_name),
                TextColumn::make('user.name')
                    ->label('Oleh')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('defect_qty')
                    ->label('Qty defect')
                    ->alignCenter()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === TqcImport::STATUS_COMPLETED ? 'Selesai' : 'Gagal')
                    ->color(fn (string $state): string => $state === TqcImport::STATUS_COMPLETED ? 'success' : 'danger'),
            ])
            ->recordActions([
                Action::make('detail')
                    ->label('Detail')
                    ->icon('heroicon-m-eye')
                    ->url(fn (TqcImport $record): string => TqcImportResource::getUrl('view', ['record' => $record])),
            ]);
    }

    protected function getTableQuery(): Builder
    {
        return TqcImport::query()
            ->with('user')
            ->latest('imported_at');
    }
}
