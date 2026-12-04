<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Model as ProductionModel;
use App\Models\PurchaseOrder;
use App\Support\MasterDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $modelId = $request->integer('model_id') ?: null;

        $orders = PurchaseOrder::query()
            ->with(['model:id,name', 'articleMaster:id,code,name'])
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search): void {
                $sub->where('po_number', 'like', "%{$search}%")
                    ->orWhere('pwi_no', 'like', "%{$search}%")
                    ->orWhere('article', 'like', "%{$search}%")
                    ->orWhere('destination', 'like', "%{$search}%");
            }))
            ->when($modelId, fn ($q, int $id) => $q->where('model_id', $id))
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (PurchaseOrder $po): array => [
                'id' => $po->getKey(),
                'po_number' => $po->po_number,
                'pwi_no' => $po->pwi_no,
                'model_id' => $po->model_id,
                'model_name' => $po->model?->name,
                'article_id' => $po->article_id,
                'article' => $po->articleMaster?->code ?? $po->article,
                'qty_order' => $po->qty_order,
                'destination' => $po->destination,
            ]);

        return Inertia::render('Admin/Master/PurchaseOrders', [
            'orders' => $orders,
            'models' => ProductionModel::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'articles' => Article::query()->orderBy('code')->get(['id', 'code', 'name']),
            'filters' => [
                'search' => $search,
                'model_id' => $modelId,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'po_number' => ['required', 'string', 'max:100', Rule::unique('purchase_orders', 'po_number')],
            'model_id' => ['required', 'integer', Rule::exists('models', 'id')],
            'article_id' => ['nullable', 'integer', Rule::exists('articles', 'id')],
            'article' => ['nullable', 'string', 'max:100'],
            'pwi_no' => ['nullable', 'string', 'max:100'],
            'qty_order' => ['nullable', 'integer', 'min:0'],
            'destination' => ['nullable', 'string', 'max:100'],
        ]);

        PurchaseOrder::query()->create([
            'po_number' => trim($data['po_number']),
            'model_id' => (int) $data['model_id'],
            'article_id' => ! empty($data['article_id']) ? (int) $data['article_id'] : null,
            'article' => filled($data['article'] ?? null) ? trim((string) $data['article']) : null,
            'pwi_no' => filled($data['pwi_no'] ?? null) ? trim((string) $data['pwi_no']) : null,
            'qty_order' => $data['qty_order'] ?? null,
            'destination' => filled($data['destination'] ?? null) ? trim((string) $data['destination']) : null,
        ]);

        return back()->with('success', "PO {$data['po_number']} berhasil ditambahkan.");
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $data = $request->validate([
            'po_number' => ['required', 'string', 'max:100', Rule::unique('purchase_orders', 'po_number')->ignore($purchaseOrder->getKey())],
            'model_id' => ['required', 'integer', Rule::exists('models', 'id')],
            'article_id' => ['nullable', 'integer', Rule::exists('articles', 'id')],
            'article' => ['nullable', 'string', 'max:100'],
            'pwi_no' => ['nullable', 'string', 'max:100'],
            'qty_order' => ['nullable', 'integer', 'min:0'],
            'destination' => ['nullable', 'string', 'max:100'],
        ]);

        $purchaseOrder->update([
            'po_number' => trim($data['po_number']),
            'model_id' => (int) $data['model_id'],
            'article_id' => ! empty($data['article_id']) ? (int) $data['article_id'] : null,
            'article' => filled($data['article'] ?? null) ? trim((string) $data['article']) : null,
            'pwi_no' => filled($data['pwi_no'] ?? null) ? trim((string) $data['pwi_no']) : null,
            'qty_order' => $data['qty_order'] ?? null,
            'destination' => filled($data['destination'] ?? null) ? trim((string) $data['destination']) : null,
        ]);

        return back()->with('success', "PO {$purchaseOrder->po_number} berhasil diperbarui.");
    }

    public function destroy(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        if ($reason = MasterDeletion::reason($purchaseOrder)) {
            return back()->with('error', $reason);
        }

        $number = $purchaseOrder->po_number;
        $purchaseOrder->delete();

        return back()->with('success', "PO {$number} dihapus.");
    }
}
