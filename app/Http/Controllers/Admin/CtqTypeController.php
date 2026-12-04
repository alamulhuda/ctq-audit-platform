<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CtqType;
use App\Support\MasterDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CtqTypeController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $types = CtqType::query()
            ->withCount('processes')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (CtqType $type): array => [
                'id' => $type->getKey(),
                'name' => $type->name,
                'processes_count' => (int) $type->processes_count,
                'updated_at' => $type->updated_at?->format('d M Y'),
            ]);

        return Inertia::render('Admin/Master/CtqTypes', [
            'ctqTypes' => $types,
            'filters' => ['search' => $search],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('ctq_types', 'name')],
        ]);

        CtqType::query()->create(['name' => trim($data['name'])]);

        return back()->with('success', "Tipe CTQ {$data['name']} berhasil ditambahkan.");
    }

    public function update(Request $request, CtqType $ctqType): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('ctq_types', 'name')->ignore($ctqType->getKey())],
        ]);

        $ctqType->update(['name' => trim($data['name'])]);

        return back()->with('success', "Tipe CTQ {$ctqType->name} berhasil diperbarui.");
    }

    public function destroy(CtqType $ctqType): RedirectResponse
    {
        if ($reason = MasterDeletion::reason($ctqType)) {
            return back()->with('error', $reason);
        }

        $name = $ctqType->name;
        $ctqType->delete();

        return back()->with('success', "Tipe CTQ {$name} dihapus.");
    }
}
