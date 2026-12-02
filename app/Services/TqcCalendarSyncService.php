<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\TqcDailyCheck;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi manual kalender produksi TQC dari pemeriksaan yang artikelnya
 * sudah dipetakan ke model. Impor TQC sengaja tidak memanggil service ini.
 *
 * Baris `manual` tidak pernah ditimpa. Baris `file` dihitung ulang agar tidak
 * dobel ketika artikel dipindahkan ke model lain.
 */
final class TqcCalendarSyncService
{
    /**
     * @return array{created: int, updated: int, deleted: int, skipped_manual: int, targets: int, skipped_unmapped: bool}
     */
    public function sync(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        $targetPerHour = max(1, (int) Setting::get('tqc_target_per_hour', 120));
        $hours = max(1, (int) Setting::get('tqc_hours', 8));

        $wanted = [];

        DB::table('tqc_inspections')
            ->join('article_model', 'article_model.article_id', '=', 'tqc_inspections.article_id')
            ->whereNotNull('tqc_inspections.article_id')
            ->when($from, fn ($query) => $query->where('tqc_inspections.inspected_date', '>=', $from->toDateString()))
            ->when($to, fn ($query) => $query->where('tqc_inspections.inspected_date', '<=', $to->toDateString()))
            ->select([
                'tqc_inspections.inspected_date as check_date',
                'tqc_inspections.cell_id as cell_id',
                'article_model.model_id as model_id',
            ])
            ->distinct()
            ->orderBy('tqc_inspections.inspected_date')
            ->get()
            ->each(function (object $row) use (&$wanted): void {
                $date = substr((string) $row->check_date, 0, 10);
                $key = $date.'|'.$row->cell_id.'|'.$row->model_id;

                $wanted[$key] = [
                    'check_date' => $date,
                    'cell_id' => (int) $row->cell_id,
                    'model_id' => (int) $row->model_id,
                ];
            });

        // Jangan menghapus kalender ketika belum ada artikel yang dipetakan.
        // Admin harus memetakan artikel dulu, baru menjalankan sinkronisasi.
        if ($wanted === [] && DB::table('tqc_inspections')->whereNotNull('article_id')->exists()) {
            return [
                'created' => 0,
                'updated' => 0,
                'deleted' => 0,
                'skipped_manual' => 0,
                'targets' => 0,
                'skipped_unmapped' => true,
            ];
        }

        $existing = TqcDailyCheck::query()
            ->when($from, fn ($query) => $query->where('check_date', '>=', $from->toDateString()))
            ->when($to, fn ($query) => $query->where('check_date', '<=', $to->toDateString()))
            ->get()
            ->keyBy(fn (TqcDailyCheck $check): string => $check->check_date->toDateString().'|'.$check->cell_id.'|'.$check->model_id);

        $created = 0;
        $updated = 0;
        $deleted = 0;
        $skippedManual = 0;

        foreach ($wanted as $key => $attributes) {
            $check = $existing->get($key);

            if ($check !== null && $check->origin === TqcDailyCheck::ORIGIN_MANUAL) {
                $skippedManual++;

                continue;
            }

            if ($check !== null) {
                $check->update([
                    'target_per_hour' => $targetPerHour,
                    'hours' => $hours,
                    'origin' => TqcDailyCheck::ORIGIN_FILE,
                ]);
                $updated++;

                continue;
            }

            TqcDailyCheck::query()->create([
                ...$attributes,
                'target_per_hour' => $targetPerHour,
                'hours' => $hours,
                'origin' => TqcDailyCheck::ORIGIN_FILE,
            ]);
            $created++;
        }

        foreach ($existing as $key => $check) {
            if ($check->origin === TqcDailyCheck::ORIGIN_MANUAL) {
                continue;
            }

            if (! isset($wanted[$key])) {
                $check->delete();
                $deleted++;
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'deleted' => $deleted,
            'skipped_manual' => $skippedManual,
            'targets' => count($wanted),
            'skipped_unmapped' => false,
        ];
    }

    /**
     * Jumlah kombinasi tanggal + cell + model yang punya data TQC terpetakan
     * tetapi belum ada baris kalender.
     */
    public function pendingCount(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): int
    {
        return (int) DB::table('tqc_inspections')
            ->join('article_model', 'article_model.article_id', '=', 'tqc_inspections.article_id')
            ->leftJoin('tqc_daily_checks', function ($join): void {
                $join->on('tqc_daily_checks.check_date', '=', 'tqc_inspections.inspected_date')
                    ->on('tqc_daily_checks.cell_id', '=', 'tqc_inspections.cell_id')
                    ->on('tqc_daily_checks.model_id', '=', 'article_model.model_id');
            })
            ->whereNotNull('tqc_inspections.article_id')
            ->whereNull('tqc_daily_checks.id')
            ->when($from, fn ($query) => $query->where('tqc_inspections.inspected_date', '>=', $from->toDateString()))
            ->when($to, fn ($query) => $query->where('tqc_inspections.inspected_date', '<=', $to->toDateString()))
            ->selectRaw('COUNT(DISTINCT CONCAT(tqc_inspections.inspected_date, "|", tqc_inspections.cell_id, "|", article_model.model_id)) as total')
            ->value('total');
    }

    public function unmappedArticleCount(): int
    {
        return (int) DB::table('tqc_inspections')
            ->whereNotNull('tqc_inspections.article_id')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('article_model')
                    ->whereColumn('article_model.article_id', 'tqc_inspections.article_id');
            })
            ->distinct()
            ->count('tqc_inspections.article_id');
    }

    /**
     * @return array<int, string>
     */
    public function unmappedArticleCodes(int $limit = 10): array
    {
        return DB::table('tqc_inspections')
            ->join('articles', 'articles.id', '=', 'tqc_inspections.article_id')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('article_model')
                    ->whereColumn('article_model.article_id', 'tqc_inspections.article_id');
            })
            ->distinct()
            ->orderBy('articles.code')
            ->limit($limit)
            ->pluck('articles.code')
            ->all();
    }
}
