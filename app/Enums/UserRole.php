<?php

namespace App\Enums;

enum UserRole: string
{
    case Roving = 'roving';
    case Admin = 'admin';
    case Auditor = 'auditor';
    case Document = 'document';

    public function label(): string
    {
        return match ($this) {
            self::Roving => 'Roving',
            self::Admin => 'Admin',
            self::Auditor => 'Auditor',
            self::Document => 'Document',
        };
    }

    /**
     * Admin, auditor, dan document dapat membaca dashboard (untuk auditor bisa dibatasi per akun).
     */
    public function canAccessDashboard(): bool
    {
        return $this === self::Admin || $this === self::Auditor || $this === self::Document;
    }

    /**
     * Role yang boleh membuka portal CTQ Document (untuk auditor bisa dibatasi per akun).
     */
    public function canAccessDocuments(): bool
    {
        return $this === self::Admin || $this === self::Auditor || $this === self::Document;
    }

    /**
     * Role yang boleh mengelola (CRUD/upload) CTQ Document di panel /admin.
     */
    public function canManageDocuments(): bool
    {
        return $this === self::Admin || $this === self::Document;
    }

    /**
     * Panel admin penuh hanya untuk admin.
     */
    public function canAccessPanel(): bool
    {
        return $this === self::Admin;
    }

    /**
     * Route tujuan bawaan setelah login.
     */
    public function homeRouteName(): string
    {
        return match ($this) {
            self::Roving => 'rqc.index',
            self::Auditor => 'home',
            self::Admin => 'dashboard',
            self::Document => 'admin.ctq-documents.index',
        };
    }
}
