<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CtqDocumentPoint extends EloquentModel
{
    use HasFactory, LogsMasterActivity;

    public const RESULT_YES = 'YES';

    public const RESULT_NO = 'NO';

    public const RESULT_NA = 'N/A';

    protected $fillable = [
        'ctq_document_id',
        'point_number',
        'title',
        'criteria',
        'result',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'point_number' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(CtqDocument::class, 'ctq_document_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(CtqDocumentAttachment::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
