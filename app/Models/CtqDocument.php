<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CtqDocument extends EloquentModel
{
    use HasFactory, LogsMasterActivity;

    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_PASSED = 'PASSED';

    public const STATUS_FAILED = 'FAILED';

    protected $fillable = [
        'model_id',
        'articles',
        'development_season',
        'audit_reference_id',
        'standard_code',
        'audit_gate',
        'overall_status',
        'public_token',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'articles' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $document): void {
            if (blank($document->public_token)) {
                $document->public_token = self::generateToken();
            }
        });
    }

    public static function generateToken(): string
    {
        return Str::random(40);
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(Model::class, 'model_id');
    }

    public function points(): HasMany
    {
        return $this->hasMany(CtqDocumentPoint::class)
            ->orderBy('sort_order')
            ->orderBy('point_number')
            ->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
