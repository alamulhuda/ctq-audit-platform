<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Article;
use App\Models\Cell;
use App\Models\CtqType;
use App\Models\Model as ProductionModel;
use App\Models\ModelCell;
use App\Models\ModelProcess;
use App\Services\ModelSetupService;
use App\Support\MasterDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ModelController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));

        $models = ProductionModel::query()
            ->withCount([
                'processes',
                'processes as active_processes_count' => fn ($q) => $q->where('is_active', true),
                'articles',
                'uspGroups',
                'cellAssignments as active_cells_count' => fn ($q) => $q->where('is_active', true),
            ])
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (ProductionModel $m): array => [
                'id' => $m->getKey(),
                'name' => $m->name,
                'is_active' => (bool) $m->is_active,
                'photo_url' => $m->photo_path
                    ? Storage::disk('public')->url($m->photo_path).($m->updated_at ? '?v='.$m->updated_at->timestamp : '')
                    : null,
                'processes_count' => (int) $m->processes_count,
                'active_processes_count' => (int) $m->active_processes_count,
                'articles_count' => (int) $m->articles_count,
                'usp_groups_count' => (int) $m->usp_groups_count,
                'active_cells_count' => (int) $m->active_cells_count,
            ])
            ->all();

        $allModels = ProductionModel::query()->orderBy('name')->get(['id', 'name']);

        return Inertia::render('Admin/Models/Index', [
            'models' => $models,
            'allModels' => $allModels,
            'counts' => [
                'all' => ProductionModel::query()->count(),
                'active' => ProductionModel::query()->where('is_active', true)->count(),
                'inactive' => ProductionModel::query()->where('is_active', false)->count(),
            ],
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('models', 'name')],
            'is_active' => ['boolean'],
            'photo' => ['nullable', 'image', 'max:4096'],
        ]);

        $photoPath = $request->hasFile('photo')
            ? $request->file('photo')->store('model-images', 'public')
            : null;

        $model = ProductionModel::query()->create([
            'name' => trim($data['name']),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'photo_path' => $photoPath,
        ]);

        return redirect()
            ->route('admin-v2.models.edit', $model)
            ->with('success', "Model {$model->name} berhasil dibuat. Lengkapi setup CTQ di sini.");
    }

    public function edit(ProductionModel $model): Response
    {
        $model->load([
            'articles:id,code,name',
            'processes' => fn ($q) => $q
                ->with(['area:id,name', 'ctqType:id,name', 'uspGroup:id,name', 'defects'])
                ->orderBy('area_id')
                ->orderBy('sort_order')
                ->orderBy('name'),
            'uspGroups.tqcDefects',
            'cellAssignments',
        ]);

        $cellMap = $model->cellAssignments->keyBy('cell_id');

        $cells = Cell::query()
            ->orderBy('factory')
            ->orderBy('name')
            ->get()
            ->map(function (Cell $cell) use ($cellMap): array {
                $assigned = $cellMap->get($cell->getKey());

                return [
                    'id' => $cell->getKey(),
                    'name' => $cell->name,
                    'factory' => $cell->factory ?: 'Lainnya',
                    'assigned' => $assigned !== null,
                    'is_active' => $assigned ? (bool) $assigned->is_active : false,
                ];
            })
            ->all();

        $allArticles = Article::query()
            ->with('models:id,name')
            ->orderBy('code')
            ->get()
            ->map(function (Article $a) use ($model): array {
                $owner = $a->models->first();

                return [
                    'id' => $a->getKey(),
                    'code' => $a->code,
                    'name' => $a->name,
                    'owner_model_id' => $owner?->getKey(),
                    'owner_model_name' => $owner?->name,
                    'available' => $owner === null || $owner->getKey() === $model->getKey(),
                ];
            })
            ->all();

        $processes = $model->processes->map(fn (ModelProcess $p): array => [
            'id' => $p->getKey(),
            'area_id' => $p->area_id,
            'area_name' => $p->area?->name ?? 'Tanpa Area',
            'ctq_type_id' => $p->ctq_type_id,
            'ctq_type_name' => $p->ctqType?->name ?? '—',
            'usp_group_id' => $p->usp_group_id,
            'usp_group_name' => $p->uspGroup?->name,
            'name' => $p->name,
            'qty_check_default' => (int) $p->qty_check_default,
            'is_usp' => (bool) $p->is_usp,
            'sort_order' => (int) $p->sort_order,
            'is_active' => (bool) $p->is_active,
            'defects' => $p->defects->map(fn ($d): array => [
                'id' => $d->getKey(),
                'name' => $d->name,
                'sort_order' => (int) $d->sort_order,
                'is_active' => (bool) $d->is_active,
            ])->all(),
        ])->all();

        return Inertia::render('Admin/Models/Edit', [
            'model' => [
                'id' => $model->getKey(),
                'name' => $model->name,
                'is_active' => (bool) $model->is_active,
                'photo_url' => $model->photo_path
                    ? Storage::disk('public')->url($model->photo_path).($model->updated_at ? '?v='.$model->updated_at->timestamp : '')
                    : null,
                'article_ids' => $model->articles->pluck('id')->all(),
            ],
            'processes' => $processes,
            'cells' => $cells,
            'articles' => $allArticles,
            'uspGroups' => $model->uspGroups->map(fn ($g): array => [
                'id' => $g->getKey(),
                'name' => $g->name,
                'sort_order' => (int) $g->sort_order,
                'is_active' => (bool) $g->is_active,
                'tqc_defects_count' => $g->tqcDefects->count(),
            ])->all(),
            'options' => [
                'areas' => Area::query()->orderBy('name')->get(['id', 'name']),
                'ctqTypes' => CtqType::query()->orderBy('name')->get(['id', 'name']),
                'otherModels' => ProductionModel::query()
                    ->whereKeyNot($model->getKey())
                    ->orderBy('name')
                    ->get(['id', 'name']),
            ],
        ]);
    }

    public function update(Request $request, ProductionModel $model): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('models', 'name')->ignore($model->getKey())],
            'is_active' => ['boolean'],
            'photo' => ['nullable', 'image', 'max:4096'],
            'remove_photo' => ['boolean'],
            'article_ids' => ['array'],
            'article_ids.*' => ['integer', Rule::exists('articles', 'id')],
        ]);

        $photoPath = $model->photo_path;

        if ((bool) ($data['remove_photo'] ?? false) && $photoPath) {
            Storage::disk('public')->delete($photoPath);
            $photoPath = null;
        }

        if ($request->hasFile('photo')) {
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }
            $photoPath = $request->file('photo')->store('model-images', 'public');
        }

        $model->update([
            'name' => trim($data['name']),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'photo_path' => $photoPath,
        ]);

        if ($request->has('article_ids')) {
            $articleIds = array_values(array_unique(array_map('intval', $data['article_ids'] ?? [])));

            // Pastikan 1 artikel hanya milik 1 model
            DB::transaction(function () use ($model, $articleIds): void {
                if ($articleIds !== []) {
                    DB::table('article_model')
                        ->whereIn('article_id', $articleIds)
                        ->where('model_id', '!=', $model->getKey())
                        ->delete();
                }

                $model->articles()->sync($articleIds);
            });
        }

        return back()->with('success', "Profil model {$model->name} berhasil disimpan.");
    }

    public function destroy(ProductionModel $model): RedirectResponse
    {
        if ($reason = MasterDeletion::reason($model)) {
            return back()->with('error', $reason);
        }

        $name = $model->name;

        if ($model->photo_path) {
            Storage::disk('public')->delete($model->photo_path);
        }

        $model->delete();

        return redirect()
            ->route('admin-v2.models.index')
            ->with('success', "Model {$name} dihapus.");
    }

    public function duplicate(Request $request, ProductionModel $model, ModelSetupService $service): RedirectResponse
    {
        $data = $request->validate([
            'source_model_id' => ['required', 'integer', Rule::exists('models', 'id')],
        ]);

        if ((int) $data['source_model_id'] === (int) $model->getKey()) {
            return back()->with('error', 'Model sumber dan tujuan tidak boleh sama.');
        }

        $source = ProductionModel::query()->findOrFail((int) $data['source_model_id']);
        $stats = $service->duplicate($source, $model);

        return back()->with(
            'success',
            "Setup disalin dari {$source->name}: {$stats['processes_created']} proses baru, {$stats['defects_created']} defect baru ({$stats['processes_skipped']} proses dilewati).",
        );
    }

    public function toggleAreaProcesses(Request $request, ProductionModel $model): RedirectResponse
    {
        $data = $request->validate([
            'area_id' => ['required', 'integer', Rule::exists('areas', 'id')],
            'is_active' => ['required', 'boolean'],
        ]);

        $count = ModelProcess::query()
            ->where('model_id', $model->getKey())
            ->where('area_id', (int) $data['area_id'])
            ->update(['is_active' => (bool) $data['is_active']]);

        $statusLabel = $data['is_active'] ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "{$count} proses pada area tersebut {$statusLabel}.");
    }

    public function syncCells(Request $request, ProductionModel $model): RedirectResponse
    {
        $data = $request->validate([
            'cells' => ['required', 'array'],
            'cells.*.cell_id' => ['required', 'integer', Rule::exists('cells', 'id')],
            'cells.*.is_active' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($model, $data): void {
            foreach ($data['cells'] as $entry) {
                ModelCell::query()->updateOrCreate(
                    [
                        'model_id' => $model->getKey(),
                        'cell_id' => (int) $entry['cell_id'],
                    ],
                    [
                        'is_active' => (bool) $entry['is_active'],
                    ],
                );
            }
        });

        return back()->with('success', 'Visibilitas cell dashboard untuk model ini berhasil diperbarui.');
    }

    public function bulkStatus(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'is_active' => ['required', 'boolean'],
        ]);

        $active = (bool) $data['is_active'];
        $models = ProductionModel::query()->whereIn('id', $data['ids'])->get();

        foreach ($models as $model) {
            if ((bool) $model->is_active !== $active) {
                $model->update(['is_active' => $active]);
            }
        }

        $label = $active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "{$models->count()} model terpilih berhasil {$label}.");
    }
}
