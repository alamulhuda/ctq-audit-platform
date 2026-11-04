<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Cell;
use App\Models\DashboardSetting;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\RqcItem;
use App\Models\Setting;
use App\Support\DashboardFilters;
use App\Support\DashboardWidgets;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Agregasi dashboard RQC.
 *
 * Aturan hitung mengikuti PRD: sampel 20 per sesi, defect dijumlahkan dulu,
 * persentase tidak dirata-ratakan, dan minggu = Senin-Jumat.
 */
class RqcDashboardService
{
    private const MONTHS_SHORT = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    /**
     * @return array<string, mixed>
     */
    public function summary(DashboardFilters $filters): array
    {
        $sampleSize = $this->sampleSize();
        $sessions = $this->inspectionQuery($filters)->count();
        $defect = (int) $this->itemQuery($filters)->sum('rqc_items.qty_defect');
        $sample = $sessions * $sampleSize;

        return [
            'sessions' => $sessions,
            'sample' => $sample,
            'sample_size' => $sampleSize,
            'defect' => $defect,
            'defect_rate' => $sample > 0 ? $defect / $sample : null,
            'pass_rate' => $sample > 0 ? 1 - ($defect / $sample) : null,
            'threshold' => $filters->threshold(),
            'areas' => $this->inspectionQuery($filters)->distinct()->count('area_id'),
            'models' => $this->inspectionQuery($filters)->distinct()->count('model_id'),
        ];
    }

