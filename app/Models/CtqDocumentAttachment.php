<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CtqDocumentAttachment extends EloquentModel
{
    use HasFactory, LogsMasterActivity;

    protected $fillable = [
        'ctq_document_point_id',
        'label',
        'document_code',
        'description',
        'file_path',
        'original_name',
        'mime_type',
        'file_size',
        'is_image',
        'public_token',
        'sort_order',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'is_image' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $attachment): void {
            if (blank($attachment->public_token)) {
                $attachment->public_token = self::generateToken();
            }
        });
    }

    public static function generateToken(): string
    {
        return Str::random(40);
    }

    public function point(): BelongsTo
    {
        return $this->belongsTo(CtqDocumentPoint::class, 'ctq_document_point_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function fileExtension(): string
    {
        $ext = pathinfo($this->original_name ?: $this->file_path, PATHINFO_EXTENSION);

        return strtoupper($ext ?: 'FILE');
    }

    public function humanFileSize(): string
    {
        $bytes = max(0, (int) $this->file_size);

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }
}
