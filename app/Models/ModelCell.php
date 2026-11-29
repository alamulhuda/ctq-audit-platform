<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penugasan cell ke model. `is_active = false` menyembunyikan cell dari
 * filter dashboard model tersebut tanpa menghapus riwayatnya.
 */
class ModelCell extends EloquentModel
{
    use LogsMasterActivity;

    protected $table = 'model_cell';

    protected $fillable = [
        'model_id',
        'cell_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(Model::class, 'model_id');
    }

    public function cell(): BelongsTo
    {
        return $this->belongsTo(Cell::class);
    }
}
