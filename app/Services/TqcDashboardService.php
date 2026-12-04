<?php

namespace App\Services;

use App\Models\DashboardSetting;
use App\Models\PurchaseOrder;
use App\Support\DashboardFilters;
use App\Support\DashboardPeriods;
use App\Support\DefectName;
use App\Support\ModelCellVisibility;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Agregasi TQC untuk dashboard auditor.
 *
 * Penyebut selalu dari kalender produksi (`tqc_daily_checks`), bukan kolom
 * qty_check file impor. Defect dan sampel dijumlahkan dulu sebelum dibagi.
 */
class TqcDashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(DashboardFilters $filters): array
    {
        // TQC tidak punya dimensi tipe CTQ (hanya RQC). Filter tipe CTQ
        // sengaja diabaikan; sampel dan defect memakai seluruh data TQC.
        $sample = (int) $this->sampleQuery($filters)->sum('qty_check');
        $defect = (int) $this->defectQuery($filters)->sum('tqc_defects.qty');

        return [
            'sample' => $sample,
            'defect' => $defect,
            'defect_rate' => $sample > 0 ? $defect / $sample : null,
            'pass_rate' => $sample > 0 ? 1 - ($defect / $sample) : null,
            'available' => $sample > 0,
        ];
    }

    /**
     * Ringkasan TQC untuk defect yang dipetakan ke satu grup USP. Penyebut
     * tetap kalender produksi; hanya pembilang yang dipersempit.
     *
     * @param  array<int, string>  $names
     * @param  array<int, string>  $codes
     * @return array<string, mixed>
     */
    public function summaryForDefects(DashboardFilters $filters, array $names, array $codes = []): array
    {
        $sample = (int) $this->sampleQuery($filters)->sum('qty_check');
        [$names, $codes] = $this->normalizeMapping($names, $codes);

        if ($names === [] && $codes === []) {
            return [
                'sample' => $sample,
                'defect' => 0,
                'defect_rate' => null,
                'pass_rate' => null,
                'available' => $sample > 0,
                'mapped' => false,
            ];
        }

        $defect = (int) $this->applyDefectMapping($this->defectQuery($filters), $names, $codes)
            ->sum('tqc_defects.qty');

        return [
            'sample' => $sample,
            'defect' => $defect,
            'defect_rate' => $sample > 0 ? $defect / $sample : null,
            'pass_rate' => $sample > 0 ? 1 - ($defect / $sample) : null,
            'available' => $sample > 0,
            'mapped' => true,
        ];
    }

    /**
     * Defect rate TQC per nama defect yang dipetakan ke grup USP.
     *
     * @param  array<int, string>  $names
     * @param  array<int, string>  $codes
     * @return array<int, array<string, mixed>>
     */
    public function defectRatesForNames(DashboardFilters $filters, array $names, array $codes = [], int $limit = 10): array
    {
        [$names, $codes] = $this->normalizeMapping($names, $codes);

        if ($names === [] && $codes === []) {
            return [];
        }

        $sample = (int) $this->sampleQuery($filters)->sum('qty_check');

        return $this->applyDefectMapping($this->defectQuery($filters), $names, $codes)
            ->selectRaw('tqc_defects.defect_name as name')
            ->selectRaw('SUM(tqc_defects.qty) as qty')
            ->groupBy('tqc_defects.defect_name')
            ->orderByDesc('qty')
            ->orderBy('tqc_defects.defect_name')
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => [
                'name' => $row->name,
                'qty' => (int) $row->qty,
                'rate' => $sample > 0 ? (int) $row->qty / $sample : null,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $names
     * @param  array<int, string>  $codes
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    private function normalizeMapping(array $names, array $codes): array
    {
        $names = collect($names)
            ->map(fn (string $name): string => DefectName::normalize($name))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $codes = collect($codes)
            ->map(fn (string $code): string => trim($code))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return [$names, $codes];
    }

    /**
     * Cocokkan defect TQC lewat nama (tanpa beda huruf/spasi) atau kode.
     *
     * @param  array<int, string>  $names
     * @param  array<int, string>  $codes
     */
    private function applyDefectMapping(QueryBuilder $query, array $names, array $codes): QueryBuilder
    {
        return $query->where(function (QueryBuilder $query) use ($names, $codes): void {
            if ($names !== []) {
                $query->whereIn(DB::raw('LOWER(TRIM(tqc_defects.defect_name))'), $names);
            }

            if ($codes !== []) {
                $names === []
                    ? $query->whereIn('tqc_defects.defect_code', $codes)
                    : $query->orWhereIn('tqc_defects.defect_code', $codes);
            }
        });
    }

    /**
     * Seri defect rate per bucket. Penyebut diambil dari kalender sehingga
     * tanggal tanpa baris kalender bernilai null, bukan 0%.
     *
     * @return array<int, array<string, mixed>>
     */
    public function series(DashboardFilters $filters, ?string $period = null): array
    {
        $period ??= DashboardFilters::DAILY;

        $defectExpression = DashboardPeriods::expression($period, 'tqc_inspections.inspected_date');
        $sampleExpression = DashboardPeriods::expression($period, 'check_date');

        $defects = $this->defectQuery($filters, $period)
            ->selectRaw("{$defectExpression} as bucket")
            ->selectRaw('SUM(tqc_defects.qty) as total')
            ->groupByRaw($defectExpression)
            ->pluck('total', 'bucket');

        $samples = $this->sampleQuery($filters, $period)
            ->selectRaw("{$sampleExpression} as bucket")
            ->selectRaw('SUM(qty_check) as total')
            ->groupByRaw($sampleExpression)
            ->pluck('total', 'bucket');

        return collect(DashboardPeriods::keys($filters, $period))
            ->map(function (array $bucket) use ($defects, $samples): array {
                $sample = (int) ($samples[$bucket['key']] ?? 0);
                $defect = (int) ($defects[$bucket['key']] ?? 0);

                return [
                    'key' => $bucket['key'],
                    'label' => $bucket['label'],
                    'month' => $bucket['month'] ?? null,
                    'year' => $bucket['year'],
                    'start' => $bucket['start'],
                    'end' => $bucket['end'],
                    'sample' => $sample,
                    'defect' => $defect,
                    'defect_rate' => $sample > 0 ? $defect / $sample : null,
                    'pass_rate' => $sample > 0 ? 1 - ($defect / $sample) : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Defect TQC per kategori pemeriksaan (Assembly, dst) beserta defect
     * teratas. Persentase memakai total sampel TQC pada rentang filter
     * karena kalender tidak menyimpan kategori.
     *
     * @return array<int, array<string, mixed>>
     */
    public function areaBreakdown(DashboardFilters $filters, ?int $limit = null): array
    {
        $limit ??= max(1, (int) DashboardSetting::current()->panel_row_limit);
        $sample = $this->summary($filters)['sample'];
        $category = "COALESCE(NULLIF(tqc_inspections.category, ''), 'Tanpa kategori')";

        $rows = $this->defectQuery($filters)
            ->selectRaw("{$category} as category")
            ->selectRaw('tqc_defects.defect_name as name')
            ->selectRaw('SUM(tqc_defects.qty) as qty')
            ->groupByRaw("{$category}, tqc_defects.defect_name")
            ->orderByDesc('qty')
            ->get();

        return $rows
            ->groupBy('category')
            ->map(function ($group, string $name) use ($sample, $limit): array {
                $group = $group->sortByDesc('qty');
                $defect = (int) $group->sum('qty');
                $rest = $group->slice($limit);

                return [
                    'name' => $name,
                    'defect' => $defect,
                    'sample' => $sample,
                    'defect_rate' => $sample > 0 ? $defect / $sample : null,
                    'top_defects' => $group
                        ->take($limit)
                        ->map(fn (object $row): array => [
                            'name' => $row->name,
                            'qty' => (int) $row->qty,
                            'rate' => $sample > 0 ? (int) $row->qty / $sample : null,
                        ])
                        ->values()
                        ->all(),
                    'other' => $rest->isEmpty() ? null : [
                        'qty' => (int) $rest->sum('qty'),
                        'rate' => $sample > 0 ? (int) $rest->sum('qty') / $sample : null,
                        'count' => $rest->count(),
                    ],
                ];
            })
            ->sortByDesc('defect')
            ->values()
            ->all();
    }

    /**
     * Defect TQC terbanyak pada rentang filter. Persentase memakai total
     * sampel kalender karena kalender tidak menyimpan kategori pemeriksaan.
     *
     * @return array<int, array<string, mixed>>
     */
    public function defectRates(DashboardFilters $filters, ?int $limit = null): array
    {
        $limit ??= max(1, (int) DashboardSetting::current()->top_defect_limit);
        $sample = $this->summary($filters)['sample'];

        if ($sample <= 0) {
            return [];
        }

        return $this->defectQuery($filters)
            ->selectRaw('tqc_defects.defect_name as name')
            ->selectRaw('SUM(tqc_defects.qty) as qty')
            ->groupBy('tqc_defects.defect_name')
            ->orderByDesc('qty')
            ->orderBy('tqc_defects.defect_name')
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => [
                'name' => $row->name,
                'qty' => (int) $row->qty,
                'rate' => (int) $row->qty / $sample,
            ])
            ->values()
            ->all();
    }

    private function defectQuery(DashboardFilters $filters, ?string $period = null): QueryBuilder
    {
        $visibleCells = ModelCellVisibility::forModel($filters->modelId);

        $query = DB::table('tqc_defects')
            ->join('tqc_inspections', 'tqc_inspections.id', '=', 'tqc_defects.tqc_inspection_id')
            ->whereBetween('tqc_inspections.inspected_date', [
                $filters->dateFrom->toDateString(),
                $filters->dateTo->toDateString(),
            ])
            ->when($filters->cellId, fn (QueryBuilder $query, int $id) => $query->where('tqc_inspections.cell_id', $id))
            ->when($filters->modelId, fn (QueryBuilder $query, int $id) => $query->where(function (QueryBuilder $query) use ($id): void {
                $query->whereIn(
                    'tqc_inspections.article_id',
                    DB::table('article_model')
                        ->where('model_id', $id)
                        ->select('article_id'),
                )->orWhere(function (QueryBuilder $query) use ($id): void {
                    // Data lama sebelum artikel disimpan: fallback ke PO.
                    $query->whereNull('tqc_inspections.article_id')
                        ->whereIn(
                            'tqc_inspections.purchase_order_id',
                            PurchaseOrder::query()->where('model_id', $id)->select('id'),
                        );
                });
            }))
            ->when($visibleCells !== null, fn (QueryBuilder $query) => $query->whereIn('tqc_inspections.cell_id', $visibleCells));

        if (($period ?? $filters->resolvedPeriod()) === DashboardFilters::WEEKLY) {
            $query->whereIn(
                DB::raw('WEEKDAY(tqc_inspections.inspected_date)'),
                $filters->weekdayIndexes(),
            );
        }

        return $query;
    }

    private function sampleQuery(DashboardFilters $filters, ?string $period = null): QueryBuilder
    {
        $visibleCells = ModelCellVisibility::forModel($filters->modelId);

        $query = DB::table('tqc_daily_checks')
            ->whereBetween('check_date', [
                $filters->dateFrom->toDateString(),
                $filters->dateTo->toDateString(),
            ])
            ->when($filters->cellId, fn (QueryBuilder $query, int $id) => $query->where('cell_id', $id))
            ->when($filters->modelId, fn (QueryBuilder $query, int $id) => $query->where('model_id', $id))
            ->when($visibleCells !== null, fn (QueryBuilder $query) => $query->whereIn('cell_id', $visibleCells));

        if (($period ?? $filters->resolvedPeriod()) === DashboardFilters::WEEKLY) {
            $query->whereIn(DB::raw('WEEKDAY(check_date)'), $filters->weekdayIndexes());
        }

        return $query;
    }
}
