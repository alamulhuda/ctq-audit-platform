<?php

namespace App\Filament\Resources\RqcInspections\Pages;

use App\Filament\Pages\ImportRqc;
use App\Filament\Resources\RqcInspections\RqcInspectionResource;
use App\Models\Model as ProductionModel;
use App\Models\RqcInspection;
use App\Support\Rqc\RqcExportBuilder;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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
            Action::make('importRqc')
                ->color('gray')
                ->label('Impor XLSX')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->visible(fn (): bool => (bool) auth()->user()?->isAdmin())
                ->url(fn (): string => ImportRqc::getUrl()),
            Action::make('exportXlsx')
                ->color('success')
                ->label('Ekspor XLSX')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn (): bool => (bool) auth()->user()?->isAdmin())
                ->action(fn (): BinaryFileResponse => $this->exportXlsx()),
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
     * Ekspor XLSX mengikuti tab dan filter yang sedang aktif.
     */
    protected function exportXlsx(): BinaryFileResponse
    {
        $query = $this->filteredExportQuery();
        $inspections = $query ? $query->lazy() : [];

        $disk = Storage::disk('local');
        $directory = 'rqc-exports';
        $disk->makeDirectory($directory);

        $fileName = 'rqc-'.now()->format('Ymd-His').'.xlsx';
        $relative = $directory.'/rqc-'.now()->format('Ymd-His-u').'.xlsx';
        $absolute = $disk->path($relative);

        (new RqcExportBuilder)->write($inspections, $absolute);

        return response()->download($absolute, $fileName)->deleteFileAfterSend();
    }

    protected function filteredExportQuery(): ?Builder
    {
        return $this->getFilteredTableQuery()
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
    }
}
