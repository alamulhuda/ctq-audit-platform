<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcessDefect extends Model
{
    use HasFactory, LogsMasterActivity;

    protected $fillable = [
        'model_process_id',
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

    public function process(): BelongsTo
    {
        return $this->belongsTo(ModelProcess::class, 'model_process_id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
