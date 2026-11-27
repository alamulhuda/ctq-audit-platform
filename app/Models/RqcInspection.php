<?php

namespace App\Models;

use App\Models\Model as ProductionModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RqcInspection extends Model
{
    public const MORNING = 'MORNING';

    public const AFTERNOON = 'AFTERNOON';

    /**
     * Nilai bawaan qty check per proses di setup CTQ. Nilai aktual tetap
     * mengikuti `model_processes.qty_check_default` yang dapat diatur admin.
     */
    public const DEFAULT_SAMPLE_PER_PROCESS = 20;

    protected $fillable = [
        'user_id',
        'created_by',
        'inspected_date',
        'checking_time',
        'cell_id',
        'model_id',
        'purchase_order_id',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'inspected_date' => 'date',
        ];
    }

    /**
     * Catat penghapusan sesi sebelum barisnya hilang. Detail item/defect
     * ikut terhapus lewat cascade, jadi ringkasan disimpan di properties.
     */
    protected static function booted(): void
    {
        static::deleting(function (RqcInspection $inspection): void {
            activity('rqc')
                ->performedOn($inspection)
                ->causedBy(auth()->user())
                ->event('deleted')
                ->withProperties([
                    'inspected_date' => $inspection->inspected_date?->toDateString(),
                    'checking_time' => $inspection->checking_time,
                    'cell_id' => $inspection->cell_id,
                    'model_id' => $inspection->model_id,
                    'user_id' => $inspection->user_id,
                    'sample_size' => $inspection->sample_size,
                    'total_defect' => $inspection->total_defect,
                ])
                ->log('Hapus RQC');
        });
    }

    /**
     * @return array<string, string>
     */
    public static function checkingTimeOptions(): array
    {
        return [
            self::MORNING => 'Pagi',
            self::AFTERNOON => 'Sore',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Admin yang menginput sesi ini atas nama roving. Bisa null untuk data
     * lama atau sesi yang diinput roving sendiri.
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function cell(): BelongsTo
    {
        return $this->belongsTo(Cell::class);
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(ProductionModel::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function areas(): BelongsToMany
    {
        return $this->belongsToMany(Area::class, 'rqc_inspection_areas')
            ->withTimestamps()
            ->orderBy('areas.name');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RqcItem::class);
    }

    public function scopeForSlot(
        Builder $query,
        int $userId,
        string $inspectedDate,
        string $checkingTime,
        int $cellId,
    ): void {
        $query
            ->where('user_id', $userId)
            ->whereDate('inspected_date', $inspectedDate)
            ->where('checking_time', $checkingTime)
            ->where('cell_id', $cellId);
    }

    public function scopeForUser(Builder $query, User|int $user): void
    {
        $query->where('user_id', $user instanceof User ? $user->getKey() : $user);
    }

    public function getTotalDefectAttribute(): int
    {
        $sum = $this->getAttribute('items_sum_qty_defect');

        return (int) ($sum ?? $this->items()->sum('qty_defect'));
    }

    public function getSampleSizeAttribute(): int
    {
        if ($this->relationLoaded('items')) {
            return (int) $this->items->sum('qty_check');
        }

        $sum = $this->getAttribute('items_sum_qty_check');

        return (int) ($sum ?? $this->items()->sum('qty_check'));
    }

    public function getDefectRateAttribute(): float
    {
        return $this->sample_size > 0
            ? $this->total_defect / $this->sample_size
            : 0.0;
    }

    public function getPassRateAttribute(): float
    {
        return 1 - $this->defect_rate;
    }
}
