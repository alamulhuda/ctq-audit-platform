<?php

namespace App\Models;

use App\Models\Concerns\LogsMasterActivity;
use App\Models\Model as ProductionModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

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

    /**
     * Pemeriksaan TQC pada tanggal + cell + model baris kalender ini.
     *
     * Relasi memakai nilai baris (bukan foreign key) karena TQC dihubungkan
     * lewat tanggal + cell + model, bukan id.
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(TqcInspection::class, 'cell_id', 'cell_id')
            ->where('inspected_date', $this->checkDateString())
            ->when(
                $this->model_id !== null,
                fn (Builder $query) => $query->whereHas(
                    'purchaseOrder',
                    fn (Builder $order) => $order->where('model_id', $this->model_id),
                ),
            );
    }

    /**
     * Defect TQC pada tanggal + cell + model baris kalender ini.
     */
    public function defects(): HasManyThrough
    {
        return $this->hasManyThrough(
            TqcDefect::class,
            TqcInspection::class,
            'cell_id',
            'tqc_inspection_id',
            'cell_id',
            'id',
        )
            ->where('tqc_inspections.inspected_date', $this->checkDateString())
            ->when(
                $this->model_id !== null,
                fn (Builder $query) => $query->whereHas(
                    'inspection.purchaseOrder',
                    fn (Builder $order) => $order->where('model_id', $this->model_id),
                ),
            );
    }

    private function checkDateString(): string
    {
        $date = $this->check_date;

        return $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : (string) $date;
    }
}
