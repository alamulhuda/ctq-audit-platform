<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RqcItemDefect extends Model
{
    protected $fillable = [
        'rqc_item_id',
        'process_defect_id',
        'qty',
        'photo',
        'action_plan',
        'photo_action_plan',
        'stop_line_duration',
        'root_cause',
        'corrective',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (RqcItemDefect $defect) => $defect->item?->recalculateQtyDefect());
        static::deleted(fn (RqcItemDefect $defect) => $defect->item?->recalculateQtyDefect());
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(RqcItem::class, 'rqc_item_id');
    }

    public function processDefect(): BelongsTo
    {
        return $this->belongsTo(ProcessDefect::class);
    }
}
