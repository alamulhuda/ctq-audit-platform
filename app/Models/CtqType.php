<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CtqType extends Model
{
    use HasFactory, LogsMasterActivity;

    protected $fillable = [
        'name',
    ];

    public function processes(): HasMany
    {
        return $this->hasMany(ModelProcess::class);
    }
}
