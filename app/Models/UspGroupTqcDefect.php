<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pemetaan satu defect TQC (nama dan/atau kode) ke grup USP.
 */
class UspGroupTqcDefect extends Model
{
    use HasFactory, LogsMasterActivity;

    protected $fillable = [
        'usp_group_id',
        'defect_name',
        'defect_code',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(UspGroup::class, 'usp_group_id');
    }
}
