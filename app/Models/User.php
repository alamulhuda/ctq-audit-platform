<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nik',
        'name',
        'email',
        'password',
        'role',
        'is_active',
        'can_access_dashboard',
        'can_access_documents',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'can_access_dashboard' => 'boolean',
            'can_access_documents' => 'boolean',
        ];
    }

    public function canAccessPanel(): bool
    {
        return $this->is_active && $this->role->canAccessPanel();
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isRoving(): bool
    {
        return $this->role === UserRole::Roving;
    }

    public function isAuditor(): bool
    {
        return $this->role === UserRole::Auditor;
    }

    public function isDocumentManager(): bool
    {
        return $this->role === UserRole::Document;
    }

    /**
     * Model yang ditugaskan ke pengguna ini (roving: input RQC; auditor: pembatasan model).
     */
    public function models(): BelongsToMany
    {
        return $this->belongsToMany(Model::class, 'model_user')->withTimestamps();
    }

    /**
     * Roving tanpa penugasan tidak boleh input model apa pun.
     */
    public function hasModel(int $modelId): bool
    {
        return $this->models()->whereKey($modelId)->exists();
    }

    /**
     * Daftar ID model yang dibatasi untuk auditor; null artinya boleh lihat semua model aktif.
     *
     * @return list<int>|null
     */
    public function restrictedModelIds(): ?array
    {
        if (! $this->isAuditor()) {
            return null;
        }

        $ids = $this->relationLoaded('models')
            ? $this->models->pluck('id')->map(fn ($id): int => (int) $id)->values()->all()
            : $this->models()->pluck('models.id')->map(fn ($id): int => (int) $id)->values()->all();

        return $ids === [] ? null : $ids;
    }

    public function canViewModel(int $modelId): bool
    {
        $restricted = $this->restrictedModelIds();

        return $restricted === null || in_array($modelId, $restricted, true);
    }

    public function canAccessDashboard(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isAdmin() || $this->isDocumentManager()) {
            return true;
        }

        if ($this->isAuditor()) {
            return (bool) ($this->can_access_dashboard ?? true);
        }

        return false;
    }

    public function canAccessDocuments(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isAdmin() || $this->isDocumentManager()) {
            return true;
        }

        if ($this->isAuditor()) {
            return (bool) ($this->can_access_documents ?? true);
        }

        return false;
    }

    public function canManageDocuments(): bool
    {
        return $this->is_active && $this->role->canManageDocuments();
    }

    /**
     * Route tujuan setelah login, ditentukan oleh role & izin modul auditor.
     */
    public function homeRouteName(): string
    {
        if ($this->isAuditor()) {
            if (! $this->canAccessDashboard() && $this->canAccessDocuments()) {
                return 'ctq-documents.index';
            }

            return 'dashboard';
        }

        return $this->role->homeRouteName();
    }
}
