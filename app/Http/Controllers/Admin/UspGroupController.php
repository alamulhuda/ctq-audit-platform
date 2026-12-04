<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Model as ProductionModel;
use App\Models\TqcDefect;
use App\Models\UspGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UspGroupController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $modelId = $request->integer('model_id') ?: null;

        $groups = UspGroup::query()
            ->with(['model:id,name', 'tqcDefects:id,usp_group_id,defect_name,defect_code'])
            ->withCount('processes')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->when($modelId, fn ($q, int $id) => $q->where('model_id', $id))
            ->orderBy('model_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (UspGroup $g): array => [
                'id' => $g->getKey(),
                'model_id' => $g->model_id,
                'model_name' => $g->model?->name,
                'name' => $g->name,
                'sort_order' => (int) $g->sort_order,
                'is_active' => (bool) $g->is_active,
                'processes_count' => (int) $g->processes_count,
                'tqc_defects' => $g->tqcDefects->map(fn ($d): array => [
                    'defect_name' => $d->defect_name,
                    'defect_code' => $d->defect_code,
                ])->all(),
            ]);

        $tqcDefectSuggestions = TqcDefect::query()
            ->select('defect_name', DB::raw('MAX(defect_code) as defect_code'))
            ->groupBy('defect_name')
            ->orderBy('defect_name')
            ->limit(200)
            ->get()
            ->map(fn ($d): array => [
                'defect_name' => $d->defect_name,
                'defect_code' => $d->defect_code,
            ])
            ->all();

        return Inertia::render('Admin/Setup/UspGroups', [
            'groups' => $groups,
            'models' => ProductionModel::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'tqcDefectSuggestions' => $tqcDefectSuggestions,
            'filters' => [
                'search' => $search,
                'model_id' => $modelId,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'model_id' => ['required', 'integer', Rule::exists('models', 'id')],
            'name' => ['required', 'string', 'max:150'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
            'tqc_defects' => ['array'],
            'tqc_defects.*.defect_name' => ['required', 'string', 'max:255'],
            'tqc_defects.*.defect_code' => ['nullable', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($data): void {
            $group = UspGroup::query()->create([
                'model_id' => (int) $data['model_id'],
                'name' => trim($data['name']),
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->syncTqcDefects($group, $data['tqc_defects'] ?? []);
        });

        return back()->with('success', "Grup USP {$data['name']} berhasil ditambahkan.");
    }

    public function update(Request $request, UspGroup $uspGroup): RedirectResponse
    {
        $data = $request->validate([
            'model_id' => ['required', 'integer', Rule::exists('models', 'id')],
            'name' => ['required', 'string', 'max:150'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
            'tqc_defects' => ['array'],
            'tqc_defects.*.defect_name' => ['required', 'string', 'max:255'],
            'tqc_defects.*.defect_code' => ['nullable', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($uspGroup, $data): void {
            $uspGroup->update([
                'model_id' => (int) $data['model_id'],
                'name' => trim($data['name']),
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->syncTqcDefects($uspGroup, $data['tqc_defects'] ?? []);
        });

        return back()->with('success', "Grup USP {$uspGroup->name} berhasil diperbarui.");
    }

    public function destroy(UspGroup $uspGroup): RedirectResponse
    {
        $name = $uspGroup->name;
        $uspGroup->processes()->update(['usp_group_id' => null]);
        $uspGroup->tqcDefects()->delete();
        $uspGroup->delete();

        return back()->with('success', "Grup USP {$name} dihapus.");
    }

    /**
     * @param  array<int, array{defect_name: string, defect_code?: ?string}>  $rows
     */
    private function syncTqcDefects(UspGroup $group, array $rows): void
    {
        $group->tqcDefects()->delete();

        $seen = [];

        foreach ($rows as $row) {
            $name = trim((string) ($row['defect_name'] ?? ''));

            if ($name === '' || isset($seen[mb_strtolower($name)])) {
                continue;
            }

            $seen[mb_strtolower($name)] = true;
            $group->tqcDefects()->create([
                'defect_name' => $name,
                'defect_code' => filled($row['defect_code'] ?? null) ? trim((string) $row['defect_code']) : null,
            ]);
        }
    }
}
