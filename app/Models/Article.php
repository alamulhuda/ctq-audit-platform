<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use App\Support\ArticleCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master artikel/SKU. Satu artikel hanya menempel ke satu model RQC, tetapi
 * satu model boleh punya banyak artikel.
 */
class Article extends EloquentModel
{
    use LogsMasterActivity;

    protected $fillable = [
        'code',
        'name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $article): void {
            $article->code = ArticleCode::normalize($article->code) ?? $article->code;
            $article->name = $article->name !== null ? trim($article->name) : null;
        });
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function models(): BelongsToMany
    {
        return $this->belongsToMany(Model::class, 'article_model')->withTimestamps();
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function tqcInspections(): HasMany
    {
        return $this->hasMany(TqcInspection::class);
    }

    public function label(): string
    {
        return $this->name ? $this->code.' — '.$this->name : (string) $this->code;
    }
}