    /**
     * Seri defect rate per bucket harian/mingguan/bulanan.
     *
     * @return array<int, array<string, mixed>>
     */
    public function series(DashboardFilters $filters): array
    {
        $rows = $this->tableInspectionQuery($filters)
            ->leftJoin('rqc_items', 'rqc_items.rqc_inspection_id', '=', 'rqc_inspections.id')
            ->selectRaw($this->bucketExpression($filters->resolvedPeriod()).' as bucket')
            ->selectRaw('COUNT(DISTINCT rqc_inspections.id) as sessions')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect')
            ->groupByRaw($this->bucketExpression($filters->resolvedPeriod()))
            ->orderBy('bucket')
            ->get()
            ->keyBy('bucket');

        $sampleSize = $this->sampleSize();
        $threshold = $filters->threshold();

        return collect($this->bucketKeys($filters))
            ->map(function (array $bucket) use ($rows, $sampleSize, $threshold): array {
                $row = $rows->get($bucket['key']);
                $sessions = (int) ($row->sessions ?? 0);
                $defect = (int) ($row->defect ?? 0);
                $sample = $sessions * $sampleSize;

                return [
                    'key' => $bucket['key'],
                    'label' => $bucket['label'],
                    'start' => $bucket['start'],
                    'end' => $bucket['end'],
                    'sessions' => $sessions,
                    'sample' => $sample,
                    'defect' => $defect,
                    'defect_rate' => $sample > 0 ? $defect / $sample : null,
                    'pass_rate' => $sample > 0 ? 1 - ($defect / $sample) : null,
                    'threshold' => $threshold,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Ringkasan per area.
     *
     * @return array<int, array<string, mixed>>
     */
    public function areas(DashboardFilters $filters): array
    {
        $sampleSize = $this->sampleSize();
        $threshold = $filters->threshold();

        return $this->tableInspectionQuery($filters)
            ->join('areas', 'areas.id', '=', 'rqc_inspections.area_id')
            ->leftJoin('rqc_items', 'rqc_items.rqc_inspection_id', '=', 'rqc_inspections.id')
            ->selectRaw('areas.id as id')
            ->selectRaw('areas.name as name')
            ->selectRaw('COUNT(DISTINCT rqc_inspections.id) as sessions')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect')
            ->groupBy('areas.id', 'areas.name')
            ->orderBy('areas.name')
            ->get()
            ->map(function (object $row) use ($sampleSize, $threshold): array {
                $sessions = (int) $row->sessions;
                $defect = (int) $row->defect;
                $sample = $sessions * $sampleSize;

                return [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'sessions' => $sessions,
                    'sample' => $sample,
                    'defect' => $defect,
                    'defect_rate' => $sample > 0 ? $defect / $sample : null,
                    'pass_rate' => $sample > 0 ? 1 - ($defect / $sample) : null,
                    'over_threshold' => $sample > 0 && ($defect / $sample) > $threshold,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Panel area dan proses untuk satu model. Proses diambil dari setup aktif,
     * termasuk proses tanpa defect pada rentang terpilih.
     *
     * @return array<int, array<string, mixed>>
     */
    public function processAreas(DashboardFilters $filters, int $modelId): array
    {
        $sampleSize = $this->sampleSize();

        $processes = ModelProcess::query()
            ->active()
            ->where('model_id', $modelId)
            ->with(['area:id,name', 'ctqType:id,name'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        if ($processes->isEmpty()) {
            return [];
        }

        $processSums = $this->tableInspectionQuery($filters)
            ->join('rqc_items', 'rqc_items.rqc_inspection_id', '=', 'rqc_inspections.id')
            ->where('rqc_inspections.model_id', $modelId)
            ->selectRaw('rqc_items.model_process_id as model_process_id')
            ->selectRaw('COUNT(*) as sessions')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_check), 0) as qty_check')
            ->groupBy('rqc_items.model_process_id')
            ->get()
            ->keyBy('model_process_id');

        $areaRows = $this->tableInspectionQuery($filters)
            ->join('areas', 'areas.id', '=', 'rqc_inspections.area_id')
            ->leftJoin('rqc_items', 'rqc_items.rqc_inspection_id', '=', 'rqc_inspections.id')
            ->where('rqc_inspections.model_id', $modelId)
            ->selectRaw('areas.id as id')
            ->selectRaw('areas.name as name')
            ->selectRaw('COUNT(DISTINCT rqc_inspections.id) as sessions')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect')
            ->groupBy('areas.id', 'areas.name')
            ->orderBy('areas.name')
            ->get()
            ->keyBy('id');

        return $processes
            ->groupBy(fn (ModelProcess $process): int => (int) $process->area_id)
            ->map(function (Collection $group, int $areaId) use ($areaRows, $processSums, $sampleSize, $filters): array {
                $areaRow = $areaRows->get($areaId);
                $sessions = (int) ($areaRow->sessions ?? 0);
                $sample = $sessions * $sampleSize;
                $defect = (int) ($areaRow->defect ?? 0);

                return [
                    'id' => $areaId,
                    'name' => $group->first()->area?->name ?? 'Area',
                    'sessions' => $sessions,
                    'sample' => $sample,
                    'defect' => $defect,
                    'defect_rate' => $sample > 0 ? $defect / $sample : null,
                    'pass_rate' => $sample > 0 ? 1 - ($defect / $sample) : null,
                    'over_threshold' => $sample > 0 && ($defect / $sample) > $filters->threshold(),
                    'processes' => $group
                        ->sortBy('sort_order')
                        ->map(function (ModelProcess $process) use ($processSums): array {
                            $sum = $processSums->get($process->id);
                            $itemSessions = (int) ($sum->sessions ?? 0);
                            $qtyCheck = (int) ($sum->qty_check ?? 0);
                            $defect = (int) ($sum->defect ?? 0);

                            return [
                                'id' => $process->id,
                                'name' => $process->name,
                                'ctq_type' => $process->ctqType?->name,
                                'sessions' => $itemSessions,
                                'qty_check' => $qtyCheck,
                                'defect' => $defect,
                                'defect_rate' => $qtyCheck > 0 ? $defect / $qtyCheck : null,
                                'pass_rate' => $qtyCheck > 0 ? 1 - ($defect / $qtyCheck) : null,
                            ];
                        })
                        ->values()
                        ->all(),
                ];
            })
            ->sortBy('name')
            ->values()
            ->all();
    }

    /**
     * Top defect pada rentang terpilih. Filter proses/defect hanya mempersempit
     * daftar ini dan temuan, tidak mengubah penyebut pass rate.
     *
     * @return array<int, array<string, mixed>>
     */
    public function topDefects(DashboardFilters $filters, ?int $limit = null): array
    {
        $limit ??= max(1, (int) DashboardSetting::current()->top_defect_limit);

        return $this->tableInspectionQuery($filters)
            ->join('rqc_items', 'rqc_items.rqc_inspection_id', '=', 'rqc_inspections.id')
            ->join('rqc_item_defects', 'rqc_item_defects.rqc_item_id', '=', 'rqc_items.id')
            ->join('process_defects', 'process_defects.id', '=', 'rqc_item_defects.process_defect_id')
            ->join('model_processes', 'model_processes.id', '=', 'rqc_items.model_process_id')
            ->join('areas', 'areas.id', '=', 'rqc_inspections.area_id')
            ->when($filters->processId, fn (QueryBuilder $query, int $id) => $query->where('rqc_items.model_process_id', $id))
            ->when($filters->defectId, fn (QueryBuilder $query, int $id) => $query->where('rqc_item_defects.process_defect_id', $id))
            ->selectRaw('process_defects.id as id')
            ->selectRaw('process_defects.name as name')
            ->selectRaw('model_processes.name as process')
            ->selectRaw('areas.name as area')
            ->selectRaw('SUM(rqc_item_defects.qty) as qty')
            ->groupBy('process_defects.id', 'process_defects.name', 'model_processes.name', 'areas.name')
            ->orderByDesc('qty')
            ->orderBy('process_defects.name')
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'process' => $row->process,
                'area' => $row->area,
                'qty' => (int) $row->qty,
            ])
            ->values()
            ->all();
    }

    /**
     * Temuan defect terbaru untuk halaman RQC.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findings(DashboardFilters $filters, ?int $limit = null): array
    {
        $limit ??= max(1, (int) DashboardSetting::current()->findings_limit);

        return $this->itemQuery($filters, withFocus: true)
            ->where('rqc_items.qty_defect', '>', 0)
            ->with([
                'inspection:id,inspected_date,checking_time,cell_id,area_id,purchase_order_id',
                'inspection.cell:id,name',
                'inspection.area:id,name',
                'inspection.purchaseOrder:id,po_number,article',
                'process:id,name',
                'defects.processDefect:id,name',
            ])
            ->orderByDesc(
                RqcInspection::query()
                    ->select('inspected_date')
                    ->whereColumn('rqc_inspections.id', 'rqc_items.rqc_inspection_id')
                    ->limit(1),
            )
            ->orderByDesc('rqc_items.id')
            ->limit($limit)
            ->get()
            ->map(fn (RqcItem $item): array => [
                'id' => $item->id,
                'inspected_date' => $item->inspection?->inspected_date?->toDateString(),
                'checking_time' => $item->inspection?->checking_time,
                'cell' => $item->inspection?->cell?->name,
                'area' => $item->inspection?->area?->name,
                'po_number' => $item->inspection?->purchaseOrder?->po_number,
                'article' => $item->inspection?->purchaseOrder?->article,
                'process' => $item->process?->name,
                'qty_defect' => (int) $item->qty_defect,
                'qty_check' => (int) $item->qty_check,
                'defects' => $item->defects
                    ->map(fn ($defect): array => [
                        'id' => $defect->process_defect_id,
                        'name' => $defect->processDefect?->name,
                        'qty' => (int) $defect->qty,
                    ])
                    ->values()
                    ->all(),
                'root_cause' => $item->root_cause,
                'action_plan' => $item->action_plan,
                'stop_line_duration' => $item->stop_line_duration,
                'corrective' => $item->corrective,
                'photo_url' => $item->photo ? Storage::disk('public')->url($item->photo) : null,
                'photo_action_plan_url' => $item->photo_action_plan
                    ? Storage::disk('public')->url($item->photo_action_plan)
                    : null,
            ])
            ->values()
            ->all();
    }

    /**
     * Nama proses/defect yang sedang menjadi fokus (dari klik chart).
     *
     * @return array{process: array{id: int, name: string}|null, defect: array{id: int, name: string}|null}
     */
    public function focusLabels(DashboardFilters $filters): array
    {
        $process = $filters->processId
            ? ModelProcess::query()->find($filters->processId, ['id', 'name'])
            : null;

        $defect = $filters->defectId
            ? ProcessDefect::query()->find($filters->defectId, ['id', 'name'])
            : null;

        return [
            'process' => $process ? ['id' => $process->id, 'name' => $process->name] : null,
            'defect' => $defect ? ['id' => $defect->id, 'name' => $defect->name] : null,
        ];
    }

    /**
     * Data master untuk isi dropdown filter.
     *
     * @return array<string, mixed>
     */
    public function filterOptions(DashboardFilters $filters): array
    {
        $models = ProductionModel::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (ProductionModel $model): array => ['id' => $model->id, 'name' => $model->name])
            ->values()
            ->all();

        $cells = Cell::query()
            ->orderBy('factory')
            ->orderBy('name')
            ->get(['id', 'name', 'factory'])
            ->map(fn (Cell $cell): array => [
                'id' => $cell->id,
                'name' => $cell->name,
                'factory' => $cell->factory,
            ])
            ->values()
            ->all();

        $areas = Area::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Area $area): array => ['id' => $area->id, 'name' => $area->name])
            ->values()
            ->all();

        $purchaseOrders = PurchaseOrder::query()
            ->when($filters->modelId, fn (Builder $query, int $id) => $query->where('model_id', $id))
            ->orderBy('po_number')
            ->get(['id', 'po_number', 'article', 'model_id'])
            ->map(fn (PurchaseOrder $po): array => [
                'id' => $po->id,
                'po_number' => $po->po_number,
                'article' => $po->article,
                'model_id' => $po->model_id,
            ])
            ->values()
            ->all();

        return [
            'models' => $models,
            'cells' => $cells,
            'areas' => $areas,
            'purchase_orders' => $purchaseOrders,
            'periods' => collect(DashboardFilters::PERIODS)
                ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
        ];
    }

    /**
     * Model yang dipakai halaman RQC: model terpilih, model dengan data
     * terbaru pada rentang, lalu model pertama yang punya setup aktif.
     *
     * @return array{id: int, name: string}|null
     */
    public function resolveModel(DashboardFilters $filters): ?array
    {
        if ($filters->modelId) {
            $model = ProductionModel::query()->find($filters->modelId);

            return $model ? ['id' => $model->id, 'name' => $model->name] : null;
        }

        $modelId = $this->tableInspectionQuery($filters)
            ->orderByDesc('inspected_date')
            ->orderByDesc('id')
            ->value('model_id');

        $modelId ??= ModelProcess::query()
            ->active()
            ->orderBy('model_id')
            ->value('model_id');

        if (! $modelId) {
            return null;
        }

        $model = ProductionModel::query()->find($modelId);

        return $model ? ['id' => $model->id, 'name' => $model->name] : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $dashboard = DashboardSetting::current();

        return [
            'sample_size' => $this->sampleSize(),
            'daily_threshold' => max(0.0, (float) $dashboard->daily_defect_threshold) / 100,
            'weekly_threshold' => max(0.0, (float) $dashboard->weekly_defect_threshold) / 100,
            'default_range_days' => max(1, (int) $dashboard->default_range_days),
            'default_period' => $dashboard->default_period,
            'week_days' => $this->weekDays(),
            'top_defect_limit' => max(1, (int) $dashboard->top_defect_limit),
            'findings_limit' => max(1, (int) $dashboard->findings_limit),
            'summary_widgets' => $this->widgets($dashboard->summary_widgets, 'summary'),
            'rqc_widgets' => $this->widgets($dashboard->rqc_widgets, 'rqc'),
        ];
    }

    private function sampleSize(): int
    {
        return max(1, (int) Setting::get('rqc_sample_size', 20));
    }

    /**
     * @return array<int, int>
     */
    private function weekDays(): array
    {
        $days = DashboardSetting::current()->week_days;

        if (! is_array($days) || $days === []) {
            $days = [1, 2, 3, 4, 5];
        }

        return collect($days)->map(fn (mixed $day): int => (int) $day)->unique()->sort()->values()->all();
    }

    /**
     * @param  array<int, string>|null  $stored
     * @return array<int, string>
     */
    private function widgets(?array $stored, string $group): array
    {
        $allowed = array_keys(DashboardWidgets::options($group));

        if ($stored === null) {
            return DashboardWidgets::defaults($group);
        }

        return collect($stored)
            ->filter(fn (mixed $key): bool => is_string($key) && in_array($key, $allowed, true))
            ->unique()
            ->values()
            ->all();
    }

    private function inspectionQuery(DashboardFilters $filters): Builder
    {
        return $this->applyInspectionFilters(RqcInspection::query(), $filters);
    }

    private function itemQuery(DashboardFilters $filters, bool $withFocus = false): Builder
    {
        return RqcItem::query()
            ->whereHas(
                'inspection',
                fn (Builder $query) => $this->applyInspectionFilters($query, $filters),
            )
            ->when(
                $withFocus ? $filters->processId : null,
                fn (Builder $query, int $id) => $query->where('rqc_items.model_process_id', $id),
            )
            ->when(
                $withFocus ? $filters->defectId : null,
                fn (Builder $query, int $id) => $query->whereHas(
                    'defects',
                    fn (Builder $query) => $query->where('process_defect_id', $id),
                ),
            );
    }

    private function tableInspectionQuery(DashboardFilters $filters): QueryBuilder
    {
        $query = DB::table('rqc_inspections')
            ->whereBetween('rqc_inspections.inspected_date', [
                $filters->dateFrom->toDateString(),
                $filters->dateTo->toDateString(),
            ])
            ->when($filters->modelId, fn (QueryBuilder $query, int $id) => $query->where('rqc_inspections.model_id', $id))
            ->when($filters->cellId, fn (QueryBuilder $query, int $id) => $query->where('rqc_inspections.cell_id', $id))
            ->when($filters->purchaseOrderId, fn (QueryBuilder $query, int $id) => $query->where('rqc_inspections.purchase_order_id', $id))
            ->when($filters->areaId, fn (QueryBuilder $query, int $id) => $query->where('rqc_inspections.area_id', $id));

        if ($filters->resolvedPeriod() === DashboardFilters::WEEKLY) {
            $query->whereIn(
                DB::raw('WEEKDAY(rqc_inspections.inspected_date)'),
                $filters->weekdayIndexes(),
            );
        }

        return $query;
    }

    private function applyInspectionFilters(Builder $query, DashboardFilters $filters): Builder
    {
        $query
            ->whereBetween('inspected_date', [
                $filters->dateFrom->toDateString(),
                $filters->dateTo->toDateString(),
            ])
            ->when($filters->modelId, fn (Builder $query, int $id) => $query->where('model_id', $id))
            ->when($filters->cellId, fn (Builder $query, int $id) => $query->where('cell_id', $id))
            ->when($filters->purchaseOrderId, fn (Builder $query, int $id) => $query->where('purchase_order_id', $id))
            ->when($filters->areaId, fn (Builder $query, int $id) => $query->where('area_id', $id));

        if ($filters->resolvedPeriod() === DashboardFilters::WEEKLY) {
            $query->whereIn(DB::raw('WEEKDAY(inspected_date)'), $filters->weekdayIndexes());
        }

        return $query;
    }

    private function bucketExpression(string $period): string
    {
        return match ($period) {
            DashboardFilters::WEEKLY => 'DATE_SUB(rqc_inspections.inspected_date, INTERVAL WEEKDAY(rqc_inspections.inspected_date) DAY)',
            DashboardFilters::MONTHLY => "DATE_FORMAT(rqc_inspections.inspected_date, '%Y-%m-01')",
            default => 'rqc_inspections.inspected_date',
        };
    }

    /**
     * @return array<int, array{key: string, label: string, start: string, end: string}>
     */
    private function bucketKeys(DashboardFilters $filters): array
    {
        $buckets = [];

        if ($filters->resolvedPeriod() === DashboardFilters::DAILY) {
            for ($date = $filters->dateFrom; $date->lessThanOrEqualTo($filters->dateTo); $date = $date->addDay()) {
                $buckets[] = [
                    'key' => $date->toDateString(),
                    'label' => $this->dailyLabel($date),
                    'start' => $date->toDateString(),
                    'end' => $date->toDateString(),
                ];
            }

            return $buckets;
        }

        if ($filters->resolvedPeriod() === DashboardFilters::WEEKLY) {
            $start = $filters->dateFrom->startOfWeek(CarbonImmutable::MONDAY);

            for ($week = $start; $week->lessThanOrEqualTo($filters->dateTo); $week = $week->addWeek()) {
                $buckets[] = [
                    'key' => $week->toDateString(),
                    'label' => 'Minggu '.$this->dailyLabel($week),
                    'start' => $week->toDateString(),
                    'end' => $week->addDays(4)->toDateString(),
                ];
            }

            return $buckets;
        }

        for ($month = $filters->dateFrom->startOfMonth(); $month->lessThanOrEqualTo($filters->dateTo); $month = $month->addMonth()) {
            $buckets[] = [
                'key' => $month->toDateString(),
                'label' => self::MONTHS_SHORT[(int) $month->month].' '.$month->year,
                'start' => $month->toDateString(),
                'end' => $month->endOfMonth()->toDateString(),
            ];
        }

        return $buckets;
    }

    private function dailyLabel(CarbonImmutable $date): string
    {
        return sprintf('%02d %s', $date->day, self::MONTHS_SHORT[(int) $date->month]);
    }
}
