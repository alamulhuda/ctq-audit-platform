<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Support\MasterDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AreaController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $areas = Area::query()
            ->withCount('processes')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Area $area): array => [
                'id' => $area->getKey(),
                'name' => $area->name,
                'processes_count' => (int) $area->processes_count,
                'updated_at' => $area->updated_at?->format('d M Y'),
            ]);

        return Inertia::render('Admin/Master/Areas', [
            'areas' => $areas,
            'filters' => ['search' => $search],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('areas', 'name')],
        ]);

        Area::query()->create(['name' => trim($data['name'])]);

        return back()->with('success', "Area {$data['name']} berhasil ditambahkan.");
    }

    public function update(Request $request, Area $area): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('areas', 'name')->ignore($area->getKey())],
        ]);

        $area->update(['name' => trim($data['name'])]);

        return back()->with('success', "Area {$area->name} berhasil diperbarui.");
    }

    public function destroy(Area $area): RedirectResponse
    {
        if ($reason = MasterDeletion::reason($area)) {
            return back()->with('error', $reason);
        }

        $name = $area->name;
        $area->delete();

        return back()->with('success', "Area {$name} dihapus.");
    }
}
