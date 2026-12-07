<?php

namespace App\Http\Controllers;

use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\UspGroup;
use App\Services\AuditDashboardService;
use App\Services\TqcDashboardService;
use App\Support\DashboardFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly AuditDashboardService $rqc,
        private readonly TqcDashboardService $tqc,
    ) {}

    /**
     * Pemilih model: kartu model aktif untuk masuk ke dashboard per model.
     */
    public function home(Request $request): Response
    {
        $lastInspections = DB::table('rqc_inspections')
            ->selectRaw('model_id, MAX(inspected_date) as last_inspected_date')
            ->groupBy('model_id')
            ->pluck('last_inspected_date', 'model_id');

        $baseFilters = DashboardFilters::fromRequest($request);
        $allowedModelIds = $request->user()?->restrictedModelIds();

        $models = ProductionModel::query()
            ->active()
            ->when($allowedModelIds !== null, fn ($query) => $query->whereIn('id', $allowedModelIds))
            ->with(['processes' => fn ($query) => $query->active()->with('area:id,name')])
            ->orderBy('name')
            ->get()
            ->map(function (ProductionModel $model) use ($lastInspections, $baseFilters): array {
                $modelFilters = $baseFilters->withModel($model->id);
                $rqcSummary = $this->rqc->summary($modelFilters);
                $tqcSummary = $this->tqc->summary($modelFilters);
                $totalPassRate = $this->totalPassRate($rqcSummary, $tqcSummary);

                return [
                    'id' => $model->id,
                    'name' => trim($model->name),
                    'image_url' => $this->modelImageUrl($model->name, $model->photo_path, $model->updated_at?->timestamp),
                    'process_count' => $model->processes->count(),
                    'areas' => $model->processes
                        ->pluck('area.name')
                        ->filter()
                        ->unique()
                        ->sort()
                        ->values()
                        ->all(),
                    'last_inspected_date' => $lastInspections[$model->id] ?? null,
                    'total_pass_rate' => $totalPassRate,
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Dashboard/Home', [
            'models' => $models,
        ]);
    }

    /**
     * Dashboard CTQ per model: total pass rate, daily pass rate gabungan,
     * defect rate mingguan, dan defect per area RQC/TQC.
     */
    public function index(Request $request): Response
    {
        $filters = DashboardFilters::fromRequest($request);
        $allowedModelIds = $request->user()?->restrictedModelIds();
        $model = $this->resolveAuthorizedModel($filters, $allowedModelIds);
        $dataFilters = $model ? $filters->withModel($model['id']) : $filters;
        $options = $this->rqc->filterOptions($dataFilters, $allowedModelIds);
        $filters = $this->sanitizeCtqType($filters, $options);
        $dataFilters = $dataFilters->withCtqType($filters->ctqTypeId);
        $rqcSummary = $model ? $this->rqc->summary($dataFilters) : null;
        $tqcSummary = $this->tqc->summary($dataFilters);
        $settings = $this->rqc->settings();

        $dailySeries = $this->mergeSeries(
            $this->rqc->series($dataFilters, DashboardFilters::DAILY),
            $this->tqc->series($dataFilters, DashboardFilters::DAILY),
        );

        $weeklySeries = $this->mergeSeries(
            $this->rqc->series($dataFilters, DashboardFilters::WEEKLY),
            $this->tqc->series($dataFilters, DashboardFilters::WEEKLY),
        );

        $rqcAreas = [];
        $panelLimit = max(1, (int) $settings['panel_row_limit']);

        if ($model) {
            $rqcAreas = $this->rqc->areaSummaries($dataFilters, $model['id']);

            foreach ($rqcAreas as $index => $area) {
                $processes = $this->rqc->processRates($dataFilters, $model['id'], $area['id']);
                $top = array_slice($processes, 0, $panelLimit);
                $rest = array_slice($processes, $panelLimit);

                if ($rest !== []) {
                    $restSample = (int) array_sum(array_column($rest, 'sample'));
                    $restDefect = (int) array_sum(array_column($rest, 'defect'));

                    $top[] = [
                        'id' => null,
                        'name' => 'Lainnya ('.count($rest).')',
                        'sample' => $restSample,
                        'defect' => $restDefect,
                        'defect_rate' => $restSample > 0 ? $restDefect / $restSample : null,
                    ];
                }

                $rqcAreas[$index]['top_processes'] = $top;
            }
        }

        return Inertia::render('Dashboard', [
            'filters' => $filters->toArray(),
            'filterOptions' => $options,
            'selection' => $this->selection($filters, $options),
            'model' => $model ? [
                ...$model,
                'image_url' => $this->modelImageUrl($model['name'], $model['photo_path'] ?? null, $model['updated_at'] ?? null),
            ] : null,
            'rqc' => $rqcSummary,
            'tqc' => $tqcSummary,
            'totalPassRate' => $this->totalPassRate($rqcSummary, $tqcSummary),
            'dailySeries' => $dailySeries,
            'weeklySeries' => $weeklySeries,
            'rqcAreas' => $rqcAreas,
            'tqcAreas' => $this->tqc->areaBreakdown($dataFilters, $panelLimit),
            'focus' => $this->rqc->focusLabels($dataFilters),
            'settings' => $settings,
        ]);
    }

    /**
     * Halaman Defect CTQ: ringkasan RQC + TQC per grup USP model. Tab USP
     * hanya memuat proses yang dipilih admin; defect TQC mengikuti pemetaan
     * manual grup tersebut sehingga angka tiap tab berbeda.
     */
    public function defectCtq(Request $request): Response
    {
        $filters = DashboardFilters::fromRequest($request);
        $allowedModelIds = $request->user()?->restrictedModelIds();
        $model = $this->resolveAuthorizedModel($filters, $allowedModelIds);
        $dataFilters = $model ? $filters->withModel($model['id']) : $filters;
        $options = $this->rqc->filterOptions($dataFilters, $allowedModelIds);

        $groups = $model
            ? UspGroup::query()
                ->where('model_id', $model['id'])
                ->active()
                ->with([
                    'processes' => fn ($query) => $query->active(),
                    'tqcDefects',
                ])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
            : collect();

        $selectedGroup = $groups->firstWhere('id', $filters->uspGroupId) ?? $groups->first();

        $processIds = $selectedGroup
            ? $selectedGroup->processes->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : [];

        $tqcNames = $selectedGroup
            ? $selectedGroup->tqcDefects->pluck('defect_name')->filter()->values()->all()
            : [];

        $tqcCodes = $selectedGroup
            ? $selectedGroup->tqcDefects->pluck('defect_code')->filter()->values()->all()
            : [];

        return Inertia::render('Dashboard/DefectCtq', [
            'filters' => $filters->toArray(),
            'filterOptions' => $options,
            'selection' => $this->selection($filters, $options),
            'model' => $model ? [
                ...$model,
                'image_url' => $this->modelImageUrl($model['name'], $model['photo_path'] ?? null, $model['updated_at'] ?? null),
            ] : null,
            'uspGroups' => $groups
                ->map(fn (UspGroup $group): array => [
                    'id' => $group->id,
                    'name' => $group->name,
                    'process_count' => $group->processes->count(),
                    'tqc_defect_count' => $group->tqcDefects->count(),
                ])
                ->values()
                ->all(),
            'selectedGroup' => $selectedGroup ? [
                'id' => $selectedGroup->id,
                'name' => $selectedGroup->name,
            ] : null,
            'rqc' => $this->rqc->uspGroupSummary($dataFilters, $processIds),
            'rqcProcesses' => $this->rqc->uspProcessRates($dataFilters, $processIds),
            'rqcDefects' => $this->rqc->uspDefectRates($dataFilters, $processIds),
            'tqc' => $this->tqc->summaryForDefects($dataFilters, $tqcNames, $tqcCodes),
            'tqcDefects' => $this->tqc->defectRatesForNames($dataFilters, $tqcNames, $tqcCodes),
            'settings' => $this->rqc->settings(),
        ]);
    }

    /**
     * Halaman detail satu tipe CTQ: proses per area beserta sampel, defect,
     * pass rate, dan defect rate. Halaman terpisah (bukan modal) supaya
     * rentang tanggal bisa difilter.
     */
    public function ctqType(Request $request, int $ctqType): Response
    {
        $filters = DashboardFilters::fromRequest($request);
        $allowedModelIds = $request->user()?->restrictedModelIds();
        $model = $this->resolveAuthorizedModel($filters, $allowedModelIds);
        $options = $this->rqc->filterOptions($model ? $filters->withModel($model['id']) : $filters, $allowedModelIds);
        $filters = $this->sanitizeCtqType($filters, $options);

        $detail = null;
        $dataFilters = $model ? $filters->withModel($model['id']) : $filters;

        if ($model) {
            $detail = collect($this->rqc->ctqTypeBreakdown($dataFilters, $model['id']))
                ->firstWhere('id', $ctqType);

            abort_if($detail === null, 404);
        }

        return Inertia::render('Dashboard/CtqType', [
            'filters' => $filters->toArray(),
            'filterOptions' => $options,
            'selection' => $this->selection($filters, $options),
            'model' => $model ? [
                ...$model,
                'image_url' => $this->modelImageUrl($model['name'], $model['photo_path'] ?? null, $model['updated_at'] ?? null),
            ] : null,
            'ctqType' => $detail,
            'settings' => $this->rqc->settings(),
        ]);
    }

    /**
     * RQC Inline: konsistensi audit, pass rate harian, defect per proses,
     * detail defect, dan qty checking Pagi/Sore untuk satu area.
     */
    public function rqc(Request $request): Response
    {
        $filters = DashboardFilters::fromRequest($request);
        $allowedModelIds = $request->user()?->restrictedModelIds();
        $model = $this->resolveAuthorizedModel($filters, $allowedModelIds);
        $dataFilters = $model ? $filters->withModel($model['id']) : $filters;
        $options = $this->rqc->filterOptions($dataFilters, $allowedModelIds);
        $filters = $this->sanitizeCtqType($filters, $options);
        $dataFilters = $dataFilters->withCtqType($filters->ctqTypeId);
        $areas = $model ? $this->rqc->areaSummaries($dataFilters, $model['id']) : [];
        $processFocus = $this->resolveProcessFocus($model, $filters->processId, $areas);
        $selectedAreaId = $processFocus['area_id'] ?? $filters->areaId;

        if (! $selectedAreaId || ! collect($areas)->contains('id', $selectedAreaId)) {
            $selectedAreaId = $areas[0]['id'] ?? null;
        }

        $filters = $filters->withProcess($processFocus['id'] ?? null);
        $areaFilters = ($selectedAreaId ? $dataFilters->withArea($selectedAreaId) : $dataFilters)
            ->withProcess($processFocus['id'] ?? null);
        $settings = $this->rqc->settings();
        $selectedArea = $selectedAreaId
            ? collect($areas)->firstWhere('id', $selectedAreaId)
            : null;

        return Inertia::render('Dashboard/Rqc', [
            'filters' => $filters->toArray(),
            'filterOptions' => $options,
            'selection' => $this->selection($filters, $options),
            'model' => $model ? [
                ...$model,
                'image_url' => $this->modelImageUrl($model['name'], $model['photo_path'] ?? null, $model['updated_at'] ?? null),
            ] : null,
            'areas' => $areas,
            'selectedAreaId' => $selectedAreaId,
            'selectedArea' => $selectedArea,
            'processFocus' => $processFocus
                ? ['id' => $processFocus['id'], 'name' => $processFocus['name']]
                : null,
            'consistency' => $selectedAreaId ? $this->rqc->summary($areaFilters) : null,
            'dailySeries' => $selectedAreaId
                ? $this->rqc->series($areaFilters, DashboardFilters::DAILY)
                : [],
            'processRates' => $selectedAreaId && $model
                ? $this->rqc->processRates($areaFilters, $model['id'], $selectedAreaId)
                : [],
            'defectRates' => $selectedAreaId && $model
                ? $this->rqc->defectRates($areaFilters, $model['id'], $selectedAreaId)
                : [],
            'qtyChecking' => $selectedAreaId && $model
                ? $this->rqc->checkingTimeBreakdown($areaFilters, $model['id'], $selectedAreaId)
                : [],
            'settings' => $settings,
        ]);
    }

    /**
     * Immediate Action: daftar temuan defect per baris (tanggal, checking
     * time, defect, foto, proses, qty, defect rate, action plan) agar bisa
     * difilter tanggal dan nama defect seperti referensi.
     */
    public function immediateAction(Request $request): Response
    {
        $filters = DashboardFilters::fromRequest($request);
        $allowedModelIds = $request->user()?->restrictedModelIds();
        $model = $this->resolveAuthorizedModel($filters, $allowedModelIds);
        $dataFilters = $model ? $filters->withModel($model['id']) : $filters;
        $areas = $model ? $this->rqc->areaSummaries($dataFilters, $model['id']) : [];
        $processFocus = $this->resolveProcessFocus($model, $filters->processId, $areas);
        $selectedAreaId = $processFocus['area_id'] ?? $filters->areaId;

        if ($selectedAreaId && ! collect($areas)->contains('id', $selectedAreaId)) {
            $selectedAreaId = null;
        }

        $filters = $filters
            ->withArea($selectedAreaId)
            ->withProcess($processFocus['id'] ?? null);
        $dataFilters = $dataFilters
            ->withArea($selectedAreaId)
            ->withProcess($processFocus['id'] ?? null);
        $options = $this->rqc->filterOptions($dataFilters, $allowedModelIds);
        $filters = $this->sanitizeCtqType($filters, $options);
        $dataFilters = $dataFilters->withCtqType($filters->ctqTypeId);
        $settings = $this->rqc->settings();
        $findingsLimit = max(1, (int) $settings['findings_limit']);

        return Inertia::render('Dashboard/ImmediateAction', [
            'filters' => $filters->toArray(),
            'filterOptions' => $options,
            'selection' => $this->selection($filters, $options),
            'model' => $model ? [
                ...$model,
                'image_url' => $this->modelImageUrl($model['name'], $model['photo_path'] ?? null, $model['updated_at'] ?? null),
            ] : null,
            'areas' => $areas,
            'selectedAreaId' => $selectedAreaId,
            'selectedArea' => $selectedAreaId
                ? collect($areas)->firstWhere('id', $selectedAreaId)
                : null,
            'processFocus' => $processFocus
                ? ['id' => $processFocus['id'], 'name' => $processFocus['name']]
                : null,
            'rows' => $model ? $this->rqc->findingRows($dataFilters, $findingsLimit) : [],
            'findingsLimit' => $findingsLimit,
        ]);
    }

    /**
     * TQC EOL: pass rate, tren pass rate harian, defect rate, defect terbanyak,
     * serta qty checking dan qty defect pada rentang filter.
     */
    public function tqc(Request $request): Response
    {
        $filters = DashboardFilters::fromRequest($request);
        $allowedModelIds = $request->user()?->restrictedModelIds();
        $model = $this->resolveAuthorizedModel($filters, $allowedModelIds);
        $dataFilters = $model ? $filters->withModel($model['id']) : $filters;
        $options = $this->rqc->filterOptions($dataFilters, $allowedModelIds);
        $filters = $this->sanitizeCtqType($filters, $options);
        $dataFilters = $dataFilters->withCtqType($filters->ctqTypeId);

        $settings = $this->rqc->settings();

        return Inertia::render('Dashboard/Tqc', [
            'filters' => $filters->toArray(),
            'filterOptions' => $options,
            'selection' => $this->selection($filters, $options),
            'model' => $model ? [
                ...$model,
                'image_url' => $this->modelImageUrl($model['name'], $model['photo_path'] ?? null, $model['updated_at'] ?? null),
            ] : null,
            'tqc' => $this->tqc->summary($dataFilters),
            'dailySeries' => $this->tqc->series($dataFilters, DashboardFilters::DAILY),
            'defects' => $this->tqc->defectRates($dataFilters),
            'settings' => $settings,
        ]);
    }

    /**
     * @param  list<int>|null  $allowedModelIds
     * @return array{id: int, name: string, photo_path: ?string, updated_at: ?int}|null
     */
    private function resolveAuthorizedModel(DashboardFilters $filters, ?array $allowedModelIds): ?array
    {
        if ($filters->modelId && $allowedModelIds !== null && ! in_array($filters->modelId, $allowedModelIds, true)) {
            abort(403, 'Akun ini tidak memiliki akses ke model tersebut.');
        }

        return $this->rqc->resolveModel($filters, $allowedModelIds);
    }

    /**
     * Proses yang difokuskan dari tautan halaman tipe CTQ. Proses harus aktif,
     * milik model ini, dan areanya termasuk area yang punya setup aktif;
     * kalau tidak valid fokus diabaikan supaya halaman tidak kosong.
     *
     * @param  array<string, mixed>|null  $model
     * @param  array<int, array<string, mixed>>  $areas
     * @return array{id: int, name: string, area_id: int}|null
     */
    private function resolveProcessFocus(?array $model, ?int $processId, array $areas): ?array
    {
        if (! $model || ! $processId) {
            return null;
        }

        $process = ModelProcess::query()
            ->active()
            ->where('model_id', $model['id'])
            ->find($processId, ['id', 'name', 'area_id']);

        if (! $process || ! collect($areas)->contains('id', (int) $process->area_id)) {
            return null;
        }

        return [
            'id' => (int) $process->id,
            'name' => $process->name,
            'area_id' => (int) $process->area_id,
        ];
    }

    /**
     * Tipe CTQ di URL harus termasuk tipe yang dipakai model. Tipe lain
     * diabaikan supaya dashboard tidak kosong karena filter yang tidak relevan.
     *
     * @param  array<string, mixed>  $options
     */
    private function sanitizeCtqType(DashboardFilters $filters, array $options): DashboardFilters
    {
        if ($filters->ctqTypeId === null) {
            return $filters;
        }

        $ids = array_map(
            fn (array $type): int => (int) $type['id'],
            $options['ctq_types'] ?? [],
        );

        return in_array($filters->ctqTypeId, $ids, true)
            ? $filters
            : $filters->withCtqType(null);
    }

    /**
     * @param  array<string, mixed>|null  $rqcSummary
     * @param  array<string, mixed>  $tqcSummary
     */
    private function totalPassRate(?array $rqcSummary, array $tqcSummary): ?float
    {
        $rqcPass = $rqcSummary['pass_rate'] ?? null;
        $tqcPass = $tqcSummary['pass_rate'] ?? null;

        if ($rqcPass === null && $tqcPass === null) {
            return null;
        }

        if ($rqcPass === null) {
            return $tqcPass;
        }

        if ($tqcPass === null) {
            return $rqcPass;
        }

        return ($rqcPass + $tqcPass) / 2;
    }

    /**
     * Gabungkan seri RQC dan TQC. Pass rate memakai defect gabungan dibagi
     * sampel gabungan (bukan rata-rata persentase).
     *
     * @param  array<int, array<string, mixed>>  $rqc
     * @param  array<int, array<string, mixed>>  $tqc
     * @return array<int, array<string, mixed>>
     */
    private function mergeSeries(array $rqc, array $tqc): array
    {
        $tqcByKey = collect($tqc)->keyBy('key');

        return collect($rqc)
            ->map(function (array $bucket) use ($tqcByKey): array {
                $tqcBucket = $tqcByKey->get($bucket['key']);
                $sample = (int) $bucket['sample'] + (int) ($tqcBucket['sample'] ?? 0);
                $defect = (int) $bucket['defect'] + (int) ($tqcBucket['defect'] ?? 0);

                return [
                    ...$bucket,
                    'rqc_rate' => $bucket['defect_rate'],
                    'tqc_rate' => $tqcBucket['defect_rate'] ?? null,
                    'combined_sample' => $sample,
                    'combined_defect' => $defect,
                    'combined_defect_rate' => $sample > 0 ? $defect / $sample : null,
                    'combined_pass_rate' => $sample > 0 ? 1 - ($defect / $sample) : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function selection(DashboardFilters $filters, array $options): array
    {
        $cell = $filters->cellId
            ? collect($options['cells'])->firstWhere('id', $filters->cellId)
            : null;

        return [
            'cell_name' => $cell['name'] ?? null,
            'cell_factory' => $cell['factory'] ?? null,
            'range_label' => $filters->rangeLabel(),
            'checking_time' => $filters->checkingTime,
        ];
    }

    /**
     * Gambar model memakai foto unggahan admin (`photo_path`). Jika belum ada,
     * cari file manual di public/model-images atau public/images dengan nama
     * slug model (mis. galaxy-8-m.png).
     */
    private function modelImageUrl(string $name, ?string $photoPath = null, ?int $version = null): ?string
    {
        if ($photoPath) {
            $url = Storage::disk('public')->url($photoPath);

            return $version ? $url.'?v='.$version : $url;
        }

        $slug = Str::slug(trim($name));

        foreach (['model-images', 'images'] as $directory) {
            foreach (['png', 'jpg', 'jpeg', 'webp'] as $extension) {
                $relative = "{$directory}/{$slug}.{$extension}";

                if (is_file(public_path($relative))) {
                    return asset($relative);
                }
            }
        }

        return null;
    }
}
