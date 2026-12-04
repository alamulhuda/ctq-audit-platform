<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Cell;
use App\Models\DashboardSetting;
use App\Models\Model as ProductionModel;
use App\Models\TqcDailyCheck;
use App\Models\TqcDefect;
use App\Models\TqcImport;
use App\Models\User;
use App\Services\RqcDashboardService;
use App\Support\DashboardFilters;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class DashboardController extends Controller
{
    public function __invoke(Request $request, RqcDashboardService $rqcDashboard): Response
    {
        $today = CarbonImmutable::today();
        $dateFrom = $this->parseDate($request->query('from')) ?? $today->subDays(13);
        $dateTo = $this->parseDate($request->query('to')) ?? $today;

        if ($dateFrom->greaterThan($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $modelId = $request->integer('model_id') ?: null;
        $cellId = $request->integer('cell_id') ?: null;

        $filters = DashboardFilters::forDates(
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            modelId: $modelId,
            cellId: $cellId,
        );

        $dashboard = DashboardSetting::current();
        $dailyThresholdPct = max(0.0, (float) $dashboard->daily_defect_threshold);
        $dailyThreshold = $dailyThresholdPct / 100;

        // 1. Overview KPI + 7-day sparklines
        $rqcSummary = $rqcDashboard->summary($filters);
        $rqcDefect = (int) $rqcSummary['defect'];
        $rqcSample = (int) $rqcSummary['sample'];
        $rqcRate = $rqcSummary['defect_rate'];

        $tqcDefect = (int) $this->tqcDefectQuery($filters)->sum('tqc_defects.qty');
        $tqcSample = (int) $this->tqcSampleQuery($filters)->sum('qty_check');
        $tqcRate = $tqcSample > 0 ? $tqcDefect / $tqcSample : null;

        $monthStart = $today->startOfMonth();
        $recordedDays = $this->tqcSampleQuery($filters, $monthStart, $today)
            ->distinct()
            ->count('check_date');
        $workDays = $this->workDaysSoFar($monthStart, $today, DashboardSetting::WEEK_DAYS);
        $coverage = $workDays > 0 ? $recordedDays / $workDays : null;

        // 2. Daily trend series (RQC & TQC)
        $rqcSeries = $rqcDashboard->series($filters);
        $tqcTrend = $this->tqcDailySeries($filters);

        $rqcChart = [
            'labels' => array_map(fn (array $b): string => $b['label'], $rqcSeries),
            'values' => array_map(
                fn (array $b): ?float => $b['defect_rate'] === null ? null : round($b['defect_rate'] * 100, 2),
                $rqcSeries,
            ),
        ];

        $tqcChart = [
            'labels' => array_map(fn (array $b): string => $b['label'], $tqcTrend),
            'values' => array_map(fn (array $b): ?float => $b['rate'], $tqcTrend),
        ];

        // 7-day sparklines from the tail of the range
        $sparkFilters = $filters->withDates($dateTo->subDays(6), $dateTo);
        $sparkRqc = $rqcDashboard->series($sparkFilters);
        $sparkTqc = $this->tqcDailySeries($sparkFilters);

        // 3. Today cell status (sorted by fewest sessions first)
        $todayCells = $this->todayCellStatus($filters, $today, $dailyThreshold);
        $cellsWithoutInput = collect($todayCells)->where('sessions', 0)->count();

        // 4. Recent TQC imports
        $recentImports = TqcImport::query()
            ->with('uploader:id,name')
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (TqcImport $imp): array => [
                'id' => $imp->getKey(),
                'file_name' => $imp->file_name,
                'status' => $imp->status,
                'rows_imported' => (int) $imp->rows_imported,
                'rows_failed' => (int) $imp->rows_failed,
                'defect_qty' => (int) $imp->defect_qty,
                'uploader' => $imp->uploader?->name ?? 'Sistem',
                'created_at' => $imp->created_at?->format('d M Y H:i'),
            ])
            ->all();

        $failedImports7d = TqcImport::query()
            ->where('created_at', '>=', now()->subDays(7))
            ->where('rows_failed', '>', 0)
            ->count();

        // 5. Access summary + recent users
        $accessSummary = [
            'admin' => User::query()->where('role', UserRole::Admin)->where('is_active', true)->count(),
            'roving' => User::query()->where('role', UserRole::Roving)->where('is_active', true)->count(),
            'auditor' => User::query()->where('role', UserRole::Auditor)->where('is_active', true)->count(),
            'inactive' => User::query()->where('is_active', false)->count(),
        ];

        $recentUsers = User::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->limit(6)
            ->get(['id', 'name', 'nik', 'email', 'role', 'is_active'])
            ->map(fn (User $u): array => [
                'id' => $u->getKey(),
                'name' => $u->name,
                'nik' => $u->nik,
                'email' => $u->email,
                'role' => $u->role->value,
                'role_label' => $u->role->label(),
                'is_active' => (bool) $u->is_active,
            ])
            ->all();

        // 6. Recent activity log
        $recentActivities = Activity::query()
            ->with(['causer:id,name', 'subject'])
            ->latest('created_at')
            ->limit(8)
            ->get()
            ->map(fn (Activity $act): array => [
                'id' => $act->getKey(),
                'causer' => $act->causer?->name ?? 'Sistem',
                'action' => $this->actionLabel($act),
                'tone' => $this->actionTone($act),
                'subject' => $this->subjectLabel($act),
                'changes' => $this->changesLabel($act),
                'created_at' => $act->created_at?->format('d M Y H:i'),
                'relative' => $act->created_at?->diffForHumans(),
            ])
            ->all();

        $activitiesToday = Activity::query()->whereDate('created_at', $today->toDateString())->count();

        return Inertia::render('Admin/Dashboard', [
            'filters' => [
                'from' => $dateFrom->toDateString(),
                'to' => $dateTo->toDateString(),
                'model_id' => $modelId,
                'cell_id' => $cellId,
                'range_label' => $filters->rangeLabel(),
            ],
            'options' => [
                'models' => ProductionModel::query()->orderBy('name')->get(['id', 'name', 'is_active']),
                'cells' => Cell::query()->orderBy('name')->get(['id', 'name', 'factory']),
            ],
            'threshold' => $dailyThresholdPct,
            'overview' => [
                'rqc_sessions' => (int) $rqcSummary['sessions'],
                'rqc_models' => (int) $rqcSummary['models'],
                'rqc_defect' => $rqcDefect,
                'rqc_sample' => $rqcSample,
                'rqc_rate' => $rqcRate === null ? null : round($rqcRate * 100, 1),
                'rqc_over_threshold' => $rqcRate !== null && $rqcRate > $dailyThreshold,
                'tqc_defect' => $tqcDefect,
                'tqc_sample' => $tqcSample,
                'tqc_rate' => $tqcRate === null ? null : round($tqcRate * 100, 1),
                'tqc_over_threshold' => $tqcRate !== null && $tqcRate > $dailyThreshold,
                'calendar_recorded' => $recordedDays,
                'calendar_workdays' => $workDays,
                'calendar_coverage' => $coverage === null ? null : round($coverage * 100, 1),
                'sparklines' => [
                    'sessions' => array_map(fn (array $b): int => (int) $b['sessions'], $sparkRqc),
                    'rqc_rate' => array_map(fn (array $b): float => $b['defect_rate'] === null ? 0.0 : round($b['defect_rate'] * 100, 2), $sparkRqc),
                    'tqc_rate' => array_map(fn (array $b): float => $b['rate'] ?? 0.0, $sparkTqc),
                ],
            ],
            'charts' => [
                'rqc' => $rqcChart,
                'tqc' => $tqcChart,
            ],
            'todayCells' => [
                'rows' => $todayCells,
                'without_input' => $cellsWithoutInput,
            ],
            'recentImports' => [
                'rows' => $recentImports,
                'failed_7d' => $failedImports7d,
            ],
            'access' => [
                'summary' => $accessSummary,
                'users' => $recentUsers,
            ],
            'activities' => [
                'rows' => $recentActivities,
                'today' => $activitiesToday,
            ],
        ]);
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function tqcDefectQuery(DashboardFilters $filters): Builder
    {
        return TqcDefect::query()
            ->join('tqc_inspections', 'tqc_inspections.id', '=', 'tqc_defects.tqc_inspection_id')
            ->whereBetween('tqc_inspections.inspected_date', [
                $filters->dateFrom->toDateString(),
                $filters->dateTo->toDateString(),
            ])
            ->when($filters->cellId, fn (Builder $q, int $id) => $q->where('tqc_inspections.cell_id', $id))
            ->when($filters->modelId, fn (Builder $q, int $id) => $q->where('tqc_inspections.model_id', $id));
    }

    private function tqcSampleQuery(
        DashboardFilters $filters,
        ?CarbonImmutable $from = null,
        ?CarbonImmutable $to = null,
    ): Builder {
        return TqcDailyCheck::query()
            ->whereBetween('check_date', [
                ($from ?? $filters->dateFrom)->toDateString(),
                ($to ?? $filters->dateTo)->toDateString(),
            ])
            ->when($filters->cellId, fn (Builder $q, int $id) => $q->where('cell_id', $id))
            ->when($filters->modelId, fn (Builder $q, int $id) => $q->where('model_id', $id));
    }

    /**
     * @return array<int, array{date: string, label: string, rate: ?float}>
     */
    private function tqcDailySeries(DashboardFilters $filters): array
    {
        $defects = $this->byDay($this->tqcDefectQuery($filters)
            ->selectRaw('tqc_inspections.inspected_date as day')
            ->selectRaw('SUM(tqc_defects.qty) as total')
            ->groupBy('tqc_inspections.inspected_date')
            ->pluck('total', 'day'));

        $samples = $this->byDay($this->tqcSampleQuery($filters)
            ->selectRaw('check_date as day')
            ->selectRaw('SUM(qty_check) as total')
            ->groupBy('check_date')
            ->pluck('total', 'day'));

        $series = [];

        for ($date = $filters->dateFrom; $date->lessThanOrEqualTo($filters->dateTo); $date = $date->addDay()) {
            $key = $date->toDateString();
            $sample = (int) ($samples[$key] ?? 0);
            $defect = (int) ($defects[$key] ?? 0);

            $series[] = [
                'date' => $key,
                'label' => $date->format('d M'),
                'rate' => $sample > 0 ? round($defect / $sample * 100, 2) : null,
            ];
        }

        return $series;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function todayCellStatus(DashboardFilters $filters, CarbonImmutable $today, float $threshold): array
    {
        $todayStr = $today->toDateString();

        return Cell::query()
            ->leftJoin('rqc_inspections', function (JoinClause $join) use ($todayStr, $filters): void {
                $join->on('rqc_inspections.cell_id', '=', 'cells.id')
                    ->where('rqc_inspections.inspected_date', '=', $todayStr)
                    ->when($filters->modelId, fn (JoinClause $j, int $id) => $j->where('rqc_inspections.model_id', '=', $id));
            })
            ->when($filters->cellId, fn (Builder $q, int $id) => $q->where('cells.id', $id))
            ->leftJoin('rqc_items', 'rqc_items.rqc_inspection_id', '=', 'rqc_inspections.id')
            ->groupBy('cells.id', 'cells.name', 'cells.factory')
            ->select('cells.id', 'cells.name', 'cells.factory')
            ->selectRaw('COUNT(DISTINCT rqc_inspections.id) as sessions')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_check), 0) as sample')
            ->selectRaw('COALESCE(SUM(rqc_items.qty_defect), 0) as defect')
            ->orderBy('sessions')
            ->orderBy('cells.name')
            ->limit(10)
            ->get()
            ->map(function ($row) use ($threshold): array {
                $sessions = (int) $row->sessions;
                $sample = (int) $row->sample;
                $defect = (int) $row->defect;
                $rate = $sample > 0 ? $defect / $sample : null;

                return [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'factory' => $row->factory,
                    'sessions' => $sessions,
                    'sample' => $sample,
                    'defect' => $defect,
                    'defect_rate' => $rate === null ? null : round($rate * 100, 1),
                    'over_threshold' => $rate !== null && $rate > $threshold,
                    'status' => $sessions === 0 ? 'Belum input' : ($sessions >= 2 ? 'Lengkap' : 'Sebagian'),
                ];
            })
            ->all();
    }

    /**
     * @param  array<int, int>  $weekDays
     */
    private function workDaysSoFar(CarbonImmutable $start, CarbonImmutable $end, array $weekDays): int
    {
        $count = 0;

        for ($date = $start; $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            if (in_array($date->dayOfWeek, $weekDays, true)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @param  Collection<int|string, mixed>  $rows
     * @return array<string, mixed>
     */
    private function byDay(Collection $rows): array
    {
        $result = [];

        foreach ($rows as $day => $value) {
            $key = $day instanceof \DateTimeInterface
                ? $day->format('Y-m-d')
                : CarbonImmutable::parse($day)->toDateString();

            $result[$key] = $value;
        }

        return $result;
    }

    private function actionLabel(Activity $record): string
    {
        return match ($record->event) {
            'created' => 'Dibuat',
            'updated' => 'Diubah',
            'deleted' => 'Dihapus',
            default => (string) $record->description,
        };
    }

    private function actionTone(Activity $record): string
    {
        return match ($record->event) {
            'created' => 'success',
            'updated' => 'warning',
            'deleted' => 'destructive',
            default => $record->log_name === 'rqc' ? 'default' : 'secondary',
        };
    }

    private function subjectLabel(Activity $record): string
    {
        $type = class_basename((string) $record->subject_type);

        $label = match ($type) {
            'Model' => 'Model',
            'Area' => 'Area',
            'Cell' => 'Cell',
            'CtqType' => 'Tipe CTQ',
            'PurchaseOrder' => 'PO',
            'ModelProcess' => 'Proses model',
            'ProcessDefect' => 'Defect proses',
            'TqcDailyCheck' => 'Kalender TQC',
            'TqcInspection' => 'Pemeriksaan TQC',
            'TqcDefect' => 'Defect TQC',
            'RqcInspection' => 'Sesi RQC',
            'User' => 'Pengguna',
            default => $type,
        };

        $subject = $record->subject;

        if ($subject === null) {
            return $label;
        }

        $name = match ($type) {
            'PurchaseOrder' => $subject->po_number ?? null,
            'TqcInspection', 'RqcInspection' => '#'.$subject->getKey(),
            'TqcDefect' => $subject->defect_name ?? null,
            default => $subject->name ?? null,
        };

        return filled($name) ? $label.' · '.$name : $label;
    }

    private function changesLabel(Activity $record): ?string
    {
        if ($record->event === 'deleted') {
            return 'Data dihapus';
        }

        $properties = $record->properties?->toArray() ?? [];
        $keys = array_values(array_filter(
            array_keys($properties['attributes'] ?? $properties['changes'] ?? []),
            fn (string $key): bool => ! in_array($key, ['created_at', 'updated_at'], true),
        ));

        if ($keys === []) {
            return $record->event === 'created' ? 'Data baru' : null;
        }

        $human = array_map(fn (string $key): string => str_replace('_', ' ', $key), $keys);

        return count($human) > 3
            ? implode(', ', array_slice($human, 0, 3)).' +'.(count($human) - 3)
            : implode(', ', $human);
    }
}
