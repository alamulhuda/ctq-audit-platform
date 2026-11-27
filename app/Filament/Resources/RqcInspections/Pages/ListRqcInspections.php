<?php

namespace App\Filament\Resources\RqcInspections\Pages;

use App\Filament\Resources\RqcInspections\RqcInspectionResource;
use App\Models\Model as ProductionModel;
use App\Models\RqcInspection;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListRqcInspections extends ListRecords
{
    protected static string $resource = RqcInspectionResource::class;

    public function getTitle(): string
    {
        return auth()->user()?->isAdmin()
            ? 'Riwayat Input RQC'
            : 'Riwayat Input Saya';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->icon(Heroicon::OutlinedPlus)
                ->color('primary')
                ->label('Tambah Input RQC'),
            Action::make('exportCsv')
                ->color('warning')
                ->label('Ekspor CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn (): bool => (bool) auth()->user()?->isAdmin())
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    /**
     * Satu tab per model yang sudah punya data, sesuai PRD FR-13.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $tabs = [
            'all' => Tab::make('Semua Model'),
        ];

        $models = ProductionModel::query()
            ->whereIn('id', RqcInspection::query()->select('model_id'))
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name', 'id');

        foreach ($models as $id => $name) {
            $tabs['model_'.$id] = Tab::make($name)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('rqc_inspections.model_id', $id));
        }

        return $tabs;
    }

    /**
     * Ekspor mengikuti tab dan filter yang sedang aktif. Satu baris per defect,
     * dan satu baris per proses bila proses tidak punya defect.
     */
    protected function exportCsv(): StreamedResponse
    {
        $query = $this->getFilteredTableQuery()
            ?->with([
                'user',
                'createdBy',
                'cell',
                'model',
                'areas:id,name',
                'purchaseOrder',
                'items.process',
                'items.ctqType',
                'items.defects.processDefect',
            ])
            ->withSum('items', 'qty_defect')
            ->orderBy('inspected_date')
            ->orderBy('id');

        $fileName = 'rqc-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'wb');

            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Tanggal',
                'Checking Time',
                'Cell',
                'Model',
                'Area',
                'PO',
                'Article',
                'Qty order',
                'Roving',
                'Diinput oleh',
                'Total defect',
                'Sampel (pcs)',
                'Defect rate (%)',
                'Pass rate (%)',
                'Catatan',
                'Proses',
                'Tipe CTQ',
                'Qty check',
                'Qty defect',
                'Nama defect',
                'Qty per defect',
                'Root cause',
                'Action plan',
                'Durasi stop line',
                'Corrective',
                'Foto defect',
                'Foto action plan',
            ], ',', '"', '', "\r\n");

            $query?->lazy()->each(function (RqcInspection $inspection) use ($handle): void {
                $header = [
                    $inspection->inspected_date?->format('Y-m-d'),
                    RqcInspection::checkingTimeOptions()[$inspection->checking_time] ?? $inspection->checking_time,
                    $inspection->cell?->name,
                    $inspection->model?->name,
                    $inspection->areas->pluck('name')->implode(', '),
                    $inspection->purchaseOrder?->po_number,
                    $inspection->purchaseOrder?->article,
                    $inspection->purchaseOrder?->qty_order,
                    $inspection->user?->name,
                    $inspection->createdBy?->name,
                    $inspection->total_defect,
                    $inspection->sample_size,
                    number_format($inspection->defect_rate * 100, 2, ',', ''),
                    number_format($inspection->pass_rate * 100, 2, ',', ''),
                    $inspection->note,
                ];

                foreach ($inspection->items as $item) {
                    $itemRow = [
                        $item->process?->name,
                        $item->ctqType?->name,
                        $item->qty_check,
                        $item->qty_defect,
                    ];

                    if ($item->defects->isEmpty()) {
                        fputcsv(
                            $handle,
                            [...$header, ...$itemRow, '', '', '', '', '', '', '', ''],
                            ',',
                            '"',
                            '',
                            "\r\n",
                        );

                        continue;
                    }

                    foreach ($item->defects as $defect) {
                        fputcsv(
                            $handle,
                            [
                                ...$header,
                                ...$itemRow,
                                $defect->processDefect?->name,
                                $defect->qty,
                                $defect->root_cause,
                                $defect->action_plan,
                                $defect->stop_line_duration,
                                $defect->corrective,
                                $defect->photo,
                                $defect->photo_action_plan,
                            ],
                            ',',
                            '"',
                            '',
                            "\r\n",
                        );
                    }
                }
            });

            fclose($handle);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
