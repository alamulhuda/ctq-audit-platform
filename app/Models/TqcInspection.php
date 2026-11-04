<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TqcInspection extends Model
{
    protected $fillable = [
        'tqc_import_id',
        'inspected_date',
        'time_start',
        'time_end',
        'cell_id',
        'purchase_order_id',
        'seq',
        'category',
    ];

    protected function casts(): array
    {
        return [
            'inspected_date' => 'date',
            'seq' => 'integer',
        ];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(TqcImport::class, 'tqc_import_id');
    }

    public function cell(): BelongsTo
    {
        return $this->belongsTo(Cell::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function defects(): HasMany
    {
        return $this->hasMany(TqcDefect::class);
    }
}
