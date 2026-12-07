<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\Model as ProductionModel;
use App\Models\User;
use App\Support\MasterDeletion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $role = trim((string) $request->query('role', ''));
        $modelId = $request->integer('model_id') ?: null;

        $users = User::query()
            ->with('models:id,name')
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('nik', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when(in_array($role, array_column(UserRole::cases(), 'value'), true), fn (Builder $q) => $q->where('role', $role))
            ->when($modelId, fn (Builder $q, int $id) => $q->whereHas('models', fn (Builder $m) => $m->where('models.id', $id)))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $user): array => [
                'id' => $user->getKey(),
                'name' => $user->name,
                'nik' => $user->nik,
                'email' => $user->email,
                'role' => $user->role->value,
                'role_label' => $user->role->label(),
                'is_active' => (bool) $user->is_active,
                'can_access_dashboard' => (bool) ($user->can_access_dashboard ?? true),
                'can_access_documents' => (bool) ($user->can_access_documents ?? true),
                'is_self' => $user->getKey() === $request->user()?->getKey(),
                'model_ids' => $user->models->pluck('id')->all(),
                'models' => $user->models->map(fn ($m): array => ['id' => $m->id, 'name' => $m->name])->all(),
            ]);

        $counts = [
            'all' => User::query()->count(),
            'admin' => User::query()->where('role', UserRole::Admin)->count(),
            'roving' => User::query()->where('role', UserRole::Roving)->count(),
            'auditor' => User::query()->where('role', UserRole::Auditor)->count(),
            'document' => User::query()->where('role', UserRole::Document)->count(),
        ];

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'counts' => $counts,
            'filters' => [
                'search' => $search,
                'role' => $role,
                'model_id' => $modelId,
            ],
            'roles' => array_map(fn (UserRole $r): array => [
                'value' => $r->value,
                'label' => $r->label(),
            ], UserRole::cases()),
            'models' => ProductionModel::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $user = User::query()->create([
            'name' => $data['name'],
            'nik' => filled($data['nik'] ?? null) ? trim((string) $data['nik']) : null,
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => $data['role'],
            'is_active' => (bool) ($data['is_active'] ?? true),
            'can_access_dashboard' => (bool) ($data['can_access_dashboard'] ?? true),
            'can_access_documents' => (bool) ($data['can_access_documents'] ?? true),
        ]);

        if (in_array($user->role, [UserRole::Roving, UserRole::Auditor], true)) {
            $user->models()->sync($data['model_ids'] ?? []);
        }

        return back()->with('success', "Pengguna {$user->name} berhasil ditambahkan.");
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $isSelf = $user->getKey() === $request->user()?->getKey();

        if ($isSelf && $data['role'] !== UserRole::Admin->value) {
            return back()->with('error', 'Peran akun sendiri tidak bisa diturunkan.');
        }

        if ($isSelf && ! (bool) ($data['is_active'] ?? true)) {
            return back()->with('error', 'Akun sendiri tidak bisa dinonaktifkan.');
        }

        $payload = [
            'name' => $data['name'],
            'nik' => filled($data['nik'] ?? null) ? trim((string) $data['nik']) : null,
            'email' => $data['email'],
            'role' => $data['role'],
            'is_active' => (bool) ($data['is_active'] ?? true),
            'can_access_dashboard' => (bool) ($data['can_access_dashboard'] ?? true),
            'can_access_documents' => (bool) ($data['can_access_documents'] ?? true),
        ];

        if (filled($data['password'] ?? null)) {
            $payload['password'] = $data['password'];
        }

        $user->update($payload);

        if (in_array($user->role, [UserRole::Roving, UserRole::Auditor], true)) {
            $user->models()->sync($data['model_ids'] ?? []);
        } else {
            $user->models()->detach();
        }

        return back()->with('success', "Pengguna {$user->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->getKey() === $request->user()?->getKey()) {
            return back()->with('error', 'Akun sendiri tidak bisa dihapus.');
        }

        $reason = MasterDeletion::reason($user);

        if ($reason !== null) {
            return back()->with('error', $reason.' Nonaktifkan akun ini sebagai gantinya.');
        }

        $name = $user->name;
        $user->models()->detach();
        $user->delete();

        return back()->with('success', "Pengguna {$name} dihapus.");
    }
}
