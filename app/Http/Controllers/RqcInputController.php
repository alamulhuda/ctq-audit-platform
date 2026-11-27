<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRqcInspectionRequest;
use App\Http\Requests\UpdateRovingRqcInspectionRequest;
use App\Models\Area;
use App\Models\Cell;
use App\Models\DashboardSetting;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\RqcItem;
use App\Models\RqcItemDefect;
use App\Services\RqcInspectionService;
use App\Support\RqcSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RqcInputController extends Controller
{
    public function __construct(private readonly RqcInspectionService $service) {}

    /**
     * Daftar model yang sudah punya setup CTQ aktif.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $models = ProductionModel::query()
            ->where('is_active', true)
            ->whereHas('rovers', fn ($query) => $query->whereKey($user->getKey()))
            ->whereHas('processes', fn ($query) => $query->active())
            ->with('purchaseOrders:id,model_id,po_number')
            ->withCount([
                'purchaseOrders',
                'processes' => fn ($query) => $query->active(),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (ProductionModel $model): array => [
                'id' => $model->id,
                'name' => $model->name,
                'processes_count' => (int) $model->processes_count,
                'purchase_orders_count' => (int) $model->purchase_orders_count,
                'po_numbers' => $model->purchaseOrders->pluck('po_number')->values(),
            ]);

        $todaySessions = RqcInspection::query()
            ->forUser($user)
            ->whereDate('inspected_date', today())
            ->withSum('items as total_defect', 'qty_defect')
            ->withSum('items as total_sample', 'qty_check')
            ->get(['id', 'model_id']);

        $todayCount = $todaySessions->count();
        $todayDefect = (int) $todaySessions->sum('total_defect');
        $todaySample = (int) $todaySessions->sum('total_sample');

        return Inertia::render('Rqc/Index', [
            'models' => $models,
            'hasAssignments' => $user->models()->exists(),
            'todayCount' => $todayCount,
            'todaySummary' => [
                'sessions' => $todayCount,
                'defect' => $todayDefect,
                'models' => $todaySessions->pluck('model_id')->unique()->count(),
                'pass_rate' => $todaySample > 0
                    ? max(0, 1 - ($todayDefect / $todaySample))
                    : null,
            ],
            'dailySessionTarget' => 2,
            'defaultSamplePerProcess' => RqcInspection::DEFAULT_SAMPLE_PER_PROCESS,
        ]);
    }

    /**
     * Wizard input RQC untuk satu model.
     */
    public function create(Request $request, ProductionModel $model): Response
    {
        abort_if(! $model->is_active, 404, 'Model ini sudah dinonaktifkan.');
        $this->ensureModelIsAssigned($request, $model);

        $processes = ModelProcess::query()
            ->active()
            ->where('model_id', $model->id)
            ->get(['area_id']);

        abort_if($processes->isEmpty(), 404, 'Model ini belum punya setup CTQ aktif.');

        $areas = Area::query()
            ->whereIn('id', $processes->pluck('area_id')->unique())
            ->withCount([
                'processes' => fn ($query) => $query
                    ->active()
                    ->where('model_id', $model->id),
            ])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Area $area): array => [
                'id' => $area->id,
                'name' => $area->name,
                'processes_count' => (int) $area->processes_count,
            ]);

        $cells = Cell::query()
            ->orderBy('factory')
            ->orderBy('name')
            ->get(['id', 'name', 'factory'])
            ->map(fn (Cell $cell): array => [
                'id' => $cell->id,
                'name' => $cell->name,
                'factory' => $cell->factory,
            ]);

        $purchaseOrders = PurchaseOrder::query()
            ->where('model_id', $model->id)
            ->orderBy('po_number')
            ->get(['id', 'po_number', 'article', 'qty_order', 'destination'])
            ->map(fn (PurchaseOrder $po): array => [
                'id' => $po->id,
                'po_number' => $po->po_number,
                'article' => $po->article,
                'qty_order' => (int) $po->qty_order,
                'destination' => $po->destination,
            ]);

        $doneToday = RqcInspection::query()
            ->forUser($request->user())
            ->whereDate('inspected_date', today())
            ->get(['id', 'inspected_date', 'checking_time', 'cell_id'])
            ->map(fn (RqcInspection $inspection): array => [
                'id' => $inspection->id,
                'inspected_date' => $inspection->inspected_date->toDateString(),
                'checking_time' => $inspection->checking_time,
                'cell_id' => $inspection->cell_id,
            ]);

        return Inertia::render('Rqc/Input', [
            'model' => ['id' => $model->id, 'name' => $model->name],
            'areas' => $areas,
            'cells' => $cells,
            'purchaseOrders' => $purchaseOrders,
            'checkingTimes' => RqcInspection::checkingTimeOptions(),
            'today' => today()->toDateString(),
            'defaultSamplePerProcess' => RqcInspection::DEFAULT_SAMPLE_PER_PROCESS,
            'dailyThreshold' => (float) DashboardSetting::current()->daily_defect_threshold,
            'doneToday' => $doneToday,
        ]);
    }

    /**
     * Proses + defect untuk area yang dipilih, dipakai wizard multi-area.
     */
    public function setup(Request $request, ProductionModel $model): JsonResponse
    {
        abort_if(! $model->is_active, 404, 'Model ini sudah dinonaktifkan.');
        $this->ensureModelIsAssigned($request, $model);

        $validated = $request->validate([
            'area_ids' => ['required', 'array', 'min:1'],
            'area_ids.*' => ['integer', 'distinct', 'exists:areas,id'],
        ]);

        $areaIds = RqcSetup::normalizeAreaIds($validated['area_ids']);
        $setupAreaIds = ModelProcess::query()
            ->active()
            ->where('model_id', $model->id)
            ->whereIn('area_id', $areaIds)
            ->distinct()
            ->pluck('area_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
        $withoutSetup = array_values(array_diff($areaIds, $setupAreaIds));

        if ($withoutSetup !== []) {
            $names = Area::query()
                ->whereIn('id', $withoutSetup)
                ->orderBy('name')
                ->pluck('name')
                ->implode(', ');

            throw ValidationException::withMessages([
                'area_ids' => "Area berikut belum punya proses aktif: {$names}.",
            ]);
        }

        $processes = RqcSetup::processes((int) $model->id, $areaIds)
            ->map(fn (ModelProcess $process): array => [
                'id' => $process->id,
                'name' => $process->name,
                'area_id' => (int) $process->area_id,
                'area_name' => $process->area?->name,
                'ctq_type' => $process->ctqType?->name,
                'qty_check' => (int) $process->qty_check_default,
                'is_usp' => (bool) $process->is_usp,
                'defects' => $process->defects->map(fn ($defect): array => [
                    'id' => $defect->id,
                    'name' => $defect->name,
                ])->values(),
            ])
            ->values();

        return response()->json(['processes' => $processes]);
    }

    /**
     * Cek sesi yang sama sebelum roving mengisi defect.
     */
    public function checkSession(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'inspected_date' => ['required', 'date'],
            'checking_time' => ['required', 'string'],
            'cell_id' => ['required', 'integer'],
        ]);

        $inspection = RqcInspection::query()
            ->forUser($request->user())
            ->forSlot(
                (int) $request->user()->getKey(),
                (string) $validated['inspected_date'],
                (string) $validated['checking_time'],
                (int) $validated['cell_id'],
            )
            ->with('areas:id,name')
            ->first();

        return response()->json([
            'exists' => $inspection !== null,
            'inspection_id' => $inspection?->id,
            'areas' => $inspection
                ? $inspection->areas
                    ->map(fn (Area $area): array => [
                        'id' => $area->id,
                        'name' => $area->name,
                    ])
                    ->values()
                    ->all()
                : [],
            'message' => $inspection
                ? 'Sesi ini sudah diinput untuk tanggal, waktu, dan cell yang sama. Buka sesi tersebut untuk menambah area.'
                : null,
        ]);
    }

    public function store(StoreRqcInspectionRequest $request, ProductionModel $model): RedirectResponse
    {
        abort_if(! $model->is_active, 404, 'Model ini sudah dinonaktifkan.');
        $this->ensureModelIsAssigned($request, $model);

        $data = $request->validated();
        $data['model_id'] = $model->id;
        $data['items'] = $this->storePhotos($data['items']);

        $inspection = $this->service->create($data, $request->user());
        $warning = $this->service->overflowWarning($inspection);

        $redirect = redirect()
            ->route('rqc.history')
            ->with('success', 'Sesi RQC tersimpan.');

        if ($warning) {
            $redirect->with('warning', $warning);
        }

        return $redirect;
    }

    /**
     * Profil ringkas roving: identitas, model ditugaskan, keamanan akun.
     */
    public function profile(Request $request): Response
    {
        $user = $request->user();

        $models = $user->models()
            ->withCount(['processes' => fn ($query) => $query->active()])
            ->orderBy('name')
            ->get(['models.id', 'models.name', 'models.is_active'])
            ->map(fn (ProductionModel $model): array => [
                'id' => $model->id,
                'name' => $model->name,
                'is_active' => (bool) $model->is_active,
                'processes_count' => (int) $model->processes_count,
            ]);

        return Inertia::render('Rqc/Profile', [
            'profile' => [
                'name' => $user->name,
                'nik' => $user->nik,
                'email' => $user->email,
                'role' => $user->role->label(),
                'is_active' => (bool) $user->is_active,
                'joined_at' => $user->created_at?->toDateString(),
            ],
            'models' => $models,
        ]);
    }

    /**
     * Riwayat sesi milik roving.
     */
    public function history(Request $request): Response
    {
        $period = $request->string('period')->toString() ?: 'all';
        $period = in_array($period, ['all', 'today', 'week', 'month', 'date'], true)
            ? $period
            : 'all';

        $date = null;

        if ($period === 'date') {
            $request->validate(['date' => ['nullable', 'date']]);
            $date = $request->date('date');
            $period = $date ? 'date' : 'all';
        }

        $sessions = RqcInspection::query()
            ->forUser($request->user())
            ->when($period === 'today', fn ($query) => $query->whereDate('inspected_date', today()))
            ->when(
                $period === 'week',
                fn ($query) => $query->whereBetween('inspected_date', [
                    today()->startOfWeek()->toDateString(),
                    today()->endOfWeek()->toDateString(),
                ]),
            )
            ->when(
                $period === 'month',
                fn ($query) => $query
                    ->whereYear('inspected_date', today()->year)
                    ->whereMonth('inspected_date', today()->month),
            )
            ->when($period === 'date', fn ($query) => $query->whereDate('inspected_date', $date))
            ->with([
                'model:id,name',
                'areas:id,name',
                'cell:id,name',
                'purchaseOrder:id,po_number,article',
                'items:id,rqc_inspection_id,qty_check,qty_defect',
            ])
            ->withSum('items as items_sum_qty_defect', 'qty_defect')
            ->latest('inspected_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (RqcInspection $inspection): array => [
                'id' => $inspection->id,
                'inspected_date' => $inspection->inspected_date->toDateString(),
                'checking_time' => $inspection->checking_time,
                'model' => $inspection->model?->name,
                'areas' => $inspection->areas->pluck('name')->values()->all(),
                'cell' => $inspection->cell?->name,
                'po_number' => $inspection->purchaseOrder?->po_number,
                'article' => $inspection->purchaseOrder?->article,
                'processes_count' => $inspection->items->count(),
                'total_defect' => $inspection->total_defect,
                'defect_rate' => $inspection->defect_rate,
                'pass_rate' => $inspection->pass_rate,
            ]);

        return Inertia::render('Rqc/History', [
            'sessions' => $sessions,
            'filters' => [
                'period' => $period,
                'date' => $date?->toDateString(),
            ],
        ]);
    }

    /**
     * Detail satu sesi RQC milik roving.
     */
    public function show(Request $request, RqcInspection $inspection): Response
    {
        $this->ensureOwnInspection($request, $inspection);

        $inspection->load([
            'model:id,name',
            'areas:id,name',
            'cell:id,name',
            'purchaseOrder:id,po_number,article',
            'items' => fn ($query) => $query
                ->with([
                    'process:id,name,is_usp,area_id',
                    'process.area:id,name',
                    'ctqType:id,name',
                    'defects.processDefect:id,name',
                ])
                ->orderBy('id'),
        ]);

        return Inertia::render('Rqc/Show', [
            'session' => [
                'id' => $inspection->id,
                'inspected_date' => $inspection->inspected_date->toDateString(),
                'checking_time' => $inspection->checking_time,
                'model' => $inspection->model?->name,
                'areas' => $inspection->areas
                    ->map(fn (Area $area): array => ['id' => $area->id, 'name' => $area->name])
                    ->values()
                    ->all(),
                'cell' => $inspection->cell?->name,
                'po_number' => $inspection->purchaseOrder?->po_number,
                'article' => $inspection->purchaseOrder?->article,
                'note' => $inspection->note,
                'total_defect' => $inspection->total_defect,
                'defect_rate' => $inspection->defect_rate,
                'pass_rate' => $inspection->pass_rate,
                'items' => $inspection->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'process' => $item->process?->name,
                    'area_id' => (int) $item->process?->area_id,
                    'area_name' => $item->process?->area?->name,
                    'is_usp' => (bool) $item->process?->is_usp,
                    'ctq_type' => $item->ctqType?->name,
                    'qty_check' => (int) $item->qty_check,
                    'qty_defect' => (int) $item->qty_defect,
                    'photo' => $this->photoUrl($item->photo),
                    'photo_action_plan' => $this->photoUrl($item->photo_action_plan),
                    'action_plan' => $item->action_plan,
                    'stop_line_duration' => $item->stop_line_duration,
                    'root_cause' => $item->root_cause,
                    'corrective' => $item->corrective,
                    'defects' => $item->defects
                        ->filter(fn ($defect): bool => (int) $defect->qty > 0)
                        ->map(fn ($defect): array => [
                            'id' => $defect->id,
                            'process_defect_id' => (int) $defect->process_defect_id,
                            'name' => $defect->processDefect?->name,
                            'qty' => (int) $defect->qty,
                            'photo' => $this->photoUrl($defect->photo),
                            'photo_action_plan' => $this->photoUrl($defect->photo_action_plan),
                            'action_plan' => $defect->action_plan,
                            'stop_line_duration' => $defect->stop_line_duration,
                            'root_cause' => $defect->root_cause,
                            'corrective' => $defect->corrective,
                        ])
                        ->values(),
                ]),
            ],
        ]);
    }

    /**
     * Form koreksi sesi milik roving. Tanggal dan model dikunci; checking
     * time, cell, PO, area, dan item bisa diubah.
     */
    public function edit(Request $request, RqcInspection $inspection): Response
    {
        $this->ensureOwnInspection($request, $inspection);

        $inspection->load([
            'model:id,name',
            'areas:id,name',
            'cell:id,name',
            'purchaseOrder:id,po_number,article',
            'items' => fn ($query) => $query
                ->with([
                    'process:id,name,is_usp,area_id',
                    'process.area:id,name',
                    'process.defects',
                    'ctqType:id,name',
                    'defects.processDefect:id,name',
                ])
                ->orderBy('id'),
        ]);

        $selectedAreaIds = $inspection->areas
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
        $availableAreas = RqcSetup::areas((int) $inspection->model_id, $selectedAreaIds);
        $availableProcesses = RqcSetup::processes(
            (int) $inspection->model_id,
            $availableAreas->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(),
        )->groupBy('area_id');

        $cells = Cell::query()
            ->orderBy('factory')
            ->orderBy('name')
            ->get(['id', 'name', 'factory'])
            ->map(fn (Cell $cell): array => [
                'id' => $cell->id,
                'name' => $cell->name,
                'factory' => $cell->factory,
            ]);

        $purchaseOrders = PurchaseOrder::query()
            ->where('model_id', $inspection->model_id)
            ->orderBy('po_number')
            ->get(['id', 'po_number', 'article', 'qty_order', 'destination'])
            ->map(fn (PurchaseOrder $purchaseOrder): array => [
                'id' => $purchaseOrder->id,
                'po_number' => $purchaseOrder->po_number,
                'article' => $purchaseOrder->article,
                'qty_order' => (int) $purchaseOrder->qty_order,
                'destination' => $purchaseOrder->destination,
            ]);

        return Inertia::render('Rqc/Edit', [
            'cells' => $cells,
            'purchaseOrders' => $purchaseOrders,
            'checkingTimes' => RqcInspection::checkingTimeOptions(),
            'session' => [
                'id' => $inspection->id,
                'inspected_date' => $inspection->inspected_date->toDateString(),
                'checking_time' => $inspection->checking_time,
                'cell_id' => $inspection->cell_id,
                'purchase_order_id' => $inspection->purchase_order_id,
                'model' => $inspection->model?->name,
                'area_ids' => $selectedAreaIds,
                'areas' => $inspection->areas
                    ->map(fn (Area $area): array => ['id' => $area->id, 'name' => $area->name])
                    ->values()
                    ->all(),
                'available_areas' => $availableAreas
                    ->map(fn (Area $area): array => [
                        'id' => $area->id,
                        'name' => $area->name,
                        'processes_count' => $availableProcesses->get($area->id, collect())->count(),
                        'selected' => in_array((int) $area->id, $selectedAreaIds, true),
                        'processes' => $availableProcesses
                            ->get($area->id, collect())
                            ->map(fn (ModelProcess $process): array => [
                                'id' => $process->id,
                                'name' => $process->name,
                                'area_id' => (int) $process->area_id,
                                'area_name' => $process->area?->name,
                                'ctq_type' => $process->ctqType?->name,
                                'qty_check' => (int) $process->qty_check_default,
                                'is_usp' => (bool) $process->is_usp,
                                'defects' => $process->defects
                                    ->map(fn ($defect): array => [
                                        'id' => $defect->id,
                                        'name' => $defect->name,
                                    ])
                                    ->values()
                                    ->all(),
                            ])
                            ->values()
                            ->all(),
                    ])
                    ->values()
                    ->all(),
                'cell' => $inspection->cell?->name,
                'po_number' => $inspection->purchaseOrder?->po_number,
                'article' => $inspection->purchaseOrder?->article,
                'note' => $inspection->note,
                'total_defect' => $inspection->total_defect,
                'defect_rate' => $inspection->defect_rate,
                'pass_rate' => $inspection->pass_rate,
                'sample_size' => $inspection->sample_size,
                'items' => $inspection->items->map(fn (RqcItem $item): array => [
                    'id' => $item->id,
                    'model_process_id' => $item->model_process_id,
                    'process' => $item->process?->name,
                    'area_id' => (int) $item->process?->area_id,
                    'area_name' => $item->process?->area?->name,
                    'is_usp' => (bool) $item->process?->is_usp,
                    'ctq_type' => $item->ctqType?->name,
                    'qty_check' => (int) $item->qty_check,
                    'qty_defect' => (int) $item->qty_defect,
                    'photo' => $this->photoUrl($item->photo),
                    'photo_action_plan' => $this->photoUrl($item->photo_action_plan),
                    'action_plan' => $item->action_plan,
                    'stop_line_duration' => $item->stop_line_duration,
                    'root_cause' => $item->root_cause,
                    'corrective' => $item->corrective,
                    'defects' => $this->defectOptions($item),
                ]),
            ],
        ]);
    }

    public function update(
        UpdateRovingRqcInspectionRequest $request,
        RqcInspection $inspection,
    ): RedirectResponse {
        $this->ensureOwnInspection($request, $inspection);

        $data = $request->validated();

        $data['items'] = collect($data['items'])
            ->map(function (array $item): array {
                $item['defects'] = collect($item['defects'] ?? [])
                    ->map(function (array $defect): array {
                        foreach ([
                            'photo' => 'rqc/defect-photos',
                            'photo_action_plan' => 'rqc/action-plan-photos',
                        ] as $key => $directory) {
                            $photo = $defect[$key] ?? null;
                            $removed = (bool) ($defect[$key.'_removed'] ?? false);

                            if ($photo instanceof UploadedFile) {
                                $defect[$key] = $photo->store($directory, 'public');
                            } elseif ($removed) {
                                $defect[$key] = null;
                            } else {
                                unset($defect[$key]);
                            }

                            unset($defect[$key.'_removed']);
                        }

                        return $defect;
                    })
                    ->all();

                return $item;
            })
            ->all();

        $this->service->update($inspection, $data, $request->user());

        return redirect()
            ->route('rqc.history.show', $inspection)
            ->with('success', 'Perubahan sesi RQC tersimpan.');
    }

    /**
     * Defect yang bisa dipilih saat koreksi: setup aktif proses tersebut
     * ditambah defect yang sudah tercatat di sesi ini.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function defectOptions(RqcItem $item): array
    {
        $existing = $item->defects->keyBy('process_defect_id');
        $setup = $item->process?->defects ?? collect();

        $options = $setup->map(fn ($defect): array => [
            'process_defect_id' => (int) $defect->getKey(),
            'name' => $defect->name,
            ...$this->defectDetailPayload($existing->get($defect->getKey())),
        ]);

        $extras = $item->defects
            ->reject(fn ($defect): bool => $setup->contains('id', $defect->process_defect_id))
            ->map(fn ($defect): array => [
                'process_defect_id' => (int) $defect->process_defect_id,
                'name' => $defect->processDefect?->name ?? 'Defect lama',
                ...$this->defectDetailPayload($defect),
            ]);

        return $options->concat($extras)->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function defectDetailPayload(?RqcItemDefect $defect): array
    {
        return [
            'qty' => (int) ($defect?->qty ?? 0),
            'photo_url' => $this->photoUrl($defect?->photo),
            'photo_action_plan_url' => $this->photoUrl($defect?->photo_action_plan),
            'action_plan' => $defect?->action_plan ?? '',
            'stop_line_duration' => $defect?->stop_line_duration ?? '',
            'root_cause' => $defect?->root_cause ?? '',
            'corrective' => $defect?->corrective ?? '',
        ];
    }

    protected function photoUrl(?string $path): ?string
    {
        return $path ? '/storage/'.ltrim($path, '/') : null;
    }

    protected function ensureOwnInspection(Request $request, RqcInspection $inspection): void
    {
        abort_unless(
            (int) $inspection->user_id === (int) $request->user()->getKey(),
            403,
            'Sesi ini bukan milik Anda.',
        );
    }

    /**
     * Roving hanya boleh membuka model yang ditugaskan admin.
     */
    protected function ensureModelIsAssigned(Request $request, ProductionModel $model): void
    {
        abort_unless(
            $request->user()->hasModel($model->getKey()),
            403,
            'Model ini bukan bagian tugas Anda.',
        );
    }

    /**
     * Simpan foto defect ke disk `public`, kembalikan path untuk service.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function storePhotos(array $items): array
    {
        $directories = [
            'photo' => 'rqc/defect-photos',
            'photo_action_plan' => 'rqc/action-plan-photos',
        ];

        foreach ($items as $index => $item) {
            foreach ($item['defects'] ?? [] as $defectIndex => $defect) {
                foreach ($directories as $key => $directory) {
                    $photo = $defect[$key] ?? null;

                    $items[$index]['defects'][$defectIndex][$key] = $photo instanceof UploadedFile
                        ? $photo->store($directory, 'public')
                        : null;
                }
            }
        }

        return $items;
    }
}
