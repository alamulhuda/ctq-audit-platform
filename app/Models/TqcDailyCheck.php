<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use App\Models\Model as ProductionModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penyebut TQC: satu baris per cell per hari per model.
 *
 * Baris `manual` tidak ditimpa impor; baris `file` boleh diperbarui.
 */
class TqcDailyCheck extends Model
{
    use LogsMasterActivity;

    public const ORIGIN_FILE = 'file';

    public const ORIGIN_MANUAL = 'manual';

    protected $fillable = [
        'check_date',
        'cell_id',
        'model_id',
        'target_per_hour',
        'hours',
        'qty_check',
        'origin',
    ];

    protected function casts(): array
    {
        return [
            'check_date' => 'date',
            'target_per_hour' => 'integer',
            'hours' => 'integer',
            'qty_check' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $check): void {
            $check->qty_check = max(0, (int) $check->target_per_hour) * max(0, (int) $check->hours);
        });
    }

    /**
     * @return array<string, string>
     */
    public static function originOptions(): array
    {
        return [
            self::ORIGIN_FILE => 'File impor',
            self::ORIGIN_MANUAL => 'Manual',
        ];
    }

    public function cell(): BelongsTo
    {
        return $this->belongsTo(Cell::class);
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(ProductionModel::class);
    }
}
