<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Selaraskan key widget tersimpan dengan katalog dashboard Vue yang sekarang.
 *
 * Key lama dipetakan ke key baru, dan widget yang sebelumnya selalu tampil
 * (`ctq_types`, `model_photo`, `qty_checking`) ditambahkan supaya dashboard
 * tidak kehilangan panel setelah deploy. Daftar kosong dibiarkan kosong
 * (admin memang menyembunyikan semua widget).
 */
return new class extends Migration
{
    /**
     * @var array<string, array<string, string|null>>
     */
    private array $aliases = [
        'summary_widgets' => [
            'gauges' => 'master_pass_rate',
            'trend' => 'daily_pass_rate',
            'stats' => 'weekly_defect_rate',
            'top_defects' => 'rqc_area_panel',
            'tqc_notice' => 'tqc_area_panel',
            'area_chart' => null,
        ],
        'rqc_widgets' => [
            'summary_stats' => 'consistency',
            'area_panels' => 'process_chart',
            'top_defects' => 'detail_defect',
            'findings' => 'immediate_action',
            'area_chart' => null,
        ],
    ];

    /**
     * @var array<string, array<int, string>>
     */
    private array $alwaysVisible = [
        'summary_widgets' => ['ctq_types', 'model_photo'],
        'rqc_widgets' => ['qty_checking'],
    ];

    public function up(): void
    {
        foreach (DB::table('dashboard_settings')->get() as $row) {
            $update = [];

            foreach ($this->aliases as $column => $aliases) {
                $keys = json_decode((string) ($row->{$column} ?? ''), true);

                if (! is_array($keys) || $keys === []) {
                    continue;
                }

                $mapped = [];

                foreach ($keys as $key) {
                    if (! is_string($key)) {
                        continue;
                    }

                    $next = array_key_exists($key, $aliases) ? $aliases[$key] : $key;

                    if ($next !== null && ! in_array($next, $mapped, true)) {
                        $mapped[] = $next;
                    }
                }

                foreach ($this->alwaysVisible[$column] as $key) {
                    if (! in_array($key, $mapped, true)) {
                        $mapped[] = $key;
                    }
                }

                $update[$column] = json_encode(array_values($mapped));
            }

            if ($update !== []) {
                DB::table('dashboard_settings')
                    ->where('id', $row->id)
                    ->update([...$update, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Normalisasi key tidak dikembalikan; key lama sudah tidak didukung.
    }
};
