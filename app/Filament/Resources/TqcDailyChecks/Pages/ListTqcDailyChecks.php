<?php

namespace App\Filament\Resources\TqcDailyChecks\Pages;

use App\Filament\Resources\TqcDailyChecks\TqcDailyCheckResource;
use App\Services\TqcCalendarSyncService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListTqcDailyChecks extends ListRecords
{
    protected static string $resource = TqcDailyCheckResource::class;

    protected static ?string $title = 'Kalender Produksi TQC';

    public function getSubheading(): ?string
    {
        $service = app(TqcCalendarSyncService::class);
        $unmapped = $service->unmappedArticleCount();
        $pending = $service->pendingCount();

        $parts = ['Kalender hanya diisi lewat tombol Sinkronkan; impor TQC tidak mengubah kalender.'];

        if ($unmapped > 0) {
            $parts[] = $unmapped.' artikel TQC belum dipetakan ke model.';
        }

        if ($pending > 0) {
            $parts[] = $pending.' kombinasi tanggal/cell/model belum masuk kalender.';
        }

        return implode(' ', $parts);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncCalendar')
                ->label('Sinkronkan kalender TQC')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Sinkronkan kalender produksi TQC?')
                ->modalDescription('Hanya artikel yang sudah dipetakan ke model yang dihitung. Baris file yang tidak lagi punya pemeriksaan terpetakan akan dihapus; baris manual tidak diubah.')
                ->action(function (): void {
                    $result = app(TqcCalendarSyncService::class)->sync();

                    if ($result['skipped_unmapped']) {
                        Notification::make()
                            ->title('Belum ada artikel yang dipetakan')
                            ->body('Kalender tidak diubah. Petakan artikel ke model terlebih dahulu.')
                            ->warning()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Kalender TQC disinkronkan')
                        ->body(
                            $result['created'].' baris dibuat, '
                            .$result['updated'].' diperbarui, '
                            .$result['deleted'].' dihapus, '
                            .$result['skipped_manual'].' baris manual dipertahankan.'
                        )
                        ->success()
                        ->send();
                }),
        ];
    }
}
