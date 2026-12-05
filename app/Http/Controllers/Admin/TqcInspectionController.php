<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cell;
use App\Models\Model as ProductionModel;
use App\Models\PurchaseOrder;
use App\Models\TqcDefect;
use App\Models\TqcInspection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TqcInspectionController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $from = trim((string) $request->query('from', '')) ?: null;
        $to = trim((string) $request->query('to', '')) ?: null;
        $cellId = $request->integer('cell_id') ?: null;
        $modelId = $request->integer('model_id') ?: null;
        $category = trim((string) $request->query('category', '')) ?: null;
        $sort = (string) $request->query('sort', 'inspected_date');
        $direction = strtolower((string) $request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query = TqcDefect::query()
            ->with([
                'inspection.cell:id,name,factory',
                'inspection.purchaseOrder:id,po_number,model_id,article,article_id',
                'inspection.purchaseOrder.model:id,name',
                'inspection.article:id,code',
                'inspection.article.models:id,name',
            ])
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('defect_name', 'like', "%{$search}%")
                        ->orWhere('defect_code', 'like', "%{$search}%")
                        ->orWhereHas('inspection.purchaseOrder', fn (Builder $p) => $p->where('po_number', 'like', "%{$search}%"));
                });
            })
            ->when($from, fn (Builder $q, string $date) => $q->whereHas('inspection', fn (Builder $i) => $i->whereDate('inspected_date', '>=', $date)))
            ->when($to, fn (Builder $q, string $date) => $q->whereHas('inspection', fn (Builder $i) => $i->whereDate('inspected_date', '<=', $date)))
            ->when($cellId, fn (Builder $q, int $id) => $q->whereHas('inspection', fn (Builder $i) => $i->where('cell_id', $id)))
            ->when($modelId, fn (Builder $q, int $id) => $q->whereHas('inspection', fn (Builder $i) => $i->forModel($id)))
            ->when($category, fn (Builder $q, string $cat) => $q->whereHas('inspection', fn (Builder $i) => $i->where('category', $cat)));

        match ($sort) {
            'time_start' => $query->orderBy(
                TqcInspection::query()->select('time_start')->whereColumn('tqc_inspections.id', 'tqc_defects.tqc_inspection_id')->limit(1),
                $direction,
            ),
            'cell' => $query->orderBy(
                TqcInspection::query()
                    ->select('cells.name')
                    ->join('cells', 'cells.id', '=', 'tqc_inspections.cell_id')
                    ->whereColumn('tqc_inspections.id', 'tqc_defects.tqc_inspection_id')
                    ->limit(1),
                $direction,
            ),
            'po' => $query->orderBy(
                TqcInspection::query()
                    ->select('purchase_orders.po_number')
                    ->join('purchase_orders', 'purchase_orders.id', '=', 'tqc_inspections.purchase_order_id')
                    ->whereColumn('tqc_inspections.id', 'tqc_defects.tqc_inspection_id')
                    ->limit(1),
                $direction,
            ),
            'category' => $query->orderBy(
                TqcInspection::query()->select('category')->whereColumn('tqc_inspections.id', 'tqc_defects.tqc_inspection_id')->limit(1),
                $direction,
            ),
            'defect_name' => $query->orderBy('defect_name', $direction),
            'qty' => $query->orderBy('qty', $direction),
            default => $query->orderBy(
                TqcInspection::query()->select('inspected_date')->whereColumn('tqc_inspections.id', 'tqc_defects.tqc_inspection_id')->limit(1),
                $direction,
            ),
        };

        $defects = $query
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(function (TqcDefect $d): array {
                $insp = $d->inspection;
                $modelName = $insp?->article?->models?->first()?->name
                    ?? $insp?->purchaseOrder?->model?->name;

                return [
                    'id' => $d->getKey(),
                    'inspection_id' => $insp?->getKey(),
                    'inspected_date' => $insp?->inspected_date?->toDateString(),
                    'inspected_date_label' => $insp?->inspected_date?->format('d M Y'),
                    'time_start' => $insp?->time_start,
                    'hour_label' => $insp?->hourLabel() ?? $insp?->time_start,
                    'cell_id' => $insp?->cell_id,
                    'cell_name' => $insp?->cell?->name,
                    'model_name' => $modelName,
                    'purchase_order_id' => $insp?->purchase_order_id,
                    'po_number' => $insp?->purchaseOrder?->po_number,
                    'article' => $insp?->article?->code ?? $insp?->purchaseOrder?->article,
                    'seq' => $insp?->seq,
                    'category' => $insp?->category,
                    'defect_name' => $d->defect_name,
                    'defect_code' => $d->defect_code,
                    'qty' => (int) $d->qty,
                    'origin' => $d->origin,
                ];
            });

        $categories = TqcInspection::query()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->all();

        return Inertia::render('Admin/Tqc/InspectionsIndex', [
            'defects' => $defects,
            'filters' => [
                'search' => $search,
                'from' => $from ?? '',
                'to' => $to ?? '',
                'cell_id' => $cellId,
                'model_id' => $modelId,
                'category' => $category ?? '',
                'sort' => $sort,
                'direction' => $direction,
            ],
            'options' => [
                'cells' => Cell::query()->orderBy('name')->get(['id', 'name', 'factory']),
                'models' => ProductionModel::query()->orderBy('name')->get(['id', 'name']),
                'orders' => PurchaseOrder::query()
                    ->with('model:id,name')
                    ->orderByDesc('id')
                    ->limit(250)
                    ->get(['id', 'po_number', 'model_id', 'article', 'article_id']),
                'categories' => $categories,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'inspected_date' => ['required', 'date'],
            'time_start' => ['required', 'string', 'max:20'],
            'cell_id' => ['required', 'integer', Rule::exists('cells', 'id')],
            'purchase_order_id' => ['required', 'integer', Rule::exists('purchase_orders', 'id')],
            'seq' => ['nullable', 'integer', 'min:0'],
            'category' => ['nullable', 'string', 'max:100'],
            'defect_name' => ['required', 'string', 'max:255'],
            'defect_code' => ['nullable', 'string', 'max:100'],
            'qty' => ['required', 'integer', 'min:1'],
        ]);

        $po = PurchaseOrder::query()->findOrFail((int) $data['purchase_order_id']);

        $inspection = TqcInspection::query()->firstOrCreate(
            [
                'inspected_date' => $data['inspected_date'],
                'time_start' => trim($data['time_start']),
                'cell_id' => (int) $data['cell_id'],
                'purchase_order_id' => $po->getKey(),
                'article_id' => $po->article_id,
                'seq' => (int) ($data['seq'] ?? 1),
            ],
            [
                'category' => filled($data['category'] ?? null) ? trim((string) $data['category']) : null,
            ],
        );

        $inspection->defects()->create([
            'defect_name' => trim($data['defect_name']),
            'defect_code' => filled($data['defect_code'] ?? null) ? trim((string) $data['defect_code']) : null,
            'qty' => (int) $data['qty'],
            'origin' => TqcDefect::ORIGIN_MANUAL,
        ]);

        return back()->with('success', 'Defect TQC manual berhasil ditambahkan.');
    }

    public function updateDefect(Request $request, TqcDefect $tqcDefect): RedirectResponse
    {
        $data = $request->validate([
            'defect_name' => ['required', 'string', 'max:255'],
            'defect_code' => ['nullable', 'string', 'max:100'],
            'qty' => ['required', 'integer', 'min:1'],
        ]);

        $tqcDefect->update([
            'defect_name' => trim($data['defect_name']),
            'defect_code' => filled($data['defect_code'] ?? null) ? trim((string) $data['defect_code']) : null,
            'qty' => (int) $data['qty'],
        ]);

        return back()->with('success', 'Data defect TQC berhasil diperbarui.');
    }

    public function updateHeader(Request $request, TqcInspection $tqcInspection): RedirectResponse
    {
        $data = $request->validate([
            'inspected_date' => ['required', 'date'],
            'time_start' => ['required', 'string', 'max:20'],
            'cell_id' => ['required', 'integer', Rule::exists('cells', 'id')],
            'purchase_order_id' => ['required', 'integer', Rule::exists('purchase_orders', 'id')],
            'seq' => ['nullable', 'integer', 'min:0'],
            'category' => ['nullable', 'string', 'max:100'],
        ]);

        $po = PurchaseOrder::query()->findOrFail((int) $data['purchase_order_id']);

        $tqcInspection->update([
            'inspected_date' => $data['inspected_date'],
            'time_start' => trim($data['time_start']),
            'cell_id' => (int) $data['cell_id'],
            'purchase_order_id' => $po->getKey(),
            'article_id' => $po->article_id,
            'seq' => (int) ($data['seq'] ?? 1),
            'category' => filled($data['category'] ?? null) ? trim((string) $data['category']) : null,
        ]);

        return back()->with('success', 'Header pemeriksaan TQC berhasil diperbarui.');
    }

    public function destroyDefect(TqcDefect $tqcDefect): RedirectResponse
    {
        $inspection = $tqcDefect->inspection;
        $tqcDefect->delete();

        if ($inspection && $inspection->defects()->count() === 0) {
            $inspection->delete();
        }

        return back()->with('success', 'Baris defect TQC dihapus.');
    }
}
