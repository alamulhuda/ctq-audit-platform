<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\CtqType;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Support\MasterDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ModelProcessController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $modelId = $request->integer('model_id') ?: null;
        $areaId = $request->integer('area_id') ?: null;
        $status = trim((string) $request->query('status', ''));

        $processes = ModelProcess::query()
            ->with(['model:id,name', 'area:id,name', 'ctqType:id,name', 'uspGroup:id,name'])
            ->withCount('defects')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->when($modelId, fn ($q, int $id) => $q->where('model_id', $id))
            ->when($areaId, fn ($q, int $id) => $q->where('area_id', $id))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('model_id')
            ->orderBy('area_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ModelProcess $p): array => [
                'id' => $p->getKey(),
                'model_id' => $p->model_id,
                'model_name' => $p->model?->name,
                'area_id' => $p->area_id,
                'area_name' => $p->area?->name,
                'ctq_type_id' => $p->ctq_type_id,
                'ctq_type_name' => $p->ctqType?->name,
                'usp_group_name' => $p->uspGroup?->name,
                'name' => $p->name,
                'qty_check_default' => (int) $p->qty_check_default,
                'is_usp' => (bool) $p->is_usp,
                'is_active' => (bool) $p->is_active,
                'defects_count' => (int) $p->defects_count,
            ]);

        return Inertia::render('Admin/Setup/Processes', [
            'processes' => $processes,
            'options' => [
                'models' => ProductionModel::query()->orderBy('name')->get(['id', 'name']),
                'areas' => Area::query()->orderBy('name')->get(['id', 'name']),
                'ctqTypes' => CtqType::query()->orderBy('name')->get(['id', 'name']),
            ],
            'filters' => [
                'search' => $search,
                'model_id' => $modelId,
                'area_id' => $areaId,
                'status' => $status,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'model_id' => ['required', 'integer', Rule::exists('models', 'id')],
            'area_id' => ['required', 'integer', Rule::exists('areas', 'id')],
            'ctq_type_id' => ['required', 'integer', Rule::exists('ctq_types', 'id')],
            'usp_group_id' => ['nullable', 'integer', Rule::exists('usp_groups', 'id')],
            'name' => ['required', 'string', 'max:150'],
            'qty_check_default' => ['required', 'integer', 'min:1', 'max:500'],
            'is_usp' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        ModelProcess::query()->create([
            'model_id' => (int) $data['model_id'],
            'area_id' => (int) $data['area_id'],
            'ctq_type_id' => (int) $data['ctq_type_id'],
            'usp_group_id' => ! empty($data['usp_group_id']) ? (int) $data['usp_group_id'] : null,
            'name' => trim($data['name']),
            'qty_check_default' => (int) $data['qty_check_default'],
            'is_usp' => (bool) ($data['is_usp'] ?? false),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        return back()->with('success', "Proses {$data['name']} berhasil ditambahkan.");
    }

    public function update(Request $request, ModelProcess $modelProcess): RedirectResponse
    {
        $data = $request->validate([
            'area_id' => ['required', 'integer', Rule::exists('areas', 'id')],
            'ctq_type_id' => ['required', 'integer', Rule::exists('ctq_types', 'id')],
            'usp_group_id' => ['nullable', 'integer', Rule::exists('usp_groups', 'id')],
            'name' => ['required', 'string', 'max:150'],
            'qty_check_default' => ['required', 'integer', 'min:1', 'max:500'],
            'is_usp' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        $modelProcess->update([
            'area_id' => (int) $data['area_id'],
            'ctq_type_id' => (int) $data['ctq_type_id'],
            'usp_group_id' => ! empty($data['usp_group_id']) ? (int) $data['usp_group_id'] : null,
            'name' => trim($data['name']),
            'qty_check_default' => (int) $data['qty_check_default'],
            'is_usp' => (bool) ($data['is_usp'] ?? false),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        return back()->with('success', "Proses {$modelProcess->name} berhasil diperbarui.");
    }

    public function destroy(ModelProcess $modelProcess): RedirectResponse
    {
        if ($reason = MasterDeletion::reason($modelProcess)) {
            return back()->with('error', $reason);
        }

        $name = $modelProcess->name;
        $modelProcess->delete();

        return back()->with('success', "Proses {$name} dihapus.");
    }

    public function bulkStatus(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', Rule::exists('model_processes', 'id')],
            'is_active' => ['required', 'boolean'],
        ]);

        $count = ModelProcess::query()
            ->whereIn('id', $data['ids'])
            ->update(['is_active' => (bool) $data['is_active']]);

        $label = $data['is_active'] ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "{$count} proses berhasil {$label}.");
    }

    public function storeDefect(Request $request, ModelProcess $modelProcess): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        $modelProcess->defects()->create([
            'name' => trim($data['name']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        return back()->with('success', "Defect {$data['name']} ditambahkan ke proses {$modelProcess->name}.");
    }

    public function updateDefect(Request $request, ProcessDefect $processDefect): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        $processDefect->update([
            'name' => trim($data['name']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        return back()->with('success', "Defect {$processDefect->name} diperbarui.");
    }

    public function destroyDefect(ProcessDefect $processDefect): RedirectResponse
    {
        if ($reason = MasterDeletion::reason($processDefect)) {
            return back()->with('error', $reason);
        }

        $name = $processDefect->name;
        $processDefect->delete();

        return back()->with('success', "Defect {$name} dihapus.");
    }
}
