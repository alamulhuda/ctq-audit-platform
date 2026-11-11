<?php

namespace App\Filament\Widgets\Concerns;

use App\Models\PurchaseOrder;
use App\Models\TqcDailyCheck;
use App\Models\TqcDefect;
use App\Support\DashboardFilters;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Menerjemahkan filter form dashboard admin menjadi DashboardFilters.
 *
 * Nilai form tidak divalidasi dan bisa kosong; rentang bawaan 14 hari
 * terakhir supaya widget tetap masuk akal sebelum filter diisi.
 */
trait UsesDashboardFilters
{
    protected function dashboardFilters(): DashboardFilters
    {
        $values = $this->pageFilters ?? [];

        $dateTo = $this->filterDate($values['date_to'] ?? null) ?? CarbonImmutable::today();
        $dateFrom = $this->filterDate($values['date_from'] ?? null) ?? $dateTo->subDays(13);

        return DashboardFilters::forDates(
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            period: DashboardFilters::DAILY,
            modelId: $this->filterId($values['model_id'] ?? null),
            cellId: $this->filterId($values['cell_id'] ?? null),
        );
    }

    /**
     * Builder defect TQC yang sudah ter-join ke pemeriksaan, siap difilter.
     */
    protected function tqcDefectQuery(DashboardFilters $filters, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): Builder
    {
        $query = TqcDefect::query()
            ->join('tqc_inspections', 'tqc_inspections.id', '=', 'tqc_defects.tqc_inspection_id');

        return $this->applyTqcInspectionFilters($query, $filters, $from, $to);
    }

    /**
     * Builder penyebut TQC dari kalender produksi.
     */
    protected function tqcSampleQuery(DashboardFilters $filters, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): Builder
    {
        $from ??= $filters->dateFrom;
        $to ??= $filters->dateTo;

        $modelId = $filters->modelId;

        return TqcDailyCheck::query()
            ->whereBetween('check_date', [$from->toDateString(), $to->toDateString()])
            ->when($modelId, fn (Builder $query, int $id): Builder => $query->where('model_id', $id))
            ->when($filters->cellId, fn (Builder $query, int $id): Builder => $query->where('cell_id', $id));
    }

    protected function applyTqcInspectionFilters(
        Builder $query,
        DashboardFilters $filters,
        ?CarbonImmutable $from = null,
        ?CarbonImmutable $to = null,
        string $table = 'tqc_inspections',
    ): Builder {
        $from ??= $filters->dateFrom;
        $to ??= $filters->dateTo;

        return $query
            ->whereBetween("{$table}.inspected_date", [$from->toDateString(), $to->toDateString()])
            ->when($filters->cellId, fn (Builder $query, int $id): Builder => $query->where("{$table}.cell_id", $id))
            ->when($filters->modelId, fn (Builder $query, int $id): Builder => $query->whereIn(
                "{$table}.purchase_order_id",
                PurchaseOrder::query()->where('model_id', $id)->select('id'),
            ));
    }

    private function filterDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function filterId(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
