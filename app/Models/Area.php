<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Area extends Model
{
    use HasFactory, LogsMasterActivity;

    protected $fillable = [
        'name',
    ];

    public function processes(): HasMany
    {
        return $this->hasMany(ModelProcess::class);
    }

    public function rqcInspections(): BelongsToMany
    {
        return $this->belongsToMany(RqcInspection::class, 'rqc_inspection_areas')
            ->withTimestamps();
    }
}
