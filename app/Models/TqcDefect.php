<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TqcDefect extends Model
{
    use LogsMasterActivity;

    protected $fillable = [
        'tqc_inspection_id',
        'defect_name',
        'defect_code',
        'qty',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
        ];
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(TqcInspection::class, 'tqc_inspection_id');
    }
}
