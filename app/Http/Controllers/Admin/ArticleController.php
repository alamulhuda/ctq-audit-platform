<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Model as ProductionModel;
use App\Support\ArticleCode;
use App\Support\MasterDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ArticleController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $mapping = trim((string) $request->query('mapping', ''));
        $modelId = $request->integer('model_id') ?: null;

        $articles = Article::query()
            ->with('models:id,name')
            ->withCount('tqcInspections')
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search): void {
                $sub->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            }))
            ->when($mapping === 'mapped', fn ($q) => $q->whereHas('models'))
            ->when($mapping === 'unmapped', fn ($q) => $q->whereDoesntHave('models'))
            ->when($modelId, fn ($q, int $id) => $q->whereHas('models', fn ($m) => $m->where('models.id', $id)))
            ->orderBy('code')
            ->paginate(20)
            ->withQueryString()
            ->through(function (Article $article): array {
                $model = $article->models->first();

                return [
                    'id' => $article->getKey(),
                    'code' => $article->code,
                    'name' => $article->name,
                    'is_active' => (bool) $article->is_active,
                    'model_id' => $model?->getKey(),
                    'model_name' => $model?->name,
                    'tqc_count' => (int) $article->tqc_inspections_count,
                ];
            });

        return Inertia::render('Admin/Master/Articles', [
            'articles' => $articles,
            'counts' => [
                'all' => Article::query()->count(),
                'mapped' => Article::query()->whereHas('models')->count(),
                'unmapped' => Article::query()->whereDoesntHave('models')->count(),
            ],
            'models' => ProductionModel::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'filters' => [
                'search' => $search,
                'mapping' => $mapping,
                'model_id' => $modelId,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'code' => ArticleCode::normalize($request->input('code')),
        ]);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:60', Rule::unique('articles', 'code')],
            'name' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'model_id' => ['nullable', 'integer', Rule::exists('models', 'id')],
        ]);

        $article = Article::query()->create([
            'code' => $data['code'],
            'name' => $data['name'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        if (! empty($data['model_id'])) {
            $article->models()->sync([(int) $data['model_id']]);
        }

        return back()->with('success', "Artikel {$article->code} berhasil ditambahkan.");
    }

    public function update(Request $request, Article $article): RedirectResponse
    {
        $request->merge([
            'code' => ArticleCode::normalize($request->input('code')),
        ]);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:60', Rule::unique('articles', 'code')->ignore($article->getKey())],
            'name' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'model_id' => ['nullable', 'integer', Rule::exists('models', 'id')],
        ]);

        $article->update([
            'code' => $data['code'],
            'name' => $data['name'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $article->models()->sync(! empty($data['model_id']) ? [(int) $data['model_id']] : []);

        return back()->with('success', "Artikel {$article->code} berhasil diperbarui.");
    }

    public function destroy(Article $article): RedirectResponse
    {
        if ($reason = MasterDeletion::reason($article)) {
            return back()->with('error', $reason);
        }

        $code = $article->code;
        $article->models()->detach();
        $article->delete();

        return back()->with('success', "Artikel {$code} dihapus.");
    }
}
