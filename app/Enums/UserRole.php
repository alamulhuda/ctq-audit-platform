<?php

namespace App\Enums;

enum UserRole: string
{
    case Roving = 'roving';
    case Admin = 'admin';
    case Pembaca = 'pembaca';

    public function label(): string
    {
        return match ($this) {
            self::Roving => 'Roving',
            self::Admin => 'Admin',
            self::Pembaca => 'Pembaca',
        };
    }

    public function canAccessDashboard(): bool
    {
        return $this === self::Admin || $this === self::Pembaca;
    }
}
