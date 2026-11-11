<?php

namespace App\Models;

use App\Enums\UserRole;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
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
        ];
    }

    public function canAccessPanel(Panel $panel): bool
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

    /**
     * Model yang boleh diinput roving ini. Diatur admin di panel.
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

    public function canAccessDashboard(): bool
    {
        return $this->is_active && $this->role->canAccessDashboard();
    }

    /**
     * Route tujuan setelah login, ditentukan oleh role.
     *
     * Ini satu-satunya tempat menentukan "rumah" tiap role.
     */
    public function homeRouteName(): string
    {
        return $this->role->homeRouteName();
    }
}
