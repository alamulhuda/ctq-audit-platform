<?php

namespace App\Support;

class DashboardWidgets
{
    /**
     * Widget halaman ringkasan. Urutan array = urutan bawaan.
     *
     * @return array<string, string>
     */
    public static function summary(): array
    {
        return [
            'gauges' => 'Gauge pass rate (RQC, master, TQC)',
            'stats' => 'Kartu sesi, sampel, defect',
            'trend' => 'Tren defect rate',
            'top_defects' => 'Top defect',
            'tqc_notice' => 'Keterangan TQC belum aktif',
        ];
    }

    /**
     * Widget halaman RQC. Urutan array = urutan bawaan.
     *
     * @return array<string, string>
     */
    public static function rqc(): array
    {
        return [
            'summary_stats' => 'Kartu ringkasan RQC',
            'area_panels' => 'Panel proses',
            'top_defects' => 'Top defect',
            'findings' => 'Temuan terbaru',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function defaults(string $group): array
    {
        return array_keys($group === 'rqc' ? self::rqc() : self::summary());
    }

    /**
     * @return array<string, string>
     */
    public static function options(string $group): array
    {
        return $group === 'rqc' ? self::rqc() : self::summary();
    }
}
