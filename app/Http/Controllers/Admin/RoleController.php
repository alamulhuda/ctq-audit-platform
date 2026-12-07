<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function __invoke(): Response
    {
        $roles = collect(UserRole::cases())
            ->map(fn (UserRole $role): array => [
                'value' => $role->value,
                'label' => $role->label(),
                'description' => match ($role) {
                    UserRole::Admin => 'Mengelola setup CTQ, master data, input RQC atas nama roving, impor TQC, CTQ Document, dan akses pengguna.',
                    UserRole::Roving => 'Mengisi input RQC dan mengoreksi riwayat sesinya sendiri melalui antarmuka mobile /rqc.',
                    UserRole::Auditor => 'Membaca dashboard CTQ dan/atau portal CTQ Document secara hanya-baca sesuai pembatasan modul & model.',
                    UserRole::Document => 'Mengelola CTQ Document (Assessment Point, Result, dan upload bukti dokumen), melihat portal CTQ Document, serta membaca Dashboard CTQ secara hanya-baca.',
                },
                'access' => array_values(array_filter([
                    $role->canAccessPanel() ? 'Panel Admin (/admin)' : null,
                    $role->canManageDocuments() ? 'Kelola CTQ Document (/admin/ctq-documents)' : null,
                    $role->canAccessDashboard() ? 'Dashboard Auditor (/)' : null,
                    $role->canAccessDocuments() ? 'Portal CTQ Document (/ctq-documents)' : null,
                    $role === UserRole::Roving ? 'Input & Riwayat RQC (/rqc)' : null,
                ])),
                'users_total' => User::query()->where('role', $role->value)->count(),
                'users_active' => User::query()->where('role', $role->value)->where('is_active', true)->count(),
            ])
            ->all();

        return Inertia::render('Admin/Roles/Index', [
            'roles' => $roles,
        ]);
    }
}
