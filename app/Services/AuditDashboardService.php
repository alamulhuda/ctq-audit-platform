<?php

namespace App\Services;

use App\Models\Cell;
use App\Models\CtqType;
use App\Models\DashboardSetting;
use App\Models\Model as ProductionModel;
use App\Models\ModelCell;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\RqcItem;
use App\Support\DashboardFilters;
use App\Support\DashboardPeriods;
use App\Support\DashboardWidgets;
use App\Support\ModelCellVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Agregasi dashboard auditor (Vue).
 *
 * Sampel = jumlah `rqc_items.qty_check` (snapshot setup CTQ per proses),
 * bukan jumlah sesi dikali angka tetap. Defect dan sampel dijumlahkan lebih
 * dulu sebelum dibagi; persentase tidak pernah dirata-ratakan.
 *
 * Hanya item milik proses aktif yang dihitung, sama seperti panel area/proses
 * yang memang dibangun dari setup aktif. Item dari proses yang dinonaktifkan
 * tetap tersimpan (bisa dikoreksi di panel admin), tetapi tidak lagi menambah
 * sampel/defect total supaya angka dashboard dan panelnya selalu cocok.
 *
 * Service ini terpisah dari RqcDashboardService milik panel admin supaya
 * perombakan dashboard Vue tidak mengubah widget admin.
 */
class AuditDashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(DashboardFilters $filters): array
    {
        $query = $this->itemQuery($filters, $filters->resolvedPeriod());

        $row = (clone $query)
            ->selectRaw('COUNT(DISTINCT rqc_inspections.id) as sessions')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_check), 0) as sample')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect')
            ->first();

        $sessions = (int) ($row->sessions ?? 0);
        $sample = (int) ($row->sample ?? 0);
        $defect = (int) ($row->defect ?? 0);

        return [
            'sessions' => $sessions,
            'sample' => $sample,
            'defect' => $defect,
            'defect_rate' => $sample > 0 ? $defect / $sample : null,
            'pass_rate' => $sample > 0 ? 1 - ($defect / $sample) : null,
            'threshold' => $filters->threshold(),
            'models' => (clone $query)->distinct()->count('rqc_inspections.model_id'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function series(DashboardFilters $filters, ?string $period = null): array
    {
        $period ??= $filters->resolvedPeriod();
        $expression = DashboardPeriods::expression($period, 'rqc_inspections.inspected_date');

        $rows = $this->itemQuery($filters, $period)
            ->selectRaw("{$expression} as bucket")
            ->selectRaw('COUNT(DISTINCT rqc_inspections.id) as sessions')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_check), 0) as sample')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect')
            ->groupByRaw($expression)
            ->orderBy('bucket')
            ->get()
            ->keyBy('bucket');

        $threshold = $this->thresholdFor($period);

        return collect(DashboardPeriods::keys($filters, $period))
            ->map(function (array $bucket) use ($rows, $threshold): array {
                $row = $rows->get($bucket['key']);
                $sample = (int) ($row->sample ?? 0);
                $defect = (int) ($row->defect ?? 0);

                return [
                    'key' => $bucket['key'],
                    'label' => $bucket['label'],
                    'month' => $bucket['month'] ?? null,
                    'year' => $bucket['year'],
                    'start' => $bucket['start'],
                    'end' => $bucket['end'],
                    'sessions' => (int) ($row->sessions ?? 0),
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
     * @return array<int, array<string, mixed>>
     */
    public function areaSummaries(DashboardFilters $filters, int $modelId): array
    {
        $filters = $filters->withModel($modelId);

        return ModelProcess::query()
            ->active()
            ->where('model_id', $modelId)
            ->with('area:id,name')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->groupBy(fn (ModelProcess $process): int => (int) $process->area_id)
            ->map(function ($group, int $areaId) use ($filters): array {
                $summary = $this->summary($filters->withArea($areaId));

                return [
                    'id' => $areaId,
                    'name' => $group->first()->area?->name ?? 'Area',
                    'defect_rate' => $summary['defect_rate'],
                    'pass_rate' => $summary['pass_rate'],
                    'sample' => $summary['sample'],
                    'defect' => $summary['defect'],
                    'sessions' => $summary['sessions'],
                    'process_count' => $group->count(),
                ];
            })
            ->sortBy('name')
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function processRates(DashboardFilters $filters, int $modelId, int $areaId): array
    {
        // Fokus satu proses tidak menyempitkan daftar proses di chart; proses
        // terpilih cukup di-highlight di sisi Vue.
        $filters = $filters->withModel($modelId)->withArea($areaId)->withProcess(null);

        $rows = $this->itemQuery($filters, $filters->resolvedPeriod())
            ->selectRaw('model_processes.id as process_id')
            ->selectRaw('model_processes.name as process_name')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_check), 0) as sample')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect')
            ->groupBy('model_processes.id', 'model_processes.name')
            ->get()
            ->keyBy('process_id');

        return ModelProcess::query()
            ->active()
            ->where('model_id', $modelId)
            ->where('area_id', $areaId)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(function (ModelProcess $process) use ($rows): array {
                $row = $rows->get($process->id);
                $sample = (int) ($row->sample ?? 0);
                $defect = (int) ($row->defect ?? 0);

                return [
                    'id' => $process->id,
                    'name' => $process->name,
                    'sample' => $sample,
                    'defect' => $defect,
                    'defect_rate' => $sample > 0 ? $defect / $sample : null,
                ];
            })
            ->sortBy([
                fn (array $a, array $b): int => ($b['defect_rate'] ?? -1) <=> ($a['defect_rate'] ?? -1),
                fn (array $a, array $b): int => strcmp($a['name'], $b['name']),
            ])
            ->values()
            ->all();
    }

    /**
     * Ringkasan RQC satu grup USP (kumpulan proses) untuk halaman Defect CTQ.
     *
     * @param  array<int, int>  $processIds
     * @return array<string, mixed>
     */
    public function uspGroupSummary(DashboardFilters $filters, array $processIds): array
    {
        if ($processIds === []) {
            return [
                'sessions' => 0,
                'sample' => 0,
                'defect' => 0,
                'defect_rate' => null,
                'pass_rate' => null,
            ];
        }

        $row = $this->itemQuery($filters, $filters->resolvedPeriod(), $processIds)
            ->selectRaw('COUNT(DISTINCT rqc_inspections.id) as sessions')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_check), 0) as sample')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect')
            ->first();

        $sample = (int) ($row->sample ?? 0);
        $defect = (int) ($row->defect ?? 0);

        return [
            'sessions' => (int) ($row->sessions ?? 0),
            'sample' => $sample,
            'defect' => $defect,
            'defect_rate' => $sample > 0 ? $defect / $sample : null,
            'pass_rate' => $sample > 0 ? 1 - ($defect / $sample) : null,
        ];
    }

    /**
     * Defect rate per proses di dalam satu grup USP.
     *
     * @param  array<int, int>  $processIds
     * @return array<int, array<string, mixed>>
     */
    public function uspProcessRates(DashboardFilters $filters, array $processIds): array
    {
        if ($processIds === []) {
            return [];
        }

        $rows = $this->itemQuery($filters, $filters->resolvedPeriod(), $processIds)
            ->selectRaw('model_processes.id as process_id')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_check), 0) as sample')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect')
            ->groupBy('model_processes.id')
            ->get()
            ->keyBy('process_id');

        return ModelProcess::query()
            ->active()
            ->whereIn('id', $processIds)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(function (ModelProcess $process) use ($rows): array {
                $row = $rows->get($process->id);
                $sample = (int) ($row->sample ?? 0);
                $defect = (int) ($row->defect ?? 0);

                return [
                    'id' => $process->id,
                    'name' => $process->name,
                    'sample' => $sample,
                    'defect' => $defect,
                    'defect_rate' => $sample > 0 ? $defect / $sample : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Qty defect per nama defect di dalam satu grup USP. Baris "NO DEFECT"
     * selalu ditampilkan (qty 0) supaya panel tidak kosong saat tidak ada
     * defect pada rentang itu.
     *
     * @param  array<int, int>  $processIds
     * @return array<int, array<string, mixed>>
     */
    public function uspDefectRates(DashboardFilters $filters, array $processIds, int $limit = 10): array
    {
        if ($processIds === []) {
            return [];
        }

        $rows = $this->itemQuery($filters, $filters->resolvedPeriod(), $processIds)
            ->join('rqc_item_defects', 'rqc_item_defects.rqc_item_id', '=', 'rqc_items.id')
            ->join('process_defects', 'process_defects.id', '=', 'rqc_item_defects.process_defect_id')
            // Gabungkan defect dengan nama sama dari beberapa proses dalam grup.
            ->selectRaw('MIN(process_defects.id) as defect_id')
            ->selectRaw('process_defects.name as name')
            ->selectRaw('SUM(rqc_item_defects.qty) as qty')
            ->groupBy('process_defects.name')
            ->orderByDesc('qty')
            ->orderBy('process_defects.name')
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => [
                'id' => (int) $row->defect_id,
                'name' => $row->name,
                'qty' => (int) $row->qty,
                'rate' => null,
            ])
            ->values()
            ->all();

        $hasNoDefect = collect($rows)->contains(
            fn (array $row): bool => strcasecmp(trim($row['name']), 'NO DEFECT') === 0,
        );

        if (! $hasNoDefect) {
            $rows[] = [
                'id' => null,
                'name' => 'NO DEFECT',
                'qty' => 0,
                'rate' => null,
            ];
        }

        return $rows;
    }

    /**
     * Detail per tipe CTQ untuk modal dashboard: proses aktif model
     * dikelompokkan per area beserta sampel, defect, pass rate, dan defect
     * rate. Filter area dan tipe CTQ diabaikan karena keduanya justru
     * dimensi yang ditampilkan.
     *
     * @return array<int, array<string, mixed>>
     */
    public function ctqTypeBreakdown(DashboardFilters $filters, int $modelId): array
    {
        $filters = $filters
            ->withModel($modelId)
            ->withCtqType(null)
            ->withArea(null)
            ->withProcess(null);

        $rows = $this->itemQuery($filters, $filters->resolvedPeriod())
            ->selectRaw('model_processes.id as process_id')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_check), 0) as sample')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect')
            ->groupBy('model_processes.id')
            ->get()
            ->keyBy('process_id');

        $processes = ModelProcess::query()
            ->active()
            ->where('model_id', $modelId)
            ->with(['area:id,name', 'ctqType:id,name'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return $processes
            ->filter(fn (ModelProcess $process): bool => $process->ctq_type_id !== null && $process->ctqType !== null)
            ->groupBy(fn (ModelProcess $process): int => (int) $process->ctq_type_id)
            ->map(function ($group, int $ctqTypeId) use ($rows): array {
                $areas = $group
                    ->groupBy(fn (ModelProcess $process): int => (int) $process->area_id)
                    ->map(function ($areaProcesses, int $areaId) use ($rows): array {
                        $processes = $areaProcesses
                            ->map(fn (ModelProcess $process): array => $this->processRatePayload(
                                $process,
                                $rows->get($process->id),
                            ))
                            ->values()
                            ->all();

                        $sample = (int) array_sum(array_column($processes, 'sample'));
                        $defect = (int) array_sum(array_column($processes, 'defect'));

                        return [
                            'id' => $areaId,
                            'name' => $areaProcesses->first()->area?->name ?? 'Area',
                            'sample' => $sample,
                            'defect' => $defect,
                            'pass_rate' => $sample > 0 ? 1 - ($defect / $sample) : null,
                            'defect_rate' => $sample > 0 ? $defect / $sample : null,
                            'processes' => $processes,
                        ];
                    })
                    ->sortBy('name')
                    ->values()
                    ->all();

                $sample = (int) array_sum(array_column($areas, 'sample'));
                $defect = (int) array_sum(array_column($areas, 'defect'));

                return [
                    'id' => $ctqTypeId,
                    'name' => $group->first()->ctqType?->name ?? 'CTQ',
                    'sample' => $sample,
                    'defect' => $defect,
                    'pass_rate' => $sample > 0 ? 1 - ($defect / $sample) : null,
                    'defect_rate' => $sample > 0 ? $defect / $sample : null,
                    'areas' => $areas,
                ];
            })
            ->sortBy('name')
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function processRatePayload(ModelProcess $process, ?object $row): array
    {
        $sample = (int) ($row->sample ?? 0);
        $defect = (int) ($row->defect ?? 0);

        return [
            'id' => $process->id,
            'name' => $process->name,
            'sample' => $sample,
            'defect' => $defect,
            'pass_rate' => $sample > 0 ? 1 - ($defect / $sample) : null,
            'defect_rate' => $sample > 0 ? $defect / $sample : null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function defectRates(DashboardFilters $filters, int $modelId, int $areaId, ?int $limit = null): array
    {
        $filters = $filters->withModel($modelId)->withArea($areaId);
        $limit ??= max(1, (int) DashboardSetting::current()->top_defect_limit);
        $sample = $this->summary($filters)['sample'];

        if ($sample <= 0) {
            return [];
        }

        return $this->itemQuery($filters, $filters->resolvedPeriod())
            ->join('rqc_item_defects', 'rqc_item_defects.rqc_item_id', '=', 'rqc_items.id')
            ->join('process_defects', 'process_defects.id', '=', 'rqc_item_defects.process_defect_id')
            ->selectRaw('process_defects.id as defect_id')
            ->selectRaw('process_defects.name as name')
            ->selectRaw('SUM(rqc_item_defects.qty) as qty')
            ->groupBy('process_defects.id', 'process_defects.name')
            ->orderByDesc('qty')
            ->orderBy('process_defects.name')
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => [
                'id' => (int) $row->defect_id,
                'name' => $row->name,
                'qty' => (int) $row->qty,
                'rate' => (int) $row->qty / $sample,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function checkingTimeBreakdown(DashboardFilters $filters, int $modelId, int $areaId): array
    {
        $filters = $filters->withModel($modelId)->withArea($areaId);

        $rows = $this->itemQuery($filters, $filters->resolvedPeriod())
            ->selectRaw('rqc_inspections.checking_time as checking_time')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_check), 0) as sample')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect')
            ->groupBy('rqc_inspections.checking_time')
            ->get()
            ->keyBy('checking_time');

        return collect(DashboardFilters::checkingTimes())
            ->map(function (string $label, string $value) use ($rows): array {
                $row = $rows->get($value);
                $sample = (int) ($row->sample ?? 0);
                $defect = (int) ($row->defect ?? 0);

                return [
                    'value' => $value,
                    'label' => $label,
                    'sample' => $sample,
                    'defect' => $defect,
                    'defect_rate' => $sample > 0 ? $defect / $sample : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function topDefects(DashboardFilters $filters, ?int $limit = null): array
    {
        $limit ??= max(1, (int) DashboardSetting::current()->top_defect_limit);

        return $this->itemQuery($filters, $filters->resolvedPeriod())
            ->join('rqc_item_defects', 'rqc_item_defects.rqc_item_id', '=', 'rqc_items.id')
            ->join('process_defects', 'process_defects.id', '=', 'rqc_item_defects.process_defect_id')
            ->when($filters->defectId, fn (QueryBuilder $query, int $id) => $query->where('rqc_item_defects.process_defect_id', $id))
            ->selectRaw('process_defects.id as id')
            ->selectRaw('process_defects.name as name')
            ->selectRaw('model_processes.name as process')
            ->selectRaw('SUM(rqc_item_defects.qty) as qty')
            ->groupBy('process_defects.id', 'process_defects.name', 'model_processes.name')
            ->orderByDesc('qty')
            ->orderBy('process_defects.name')
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'process' => $row->process,
                'qty' => (int) $row->qty,
            ])
            ->values()
            ->all();
    }

    /**
     * Baris Immediate Action: satu baris per defect pada item RQC, memakai
     * detail per defect (foto, action plan, foto action plan) dan jatuh ke
     * kolom item-level legacy bila detail per defect kosong.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findingRows(DashboardFilters $filters, int $limit = 500): array
    {
        return $this->itemQuery($filters, $filters->resolvedPeriod())
            ->join('rqc_item_defects', 'rqc_item_defects.rqc_item_id', '=', 'rqc_items.id')
            ->join('process_defects', 'process_defects.id', '=', 'rqc_item_defects.process_defect_id')
            ->where('rqc_item_defects.qty', '>', 0)
            ->when($filters->defectId, fn (QueryBuilder $query, int $id) => $query->where('rqc_item_defects.process_defect_id', $id))
            ->orderByDesc('rqc_inspections.inspected_date')
            ->orderByDesc('rqc_inspections.id')
            ->orderByDesc('rqc_item_defects.id')
            ->limit($limit)
            ->get([
                'rqc_item_defects.id as id',
                'rqc_inspections.inspected_date as inspected_date',
                'rqc_inspections.checking_time as checking_time',
                'process_defects.name as defect_name',
                'rqc_item_defects.photo as photo',
                'rqc_item_defects.action_plan as action_plan',
                'rqc_item_defects.photo_action_plan as photo_action_plan',
                'rqc_item_defects.root_cause as root_cause',
                'rqc_item_defects.corrective as corrective',
                'rqc_item_defects.stop_line_duration as stop_line_duration',
                'model_processes.name as process_name',
                'rqc_items.qty_check as qty_check',
                'rqc_item_defects.qty as qty_defect',
                'rqc_items.photo as item_photo',
                'rqc_items.action_plan as item_action_plan',
                'rqc_items.photo_action_plan as item_photo_action_plan',
            ])
            ->map(function (object $row): array {
                $qtyCheck = (int) $row->qty_check;
                $qtyDefect = (int) $row->qty_defect;
                $photo = $row->photo ?: $row->item_photo;
                $photoActionPlan = $row->photo_action_plan ?: $row->item_photo_action_plan;

                return [
                    'id' => (int) $row->id,
                    'inspected_date' => (string) $row->inspected_date,
                    'checking_time' => $row->checking_time,
                    'defect' => $row->defect_name,
                    'photo_url' => $photo ? Storage::disk('public')->url($photo) : null,
                    'process' => $row->process_name,
                    'qty_check' => $qtyCheck,
                    'qty_defect' => $qtyDefect,
                    'defect_rate' => $qtyCheck > 0 ? $qtyDefect / $qtyCheck : null,
                    'action_plan' => $row->action_plan ?: $row->item_action_plan,
                    'photo_action_plan_url' => $photoActionPlan
                        ? Storage::disk('public')->url($photoActionPlan)
                        : null,
                    'root_cause' => $row->root_cause,
                    'corrective' => $row->corrective,
                    'stop_line_duration' => $row->stop_line_duration,
                ];
            })
            ->values()
            ->all();
    }

    /**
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
     * @param  list<int>|null  $allowedModelIds
     * @return array<string, mixed>
     */
    public function filterOptions(DashboardFilters $filters, ?array $allowedModelIds = null): array
    {
        $models = ProductionModel::query()
            ->active()
            ->when($allowedModelIds !== null, fn ($q) => $q->whereIn('id', $allowedModelIds))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (ProductionModel $model): array => ['id' => $model->id, 'name' => $model->name])
            ->values()
            ->all();

        // Filter cell/factory mengikuti penugasan cell per model (pivot
        // `model_cell`). Cell yang dinonaktifkan pada pivot disembunyikan.
        // Model yang belum punya penugasan memakai relasi data (sesi RQC atau
        // inspeksi TQC impor) agar perilaku lama tetap jalan.
        $assignedCells = $filters->modelId
            ? ModelCell::query()
                ->where('model_id', $filters->modelId)
                ->pluck('is_active', 'cell_id')
            : collect();

        $cellsQuery = Cell::query();

        if ($filters->modelId) {
            if ($assignedCells->isNotEmpty()) {
                $cellsQuery->whereIn(
                    'id',
                    $assignedCells
                        ->filter(fn (bool $active): bool => $active)
                        ->keys()
                        ->all(),
                );
            } else {
                $cellsQuery->whereIn(
                    'id',
                    DB::table('rqc_inspections')
                        ->where('model_id', $filters->modelId)
                        ->select('cell_id')
                        ->union(
                            DB::table('tqc_inspections')
                                ->leftJoin('article_model', 'article_model.article_id', '=', 'tqc_inspections.article_id')
                                ->leftJoin('purchase_orders', 'purchase_orders.id', '=', 'tqc_inspections.purchase_order_id')
                                ->where(function ($query) use ($filters): void {
                                    $query->where('article_model.model_id', $filters->modelId)
                                        ->orWhere(function ($query) use ($filters): void {
                                            $query->whereNull('tqc_inspections.article_id')
                                                ->where('purchase_orders.model_id', $filters->modelId);
                                        });
                                })
                                ->select('tqc_inspections.cell_id'),
                        ),
                );
            }
        }

        $cells = $cellsQuery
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

        // Model baru tanpa penugasan dan tanpa data: tampilkan semua cell
        // supaya filter tetap bisa dipakai.
        if ($filters->modelId && $assignedCells->isEmpty() && $cells === []) {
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
        }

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

        $ctqTypeIds = $filters->modelId
            ? ModelProcess::query()
                ->active()
                ->where('model_id', $filters->modelId)
                ->whereNotNull('ctq_type_id')
                ->distinct()
                ->pluck('ctq_type_id')
                ->all()
            : [];

        $ctqTypes = $ctqTypeIds === []
            ? []
            : CtqType::query()
                ->whereIn('id', $ctqTypeIds)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (CtqType $type): array => ['id' => $type->id, 'name' => $type->name])
                ->values()
                ->all();

        $defects = ProcessDefect::query()
            ->active()
            ->when($filters->modelId, fn (Builder $query, int $id) => $query->whereIn(
                'model_process_id',
                ModelProcess::query()->where('model_id', $id)->select('id'),
            ))
            ->when($filters->areaId, fn (Builder $query, int $id) => $query->whereIn(
                'model_process_id',
                ModelProcess::query()->where('area_id', $id)->select('id'),
            ))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (ProcessDefect $defect): array => ['id' => $defect->id, 'name' => $defect->name])
            ->values()
            ->all();

        return [
            'models' => $models,
            'cells' => $cells,
            'ctq_types' => $ctqTypes,
            'defects' => $defects,
            'purchase_orders' => $purchaseOrders,
            'periods' => collect(DashboardFilters::PERIODS)
                ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
            'checking_times' => collect(DashboardFilters::checkingTimes())
                ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  list<int>|null  $allowedModelIds
     * @return array{id: int, name: string, photo_path: ?string, updated_at: ?int}|null
     */
    public function resolveModel(DashboardFilters $filters, ?array $allowedModelIds = null): ?array
    {
        if ($filters->modelId) {
            if ($allowedModelIds !== null && ! in_array($filters->modelId, $allowedModelIds, true)) {
                return null;
            }

            $model = ProductionModel::query()->find($filters->modelId);

            return $model
                ? ['id' => $model->id, 'name' => $model->name, 'photo_path' => $model->photo_path, 'updated_at' => $model->updated_at?->timestamp]
                : null;
        }

        $modelId = DB::table('rqc_inspections')
            ->whereBetween('inspected_date', [
                $filters->dateFrom->toDateString(),
                $filters->dateTo->toDateString(),
            ])
            ->when($allowedModelIds !== null, fn ($q) => $q->whereIn('model_id', $allowedModelIds))
            ->orderByDesc('inspected_date')
            ->orderByDesc('id')
            ->value('model_id');

        $modelId ??= ModelProcess::query()
            ->active()
            ->when($allowedModelIds !== null, fn ($q) => $q->whereIn('model_id', $allowedModelIds))
            ->orderBy('model_id')
            ->value('model_id');

        if (! $modelId && $allowedModelIds !== null && $allowedModelIds !== []) {
            $modelId = ProductionModel::query()
                ->active()
                ->whereIn('id', $allowedModelIds)
                ->orderBy('name')
                ->value('id');
        }

        if (! $modelId) {
            return null;
        }

        $model = ProductionModel::query()->find($modelId);

        return $model
            ? ['id' => $model->id, 'name' => $model->name, 'photo_path' => $model->photo_path, 'updated_at' => $model->updated_at?->timestamp]
            : null;
    }

    /**
     * Pengaturan tampilan dashboard auditor. Kunci widget tetap memakai
     * DashboardWidgets milik panel admin supaya pengaturan yang sudah ada
     * tetap berlaku.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $dashboard = DashboardSetting::current();

        return [
            'daily_threshold' => max(0.0, (float) $dashboard->daily_defect_threshold) / 100,
            'weekly_threshold' => max(0.0, (float) $dashboard->weekly_defect_threshold) / 100,
            'chart_point_width' => min(
                max((int) $dashboard->chart_point_width, DashboardSetting::CHART_POINT_WIDTH_MIN),
                DashboardSetting::CHART_POINT_WIDTH_MAX,
            ),
            'top_defect_limit' => max(1, (int) $dashboard->top_defect_limit),
            'findings_limit' => max(1, (int) $dashboard->findings_limit),
            'panel_row_limit' => max(1, (int) $dashboard->panel_row_limit),
            'summary_widgets' => $this->widgets($dashboard->summary_widgets, 'summary'),
            'rqc_widgets' => $this->widgets($dashboard->rqc_widgets, 'rqc'),
        ];
    }

    private function thresholdFor(string $period): float
    {
        $dashboard = DashboardSetting::current();

        $percent = $period === DashboardFilters::DAILY
            ? $dashboard->daily_defect_threshold
            : $dashboard->weekly_defect_threshold;

        return max(0.0, (float) $percent) / 100;
    }

    /**
     * @param  array<int, string>|null  $stored
     * @return array<int, string>
     */
    private function widgets(?array $stored, string $group): array
    {
        return DashboardWidgets::normalize($group, $stored);
    }

    private function itemQuery(DashboardFilters $filters, string $period, ?array $processIds = null): QueryBuilder
    {
        $visibleCells = ModelCellVisibility::forModel($filters->modelId);

        $query = DB::table('rqc_items')
            ->join('rqc_inspections', 'rqc_inspections.id', '=', 'rqc_items.rqc_inspection_id')
            ->join('model_processes', 'model_processes.id', '=', 'rqc_items.model_process_id')
            // Proses nonaktif hilang dari dashboard (sama seperti input RQC);
            // riwayat item-nya tetap tersimpan di database.
            ->where('model_processes.is_active', true)
            ->whereBetween('rqc_inspections.inspected_date', [
                $filters->dateFrom->toDateString(),
                $filters->dateTo->toDateString(),
            ])
            ->when($filters->modelId, fn (QueryBuilder $query, int $id) => $query->where('rqc_inspections.model_id', $id))
            ->when($visibleCells !== null, fn (QueryBuilder $query) => $query->whereIn('rqc_inspections.cell_id', $visibleCells))
            ->when($filters->cellId, fn (QueryBuilder $query, int $id) => $query->where('rqc_inspections.cell_id', $id))
            ->when($filters->purchaseOrderId, fn (QueryBuilder $query, int $id) => $query->where('rqc_inspections.purchase_order_id', $id))
            ->when($filters->areaId, fn (QueryBuilder $query, int $id) => $query->where('model_processes.area_id', $id))
            ->when($filters->checkingTime, fn (QueryBuilder $query, string $value) => $query->where('rqc_inspections.checking_time', $value))
            ->when($filters->ctqTypeId, fn (QueryBuilder $query, int $id) => $query->where('rqc_items.ctq_type_id', $id))
            ->when($filters->processId, fn (QueryBuilder $query, int $id) => $query->where('rqc_items.model_process_id', $id))
            ->when($processIds !== null, fn (QueryBuilder $query) => $query->whereIn('model_processes.id', $processIds))
            // Fokus defect menyaring item yang benar-benar memuat defect itu,
            // supaya tren harian hanya menampilkan tanggal defect ditemukan.
            ->when($filters->defectId, fn (QueryBuilder $query, int $id) => $query->whereIn(
                'rqc_items.id',
                DB::table('rqc_item_defects')
                    ->where('process_defect_id', $id)
                    ->where('qty', '>', 0)
                    ->select('rqc_item_id'),
            ));

        if ($period === DashboardFilters::WEEKLY) {
            $query->whereIn(
                DB::raw('WEEKDAY(rqc_inspections.inspected_date)'),
                $filters->weekdayIndexes(),
            );
        }

        return $query;
    }

    private function itemQueryEloquent(DashboardFilters $filters): Builder
    {
        return RqcItem::query()
            ->when($filters->ctqTypeId, fn (Builder $query, int $id) => $query->where('rqc_items.ctq_type_id', $id))
            ->when($filters->processId, fn (Builder $query, int $id) => $query->where('rqc_items.model_process_id', $id))
            ->whereHas(
                'inspection',
                fn (Builder $query) => $this->applyInspectionFilters($query, $filters),
            );
    }

    private function applyInspectionFilters(Builder $query, DashboardFilters $filters): Builder
    {
        $visibleCells = ModelCellVisibility::forModel($filters->modelId);

        $query
            ->whereBetween('inspected_date', [
                $filters->dateFrom->toDateString(),
                $filters->dateTo->toDateString(),
            ])
            ->when($filters->modelId, fn (Builder $query, int $id) => $query->where('model_id', $id))
            ->when($filters->cellId, fn (Builder $query, int $id) => $query->where('cell_id', $id))
            ->when($filters->purchaseOrderId, fn (Builder $query, int $id) => $query->where('purchase_order_id', $id))
            ->when($filters->checkingTime, fn (Builder $query, string $value) => $query->where('checking_time', $value))
            ->when($visibleCells !== null, fn (Builder $query) => $query->whereIn('cell_id', $visibleCells));

        if ($filters->resolvedPeriod() === DashboardFilters::WEEKLY) {
            $query->whereIn(DB::raw('WEEKDAY(inspected_date)'), $filters->weekdayIndexes());
        }

        return $query;
    }
}
