<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TqcDefect extends Model
{
    protected $fillable = [
        'tqc_inspection_id',
        'type',
        'defect_name',
        'ctq_type_id',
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

    public function ctqType(): BelongsTo
    {
        return $this->belongsTo(CtqType::class);
    }
}
