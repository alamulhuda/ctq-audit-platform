<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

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

    /**
     * Hapus riwayat unggahan beserta seluruh pemeriksaan + defect-nya, lalu
     * bersihkan baris kalender produksi yang tadinya dibuat oleh unggahan ini.
     *
     * Baris kalender yang masih dipakai pemeriksaan lain (mis. tanggal + cell
     * + model yang sama dari unggahan berbeda) atau ber-`origin` manual tidak
     * ikut dihapus.
     */
    public function delete(): ?bool
    {
        $targets = $this->calendarTargets();
        $inspections = $this->inspections()->count();

        return DB::transaction(function () use ($targets, $inspections): ?bool {
            $deleted = parent::delete();

            if (! $deleted) {
                return $deleted;
            }

            $calendarRows = $this->pruneCalendar($targets);

            $log = activity('tqc')->withProperties([
                'file' => $this->file_name,
                'inspections' => $inspections,
                'calendar_rows_deleted' => $calendarRows,
            ]);

            if ($user = auth()->user()) {
                $log->causedBy($user);
            }

            $log->log('Hapus impor TQC');

            return $deleted;
        });
    }

    /**
     * Kombinasi tanggal + cell + model yang dimiliki pemeriksaan unggahan ini.
     *
     * @return array<int, array{date: string, cell_id: int, model_id: int}>
     */
    private function calendarTargets(): array
    {
        return $this->inspections()
            ->leftJoin('article_model', 'article_model.article_id', '=', 'tqc_inspections.article_id')
            ->leftJoin('purchase_orders', 'purchase_orders.id', '=', 'tqc_inspections.purchase_order_id')
            ->whereRaw('COALESCE(article_model.model_id, purchase_orders.model_id) IS NOT NULL')
            ->get([
                'tqc_inspections.inspected_date',
                'tqc_inspections.cell_id',
                DB::raw('COALESCE(article_model.model_id, purchase_orders.model_id) as model_id'),
            ])
            ->map(fn (TqcInspection $inspection): array => [
                'date' => $inspection->inspected_date->toDateString(),
                'cell_id' => (int) $inspection->cell_id,
                'model_id' => (int) $inspection->model_id,
            ])
            ->unique(fn (array $target): string => $target['date'].'|'.$target['cell_id'].'|'.$target['model_id'])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{date: string, cell_id: int, model_id: int}>  $targets
     */
    private function pruneCalendar(array $targets): int
    {
        $deleted = 0;

        foreach ($targets as $target) {
            $stillInspected = TqcInspection::query()
                ->whereDate('inspected_date', $target['date'])
                ->where('cell_id', $target['cell_id'])
                ->forModel($target['model_id'])
                ->exists();

            if ($stillInspected) {
                continue;
            }

            $deleted += TqcDailyCheck::query()
                ->whereDate('check_date', $target['date'])
                ->where('cell_id', $target['cell_id'])
                ->where('model_id', $target['model_id'])
                ->where('origin', TqcDailyCheck::ORIGIN_FILE)
                ->delete();
        }

        return $deleted;
    }
}
