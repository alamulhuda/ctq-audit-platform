<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class TqcInspection extends Model
{
    use LogsMasterActivity;

    protected $fillable = [
        'tqc_import_id',
        'inspected_date',
        'time_start',
        'cell_id',
        'purchase_order_id',
        'article_id',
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

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    public function defects(): HasMany
    {
        return $this->hasMany(TqcDefect::class);
    }

    /**
     * Batasi pemeriksaan TQC ke model RQC. Artikel menjadi kunci utama;
     * PO dipakai sebagai fallback untuk data lama yang belum punya artikel.
     */
    public function scopeForModel(Builder $query, int $modelId): Builder
    {
        return $query->where(function (Builder $query) use ($modelId): void {
            $query->whereIn(
                'tqc_inspections.article_id',
                DB::table('article_model')
                    ->where('model_id', $modelId)
                    ->select('article_id'),
            )->orWhere(function (Builder $query) use ($modelId): void {
                $query->whereNull('tqc_inspections.article_id')
                    ->whereIn(
                        'tqc_inspections.purchase_order_id',
                        PurchaseOrder::query()
                            ->where('model_id', $modelId)
                            ->select('id'),
                    );
            });
        });
    }

    /**
     * Jam aktual dari kode ERP: `A008` → `08:00`, `07:00:00` → `07:00`.
     */
    public function hourLabel(): ?string
    {
        return self::hourFrom($this->time_start);
    }

    public static function hourFrom(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        if ($code === '') {
            return null;
        }

        if (preg_match('/(\d{1,2})[:.](\d{2})/', $code, $matches)) {
            return sprintf('%02d:%s', (int) $matches[1] % 24, $matches[2]);
        }

        $digits = preg_replace('/\D/', '', $code) ?? '';

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) >= 4) {
            return sprintf('%02d:%s', ((int) substr($digits, 0, 2)) % 24, substr($digits, 2, 2));
        }

        return sprintf('%02d:00', ((int) $digits) % 24);
    }
}
