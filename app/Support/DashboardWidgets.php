<?php

namespace App\Support;

class DashboardWidgets
{
    /**
     * Katalog widget halaman ringkasan (`/dashboard`).
     *
     * Key di sini adalah kontrak antara pengaturan admin dan komponen Vue.
     * Urutan array hanya urutan bawaan di form; dashboard memakai visibilitas,
     * bukan urutan, karena layout grid-nya punya slot tetap.
     *
     * @return array<string, string>
     */
    public static function summary(): array
    {
        return [
            'master_pass_rate' => 'Total pass rate (master 50:50)',
            'daily_pass_rate' => 'Daily pass rate CTQ',
            'weekly_defect_rate' => 'Defect rate mingguan',
            'rqc_area_panel' => 'RQC — defect rate per proses',
            'tqc_area_panel' => 'TQC — defect per kategori',
            'ctq_types' => 'Tombol tipe CTQ',
            'model_photo' => 'Foto model',
        ];
    }

    /**
     * Katalog widget halaman RQC Inline (`/dashboard/rqc`).
     *
     * @return array<string, string>
     */
    public static function rqc(): array
    {
        return [
            'consistency' => 'Consistency audit + pass rate',
            'process_chart' => 'Defect rate per proses',
            'detail_defect' => 'Detail defect',
            'qty_checking' => 'Qty checking Pagi/Sore',
            'immediate_action' => 'Tombol Immediate Action',
        ];
    }

    /**
     * Key widget lama → key katalog sekarang. `null` berarti widget dihapus.
     *
     * @return array<string, string|null>
     */
    public static function aliases(string $group): array
    {
        if ($group === 'rqc') {
            return [
                'summary_stats' => 'consistency',
                'area_panels' => 'process_chart',
                'top_defects' => 'detail_defect',
                'findings' => 'immediate_action',
                'area_chart' => null,
            ];
        }

        return [
            'gauges' => 'master_pass_rate',
            'trend' => 'daily_pass_rate',
            'stats' => 'weekly_defect_rate',
            'top_defects' => 'rqc_area_panel',
            'tqc_notice' => 'tqc_area_panel',
            'area_chart' => null,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function defaults(string $group): array
    {
        return array_keys(self::options($group));
    }

    /**
     * @return array<string, string>
     */
    public static function options(string $group): array
    {
        return $group === 'rqc' ? self::rqc() : self::summary();
    }

    /**
     * Normalisasi key tersimpan (termasuk key lama) ke katalog sekarang.
     * `null` berarti belum pernah disimpan → semua widget tampil.
     *
     * @param  array<int, mixed>|null  $keys
     * @return array<int, string>
     */
    public static function normalize(string $group, ?array $keys): array
    {
        if ($keys === null) {
            return self::defaults($group);
        }

        $allowed = array_keys(self::options($group));
        $aliases = self::aliases($group);
        $normalized = [];

        foreach ($keys as $key) {
            if (! is_string($key)) {
                continue;
            }

            $mapped = array_key_exists($key, $aliases) ? $aliases[$key] : $key;

            if ($mapped === null || ! in_array($mapped, $allowed, true) || in_array($mapped, $normalized, true)) {
                continue;
            }

            $normalized[] = $mapped;
        }

        return $normalized;
    }
}
