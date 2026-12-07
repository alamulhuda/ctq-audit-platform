<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Cell;
use App\Models\DashboardSetting;
use App\Models\Model as ProductionModel;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\User;
use App\Services\RqcInspectionService;
use App\Support\Rqc\RqcExportBuilder;
use App\Support\RqcSetup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RqcInspectionController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $this->extractFilters($request);
        $sort = (string) $request->query('sort', 'inspected_date');
        $direction = strtolower((string) $request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $dailyThreshold = max(0.0, (float) DashboardSetting::current()->daily_defect_threshold) / 100;

        $query = $this->filteredQuery($filters)
            ->with([
                'user:id,name,nik',
                'cell:id,name',
                'model:id,name',
                'areas:id,name',
                'purchaseOrder:id,po_number,article,article_id',
                'purchaseOrder.articleMaster:id,code',
            ])
            ->withCount('items')
            ->withSum('items as items_sum_qty_check', 'qty_check')
            ->withSum('items as items_sum_qty_defect', 'qty_defect');

        match ($sort) {
            'checking_time' => $query->orderBy('checking_time', $direction)->orderByDesc('inspected_date'),
            'cell' => $query->orderBy(
                Cell::query()->select('name')->whereColumn('cells.id', 'rqc_inspections.cell_id')->limit(1),
                $direction,
            ),
            'model' => $query->orderBy(
                ProductionModel::query()->select('name')->whereColumn('models.id', 'rqc_inspections.model_id')->limit(1),
                $direction,
            ),
            'po' => $query->orderBy(
                PurchaseOrder::query()->select('po_number')->whereColumn('purchase_orders.id', 'rqc_inspections.purchase_order_id')->limit(1),
                $direction,
            ),
            'roving' => $query->orderBy(
                User::query()->select('name')->whereColumn('users.id', 'rqc_inspections.user_id')->limit(1),
                $direction,
            ),
            'defect' => $query->orderBy('items_sum_qty_defect', $direction),
            default => $query->orderBy('inspected_date', $direction),
        };

        $inspections = $query
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(function (RqcInspection $r) use ($dailyThreshold): array {
                $sample = (int) ($r->items_sum_qty_check ?? 0);
                $defect = (int) ($r->items_sum_qty_defect ?? 0);
                $rate = $sample > 0 ? $defect / $sample : 0.0;

                return [
                    'id' => $r->getKey(),
                    'inspected_date' => $r->inspected_date?->format('d M Y'),
                    'checking_time' => $r->checking_time,
                    'checking_time_label' => RqcInspection::checkingTimeOptions()[$r->checking_time] ?? $r->checking_time,
                    'cell_name' => $r->cell?->name,
                    'model_name' => $r->model?->name,
                    'areas' => $r->areas->pluck('name')->all(),
                    'po_number' => $r->purchaseOrder?->po_number,
                    'article' => $r->purchaseOrder?->articleMaster?->code ?? $r->purchaseOrder?->article,
                    'roving_name' => $r->user?->name,
                    'items_count' => (int) $r->items_count,
                    'sample_size' => $sample,
                    'total_defect' => $defect,
                    'defect_rate' => round($rate * 100, 1),
                    'over_threshold' => $rate > $dailyThreshold,
                ];
            });

        $modelTabs = ProductionModel::query()
            ->whereIn('id', RqcInspection::query()->select('model_id'))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('Admin/Rqc/Index', [
            'inspections' => $inspections,
            'modelTabs' => $modelTabs,
            'filters' => [
                ...$filters,
                'sort' => $sort,
                'direction' => $direction,
            ],
            'options' => [
                'cells' => Cell::query()->orderBy('name')->get(['id', 'name']),
                'areas' => Area::query()->orderBy('name')->get(['id', 'name']),
                'rovings' => User::query()
                    ->where('role', UserRole::Roving)
                    ->orderBy('name')
                    ->get(['id', 'name', 'nik']),
                'checkingTimes' => RqcInspection::checkingTimeOptions(),
            ],
        ]);
    }

    public function exportXlsx(Request $request): BinaryFileResponse
    {
        $filters = $this->extractFilters($request);

        $inspections = $this->filteredQuery($filters)
            ->with([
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
            ->orderBy('id')
            ->lazy();

        $disk = Storage::disk('local');
        $directory = 'rqc-exports';
        $disk->makeDirectory($directory);

        $fileName = 'rqc-'.now()->format('Ymd-His').'.xlsx';
        $relative = $directory.'/rqc-'.now()->format('Ymd-His-u').'.xlsx';
        $absolute = $disk->path($relative);

        (new RqcExportBuilder)->write($inspections, $absolute);

        return response()->download($absolute, $fileName)->deleteFileAfterSend();
    }

    public function show(RqcInspection $rqcInspection): Response
    {
        $rqcInspection->load([
            'user:id,name,nik',
            'createdBy:id,name',
            'cell:id,name,factory',
            'model:id,name',
            'areas:id,name',
            'purchaseOrder:id,po_number,article,qty_order',
            'items.process.area:id,name',
            'items.ctqType:id,name',
            'items.defects.processDefect:id,name',
        ]);

        return Inertia::render('Admin/Rqc/Show', [
            'inspection' => [
                'id' => $rqcInspection->getKey(),
                'inspected_date' => $rqcInspection->inspected_date?->format('d M Y'),
                'checking_time' => $rqcInspection->checking_time,
                'checking_time_label' => RqcInspection::checkingTimeOptions()[$rqcInspection->checking_time] ?? $rqcInspection->checking_time,
                'cell_name' => $rqcInspection->cell?->name,
                'model_name' => $rqcInspection->model?->name,
                'areas' => $rqcInspection->areas->pluck('name')->all(),
                'po_number' => $rqcInspection->purchaseOrder?->po_number,
                'article' => $rqcInspection->purchaseOrder?->article,
                'qty_order' => $rqcInspection->purchaseOrder?->qty_order,
                'roving_name' => $rqcInspection->user?->name,
                'roving_nik' => $rqcInspection->user?->nik,
                'created_by_name' => $rqcInspection->createdBy?->name,
                'note' => $rqcInspection->note,
                'sample_size' => $rqcInspection->sample_size,
                'total_defect' => $rqcInspection->total_defect,
                'defect_rate' => round($rqcInspection->defect_rate * 100, 2),
                'pass_rate' => round($rqcInspection->pass_rate * 100, 2),
                'items' => $rqcInspection->items->map(fn ($item): array => [
                    'id' => $item->getKey(),
                    'area_name' => $item->process?->area?->name ?? 'Lainnya',
                    'process_name' => $item->process?->name ?? '—',
                    'ctq_type_name' => $item->ctqType?->name ?? '—',
                    'qty_check' => (int) $item->qty_check,
                    'qty_defect' => (int) $item->qty_defect,
                    'defects' => $item->defects->map(fn ($d): array => [
                        'id' => $d->getKey(),
                        'name' => $d->processDefect?->name ?? '—',
                        'qty' => (int) $d->qty,
                        'root_cause' => $d->root_cause,
                        'action_plan' => $d->action_plan,
                        'stop_line_duration' => $d->stop_line_duration,
                        'corrective' => $d->corrective,
                        'photo_url' => ($d->photo ?: $item->photo)
                            ? Storage::disk('public')->url($d->photo ?: $item->photo)
                            : null,
                        'photo_action_plan_url' => ($d->photo_action_plan ?: $item->photo_action_plan)
                            ? Storage::disk('public')->url($d->photo_action_plan ?: $item->photo_action_plan)
                            : null,
                    ])->all(),
                ])->all(),
            ],
        ]);
    }

    public function create(): Response
    {
        $rovings = User::query()
            ->where('role', UserRole::Roving)
            ->where('is_active', true)
            ->with(['models' => fn ($q) => $q
                ->where('models.is_active', true)
                ->whereHas('processes', fn ($p) => $p->where('is_active', true))
                ->orderBy('name')])
            ->orderBy('name')
            ->get()
            ->map(fn (User $u): array => [
                'id' => $u->getKey(),
                'name' => $u->name,
                'nik' => $u->nik,
                'models' => $u->models->map(fn ($m): array => [
                    'id' => $m->getKey(),
                    'name' => $m->name,
                ])->all(),
            ])
            ->all();

        return Inertia::render('Admin/Rqc/Create', [
            'today' => now()->toDateString(),
            'rovings' => $rovings,
            'cells' => Cell::query()->orderBy('name')->get(['id', 'name', 'factory']),
            'checkingTimes' => RqcInspection::checkingTimeOptions(),
        ]);
    }

    /**
     * Endpoint JSON untuk memuat PO, area aktif, dan proses/defect suatu model.
     */
    public function modelSetup(ProductionModel $model): JsonResponse
    {
        $areas = RqcSetup::areas($model->getKey());
        $processes = RqcSetup::processes($model->getKey(), $areas->pluck('id')->all());
        $orders = PurchaseOrder::query()
            ->where('model_id', $model->getKey())
            ->orderByDesc('id')
            ->limit(200)
            ->get(['id', 'po_number', 'article', 'qty_order']);

        return response()->json([
            'orders' => $orders,
            'areas' => $areas->map(fn ($a): array => ['id' => $a->id, 'name' => $a->name])->values(),
            'processes' => $processes->map(fn ($p): array => [
                'id' => $p->getKey(),
                'area_id' => $p->area_id,
                'area_name' => $p->area?->name ?? '',
                'name' => $p->name,
                'ctq_type_name' => $p->ctqType?->name ?? '—',
                'qty_check_default' => (int) $p->qty_check_default,
                'is_usp' => (bool) $p->is_usp,
                'defects' => $p->defects->map(fn ($d): array => [
                    'id' => $d->getKey(),
                    'name' => $d->name,
                ])->values()->all(),
            ])->values(),
        ]);
    }

    public function store(Request $request, RqcInspectionService $service): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'inspected_date' => ['required', 'date'],
            'checking_time' => ['required', 'string'],
            'cell_id' => ['required', 'integer'],
            'model_id' => ['required', 'integer'],
            'purchase_order_id' => ['required', 'integer'],
            'area_ids' => ['required', 'array', 'min:1'],
            'area_ids.*' => ['integer'],
            'note' => ['nullable', 'string', 'max:2000'],
            'items' => ['array'],
            'items.*.defects.*.photo' => ['nullable', 'image', 'max:5120'],
            'items.*.defects.*.photo_action_plan' => ['nullable', 'image', 'max:5120'],
        ]);

        $data['items'] = $this->prepareDefectPhotos($request->all()['items'] ?? [], false);

        $inspection = $service->create($data, $request->user());
        $warning = $service->overflowWarning($inspection);

        $redirect = redirect()->route('admin-v2.rqc-inspections.show', $inspection);

        if ($warning !== null) {
            return $redirect
                ->with('success', 'Input RQC berhasil disimpan.')
                ->with('warning', $warning);
        }

        return $redirect->with('success', 'Input RQC berhasil disimpan.');
    }

    public function edit(RqcInspection $rqcInspection): Response
    {
        $rqcInspection->load([
            'user:id,name,nik',
            'model:id,name',
            'areas:id,name',
            'items.process.area:id,name',
            'items.process.defects',
            'items.ctqType:id,name',
            'items.defects.processDefect:id,name',
        ]);

        $modelId = (int) $rqcInspection->model_id;
        $areas = RqcSetup::areas($modelId);
        $areaProcesses = RqcSetup::processes($modelId, $areas->pluck('id')->all());

        // Sertakan proses yang ada di sesi lama walau sudah nonaktif
        $existingItems = $rqcInspection->items->keyBy('model_process_id');

        $allProcesses = $areaProcesses->map(function ($p) use ($existingItems): array {
            $existing = $existingItems->get($p->getKey());

            return [
                'id' => $p->getKey(),
                'area_id' => $p->area_id,
                'area_name' => $p->area?->name ?? '',
                'name' => $p->name,
                'ctq_type_name' => $existing?->ctqType?->name ?? $p->ctqType?->name ?? '—',
                'qty_check' => $existing ? (int) $existing->qty_check : (int) $p->qty_check_default,
                'is_usp' => (bool) $p->is_usp,
                'defects' => $p->defects->map(fn ($d): array => [
                    'id' => $d->getKey(),
                    'name' => $d->name,
                ])->values()->all(),
            ];
        })->values()->all();

        $initialDefects = [];

        foreach ($rqcInspection->items as $item) {
            foreach ($item->defects as $d) {
                $photo = $d->photo ?: $item->photo;
                $photoActionPlan = $d->photo_action_plan ?: $item->photo_action_plan;

                $initialDefects[$item->model_process_id][$d->process_defect_id] = [
                    'qty' => (int) $d->qty,
                    'root_cause' => $d->root_cause ?? '',
                    'action_plan' => $d->action_plan ?? '',
                    'stop_line_duration' => $d->stop_line_duration ?? '',
                    'corrective' => $d->corrective ?? '',
                    'photo_url' => $photo ? Storage::disk('public')->url($photo) : null,
                    'photo_action_plan_url' => $photoActionPlan ? Storage::disk('public')->url($photoActionPlan) : null,
                ];
            }
        }

        return Inertia::render('Admin/Rqc/Edit', [
            'inspection' => [
                'id' => $rqcInspection->getKey(),
                'user_id' => $rqcInspection->user_id,
                'inspected_date' => $rqcInspection->inspected_date?->toDateString(),
                'checking_time' => $rqcInspection->checking_time,
                'cell_id' => $rqcInspection->cell_id,
                'model_id' => $rqcInspection->model_id,
                'model_name' => $rqcInspection->model?->name,
                'purchase_order_id' => $rqcInspection->purchase_order_id,
                'area_ids' => $rqcInspection->areas->pluck('id')->all(),
                'note' => $rqcInspection->note ?? '',
                'defects' => $initialDefects,
            ],
            'options' => [
                'rovings' => User::query()
                    ->where('role', UserRole::Roving)
                    ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $rqcInspection->user_id))
                    ->orderBy('name')
                    ->get(['id', 'name', 'nik']),
                'cells' => Cell::query()->orderBy('name')->get(['id', 'name', 'factory']),
                'orders' => PurchaseOrder::query()
                    ->where('model_id', $modelId)
                    ->orderByDesc('id')
                    ->limit(200)
                    ->get(['id', 'po_number', 'article']),
                'areas' => $areas->map(fn ($a): array => ['id' => $a->id, 'name' => $a->name])->values(),
                'processes' => $allProcesses,
                'checkingTimes' => RqcInspection::checkingTimeOptions(),
            ],
        ]);
    }

    public function update(Request $request, RqcInspection $rqcInspection, RqcInspectionService $service): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'inspected_date' => ['required', 'date'],
            'checking_time' => ['required', 'string'],
            'cell_id' => ['required', 'integer'],
            'model_id' => ['required', 'integer'],
            'purchase_order_id' => ['required', 'integer'],
            'area_ids' => ['required', 'array', 'min:1'],
            'area_ids.*' => ['integer'],
            'note' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.defects.*.photo' => ['nullable', 'image', 'max:5120'],
            'items.*.defects.*.photo_action_plan' => ['nullable', 'image', 'max:5120'],
        ]);

        $data['items'] = $this->prepareDefectPhotos($request->all()['items'] ?? [], true);
        $data['sync_items'] = true;

        $service->update($rqcInspection, $data, $request->user());

        return redirect()
            ->route('admin-v2.rqc-inspections.show', $rqcInspection)
            ->with('success', 'Koreksi sesi RQC berhasil disimpan.');
    }

    public function destroy(RqcInspection $rqcInspection): RedirectResponse
    {
        $rqcInspection->delete();

        return redirect()
            ->route('admin-v2.rqc-inspections.index')
            ->with('success', 'Sesi RQC dihapus.');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $records = RqcInspection::query()->whereIn('id', $data['ids'])->get();
        $count = $records->count();

        foreach ($records as $record) {
            $record->delete();
        }

        return back()->with('success', "{$count} sesi RQC terpilih berhasil dihapus.");
    }

    /**
     * @return array<string, mixed>
     */
    private function extractFilters(Request $request): array
    {
        return [
            'model_id' => $request->integer('model_id') ?: null,
            'from' => trim((string) $request->query('from', '')) ?: null,
            'to' => trim((string) $request->query('to', '')) ?: null,
            'checking_time' => trim((string) $request->query('checking_time', '')) ?: null,
            'cell_id' => $request->integer('cell_id') ?: null,
            'area_id' => $request->integer('area_id') ?: null,
            'user_id' => $request->integer('user_id') ?: null,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filteredQuery(array $filters): Builder
    {
        return RqcInspection::query()
            ->when($filters['model_id'], fn (Builder $q, int $id) => $q->where('model_id', $id))
            ->when($filters['from'], fn (Builder $q, string $date) => $q->whereDate('inspected_date', '>=', $date))
            ->when($filters['to'], fn (Builder $q, string $date) => $q->whereDate('inspected_date', '<=', $date))
            ->when($filters['checking_time'], fn (Builder $q, string $t) => $q->where('checking_time', $t))
            ->when($filters['cell_id'], fn (Builder $q, int $id) => $q->where('cell_id', $id))
            ->when($filters['user_id'], fn (Builder $q, int $id) => $q->where('user_id', $id))
            ->when($filters['area_id'], fn (Builder $q, int $id) => $q->whereHas('areas', fn (Builder $a) => $a->where('areas.id', $id)));
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function prepareDefectPhotos(array $items, bool $isUpdate): array
    {
        $directories = [
            'photo' => 'rqc/defect-photos',
            'photo_action_plan' => 'rqc/action-plan-photos',
        ];

        foreach ($items as $index => $item) {
            foreach ($item['defects'] ?? [] as $defectIndex => $defect) {
                foreach ($directories as $key => $directory) {
                    $photo = $defect[$key] ?? null;
                    $removed = filter_var($defect[$key.'_removed'] ?? false, FILTER_VALIDATE_BOOLEAN);

                    if ($photo instanceof UploadedFile) {
                        $items[$index]['defects'][$defectIndex][$key] = $photo->store($directory, 'public');
                    } elseif ($removed) {
                        $items[$index]['defects'][$defectIndex][$key] = null;
                    } elseif ($isUpdate) {
                        unset($items[$index]['defects'][$defectIndex][$key]);
                    } else {
                        $items[$index]['defects'][$defectIndex][$key] = null;
                    }

                    unset($items[$index]['defects'][$defectIndex][$key.'_removed']);
                }
            }
        }

        return $items;
    }
}
