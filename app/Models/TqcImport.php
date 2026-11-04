<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TqcImport extends Model
{
    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'user_id',
        'file_name',
        'status',
        'rows_read',
        'rows_imported',
        'rows_created',
        'rows_skipped',
        'rows_failed',
        'defect_qty',
        'header',
        'mapping',
        'failed_rows',
        'imported_at',
    ];

    protected function casts(): array
    {
        return [
            'rows_read' => 'integer',
            'rows_imported' => 'integer',
            'rows_created' => 'integer',
            'rows_skipped' => 'integer',
            'rows_failed' => 'integer',
            'defect_qty' => 'integer',
            'header' => 'array',
            'mapping' => 'array',
            'failed_rows' => 'array',
            'imported_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(TqcInspection::class);
    }
}
