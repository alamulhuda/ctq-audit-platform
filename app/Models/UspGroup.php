<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kelompok USP untuk halaman Defect CTQ, mis. "Shoes Weight" yang berisi
 * beberapa proses. Defect TQC yang dihitung di grup ini dipetakan manual.
 */
class UspGroup extends EloquentModel
{
    use HasFactory, LogsMasterActivity;

    protected $fillable = [
        'model_id',
        'name',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(Model::class);
    }

    public function processes(): HasMany
    {
        return $this->hasMany(ModelProcess::class)->orderBy('sort_order')->orderBy('name');
    }

    public function tqcDefects(): HasMany
    {
        return $this->hasMany(UspGroupTqcDefect::class)->orderBy('defect_name');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
