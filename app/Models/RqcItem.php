<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RqcItem extends Model
{
    protected $fillable = [
        'rqc_inspection_id',
        'model_process_id',
        'ctq_type_id',
        'qty_check',
        'qty_defect',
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
            'qty_check' => 'integer',
            'qty_defect' => 'integer',
        ];
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(RqcInspection::class, 'rqc_inspection_id');
    }

    public function process(): BelongsTo
    {
        return $this->belongsTo(ModelProcess::class, 'model_process_id');
    }

    public function ctqType(): BelongsTo
    {
        return $this->belongsTo(CtqType::class);
    }

    public function defects(): HasMany
    {
        return $this->hasMany(RqcItemDefect::class);
    }

    public function recalculateQtyDefect(): void
    {
        $qty = (int) $this->defects()->sum('qty');

        if ($this->qty_defect === $qty) {
            return;
        }

        $this->forceFill(['qty_defect' => $qty])->saveQuietly();
    }

    public function getDefectRateAttribute(): float
    {
        return $this->qty_check > 0
            ? $this->qty_defect / $this->qty_check
            : 0.0;
    }

    public function getPassRateAttribute(): float
    {
        return 1 - $this->defect_rate;
    }
}
