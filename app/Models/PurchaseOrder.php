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
        'article_id',
        'article',
        'qty_order',
        'destination',
    ];

    protected static function booted(): void
    {
        // Kolom `article` lama tetap dipakai ekspor/tampilan lama. Nilainya
        // disamakan dengan kode artikel master saat artikel dipilih.
        static::saving(function (self $order): void {
            if ($order->article_id === null) {
                return;
            }

            $code = Article::query()->whereKey($order->article_id)->value('code');

            if ($code !== null) {
                $order->article = $code;
            }
        });
    }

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

    public function articleMaster(): BelongsTo
    {
        return $this->belongsTo(Article::class, 'article_id');
    }
}
