<?php

namespace App\Enums;

enum UserRole: string
{
    case Roving = 'roving';
    case Admin = 'admin';
    case Auditor = 'auditor';

    public function label(): string
    {
        return match ($this) {
            self::Roving => 'Roving',
            self::Admin => 'Admin',
            self::Auditor => 'Auditor',
        };
    }

    /**
     * Auditor hanya membaca dashboard. Roving tidak (dia hanya input RQC).
     */
    public function canAccessDashboard(): bool
    {
        return $this === self::Admin || $this === self::Auditor;
    }

    /**
     * Panel Filament hanya untuk admin: setup, verifikasi, dan input RQC
     * atas nama roving.
     */
    public function canAccessPanel(): bool
    {
        return $this === self::Admin;
    }

    /**
     * Route tujuan setelah login. Satu-satunya tempat menentukan "rumah"
     * tiap role.
     */
    public function homeRouteName(): string
    {
        return match ($this) {
            self::Roving => 'rqc.index',
            self::Auditor => 'dashboard',
            // Admin login lewat Vue `/login` mendarat di dashboard. Panel
            // Filament dibuka lewat menu Admin.
            self::Admin => 'dashboard',
        };
    }
}
