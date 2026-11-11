<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRqcInspectionRequest;
use App\Models\Area;
use App\Models\Cell;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\Setting;
use App\Services\RqcInspectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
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
            ]);

        $todayCount = RqcInspection::query()
            ->forUser($user)
            ->whereDate('inspected_date', today())
            ->count();

        return Inertia::render('Rqc/Index', [
            'models' => $models,
            'hasAssignments' => $user->models()->exists(),
            'todayCount' => $todayCount,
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
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Area $area): array => ['id' => $area->id, 'name' => $area->name]);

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
            ->get(['id', 'po_number', 'article', 'destination'])
            ->map(fn (PurchaseOrder $po): array => [
                'id' => $po->id,
                'po_number' => $po->po_number,
                'article' => $po->article,
                'destination' => $po->destination,
            ]);

        $doneToday = RqcInspection::query()
            ->forUser($request->user())
            ->whereDate('inspected_date', today())
            ->get(['area_id', 'checking_time', 'cell_id'])
            ->map(fn (RqcInspection $inspection): array => [
                'area_id' => $inspection->area_id,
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
            'sampleSize' => max(1, (int) Setting::get('rqc_sample_size', 20)),
            'doneToday' => $doneToday,
        ]);
    }

    /**
     * Proses + defect untuk satu area, dipakai wizard setelah area dipilih.
     */
    public function setup(Request $request, ProductionModel $model): JsonResponse
    {
        abort_if(! $model->is_active, 404, 'Model ini sudah dinonaktifkan.');
        $this->ensureModelIsAssigned($request, $model);

        $areaId = (int) $request->integer('area_id');

        $processes = ModelProcess::query()
            ->active()
            ->where('model_id', $model->id)
            ->where('area_id', $areaId)
            ->with(['defects' => fn ($query) => $query->active(), 'ctqType'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (ModelProcess $process): array => [
                'id' => $process->id,
                'name' => $process->name,
                'ctq_type' => $process->ctqType?->name,
                'qty_check' => (int) $process->qty_check_default,
                'is_usp' => (bool) $process->is_usp,
                'defects' => $process->defects->map(fn ($defect): array => [
                    'id' => $defect->id,
                    'name' => $defect->name,
                ])->values(),
            ]);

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
            'area_id' => ['required', 'integer'],
        ]);

        $exists = RqcInspection::query()
            ->forUser($request->user())
            ->whereDate('inspected_date', $validated['inspected_date'])
            ->where('checking_time', $validated['checking_time'])
            ->where('cell_id', $validated['cell_id'])
            ->where('area_id', $validated['area_id'])
            ->exists();

        return response()->json([
            'exists' => $exists,
            'message' => $exists
                ? 'Sesi ini sudah diinput. Pilih waktu, cell, atau area lain.'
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

        $this->service->create($data, $request->user());

        return redirect()
            ->route('rqc.history')
            ->with('success', 'Sesi RQC tersimpan.');
    }

    /**
     * Riwayat sesi milik roving.
     */
    public function history(Request $request): Response
    {
        $sessions = RqcInspection::query()
            ->forUser($request->user())
            ->with([
                'model:id,name',
                'area:id,name',
                'cell:id,name',
                'purchaseOrder:id,po_number,article',
                'items:id,rqc_inspection_id,qty_check,qty_defect',
            ])
            ->withSum('items as items_sum_qty_defect', 'qty_defect')
            ->latest('inspected_date')
            ->latest('id')
            ->paginate(15)
            ->through(fn (RqcInspection $inspection): array => [
                'id' => $inspection->id,
                'inspected_date' => $inspection->inspected_date->toDateString(),
                'checking_time' => $inspection->checking_time,
                'model' => $inspection->model?->name,
                'area' => $inspection->area?->name,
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
        ]);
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
     * Simpan foto ke disk `public`, kembalikan path untuk service.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function storePhotos(array $items): array
    {
        foreach ($items as $index => $item) {
            $photo = $item['photo'] ?? null;

            if ($photo instanceof UploadedFile) {
                $items[$index]['photo'] = $photo->store('rqc/defect-photos', 'public');
            } else {
                $items[$index]['photo'] = null;
            }

            unset($items[$index]['photo_action_plan']);
        }

        return $items;
    }
}
