<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Model extends EloquentModel
{
    use HasFactory, LogsMasterActivity;

    protected $fillable = [
        'name',
        'photo_path',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /**
     * Artikel/SKU yang dipetakan admin ke model ini. TQC memakai kode artikel
     * untuk menentukan model, bukan nama model pada file ERP.
     */
    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(Article::class, 'article_model')->withTimestamps();
    }

    public function processes(): HasMany
    {
        return $this->hasMany(ModelProcess::class);
    }

    /**
     * Grup USP (tab halaman Defect CTQ) milik model ini.
     */
    public function uspGroups(): HasMany
    {
        return $this->hasMany(UspGroup::class)->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Penugasan cell untuk filter dashboard model ini.
     */
    public function cellAssignments(): HasMany
    {
        return $this->hasMany(ModelCell::class);
    }

    /**
     * Roving yang ditugaskan menginput model ini.
     */
    public function rovers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'model_user')->withTimestamps();
    }

    /**
     * CTQ Audit Document milik model ini (1 model = 1 dokumen).
     */
    public function ctqDocument(): HasOne
    {
        return $this->hasOne(CtqDocument::class, 'model_id');
    }
}
