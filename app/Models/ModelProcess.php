<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModelProcess extends EloquentModel
{
    use HasFactory, LogsMasterActivity;

    protected $fillable = [
        'model_id',
        'area_id',
        'ctq_type_id',
        'name',
        'qty_check_default',
        'is_usp',
        'usp_group_id',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'qty_check_default' => 'integer',
            'is_usp' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(Model::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function ctqType(): BelongsTo
    {
        return $this->belongsTo(CtqType::class);
    }

    public function uspGroup(): BelongsTo
    {
        return $this->belongsTo(UspGroup::class);
    }

    public function defects(): HasMany
    {
        return $this->hasMany(ProcessDefect::class)->orderBy('sort_order')->orderBy('name');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
