<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cell;
use App\Support\FactoryName;
use App\Support\MasterDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CellController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $factory = trim((string) $request->query('factory', ''));

        $cells = Cell::query()
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search): void {
                $sub->where('name', 'like', "%{$search}%")
                    ->orWhere('factory', 'like', "%{$search}%");
            }))
            ->when($factory !== '', fn ($q) => $q->where('factory', $factory))
            ->orderBy('factory')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Cell $cell): array => [
                'id' => $cell->getKey(),
                'name' => $cell->name,
                'factory' => $cell->factory,
                'updated_at' => $cell->updated_at?->format('d M Y'),
            ]);

        $factories = Cell::query()
            ->whereNotNull('factory')
            ->where('factory', '!=', '')
            ->distinct()
            ->orderBy('factory')
            ->pluck('factory')
            ->all();

        return Inertia::render('Admin/Master/Cells', [
            'cells' => $cells,
            'factories' => $factories,
            'filters' => ['search' => $search, 'factory' => $factory],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('cells', 'name')],
            'factory' => ['nullable', 'string', 'max:100'],
        ]);

        $factory = $this->normalizeFactory($data['factory'] ?? null);

        Cell::query()->create([
            'name' => trim($data['name']),
            'factory' => $factory,
        ]);

        return back()->with('success', "Cell {$data['name']} berhasil ditambahkan.");
    }

    public function update(Request $request, Cell $cell): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('cells', 'name')->ignore($cell->getKey())],
            'factory' => ['nullable', 'string', 'max:100'],
        ]);

        $factory = $this->normalizeFactory($data['factory'] ?? null);

        $cell->update([
            'name' => trim($data['name']),
            'factory' => $factory,
        ]);

        return back()->with('success', "Cell {$cell->name} berhasil diperbarui.");
    }

    public function destroy(Cell $cell): RedirectResponse
    {
        if ($reason = MasterDeletion::reason($cell)) {
            return back()->with('error', $reason);
        }

        $name = $cell->name;
        $cell->delete();

        return back()->with('success', "Cell {$name} dihapus.");
    }

    private function normalizeFactory(?string $raw): ?string
    {
        $clean = trim((string) $raw);

        if ($clean === '') {
            return null;
        }

        $key = FactoryName::key($clean);
        $matching = Cell::query()
            ->whereNotNull('factory')
            ->pluck('factory')
            ->filter(fn (string $existing): bool => FactoryName::key($existing) === $key)
            ->push($clean);

        return FactoryName::preferred($matching) ?? $clean;
    }
}
