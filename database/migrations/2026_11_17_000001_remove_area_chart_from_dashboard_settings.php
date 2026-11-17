<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Area bukan dimensi laporan (docs/decisions/0008), jadi widget area_chart
 * dibersihkan dari pengaturan dashboard yang sudah tersimpan.
 */
return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('dashboard_settings')->first();

        if (! $row) {
            return;
        }

        $withoutAreaChart = function (?string $json): ?string {
            if ($json === null) {
                return null;
            }

            $widgets = json_decode($json, true);

            if (! is_array($widgets)) {
                return $json;
            }

            return json_encode(array_values(array_filter(
                $widgets,
                fn (mixed $widget): bool => $widget !== 'area_chart',
            )));
        };

        DB::table('dashboard_settings')->where('id', $row->id)->update([
            'summary_widgets' => $withoutAreaChart($row->summary_widgets),
            'rqc_widgets' => $withoutAreaChart($row->rqc_widgets),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Widget area_chart sudah tidak didukung; tidak dikembalikan.
    }
};
