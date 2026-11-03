<?php

namespace App\Filament\Resources;

use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;

abstract class MasterResource extends Resource
{
    /**
     * Only admin may create, edit, or delete master and setup records.
     * Auditor dan roving tidak punya akses panel.
     */
    public static function canCreate(): bool
    {
        return static::isAdmin();
    }

    public static function canEdit(Model $record): bool
    {
        return static::isAdmin();
    }

    public static function canDelete(Model $record): bool
    {
        return static::isAdmin();
    }

    public static function canDeleteAny(): bool
    {
        return static::isAdmin();
    }

    protected static function isAdmin(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }
}
