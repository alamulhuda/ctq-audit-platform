<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrder extends EloquentModel
{
    use HasFactory, LogsMasterActivity;

    protected $fillable = [
        'po_number',
        'pwi_no',
        'model_id',
        'article',
        'qty_order',
        'destination',
    ];

    protected function casts(): array
    {
        return [
            'qty_order' => 'integer',
        ];
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(Model::class);
    }
}
