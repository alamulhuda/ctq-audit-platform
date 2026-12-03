<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ganti batas rentang data dengan jarak antar titik/batang chart.
 *
 * max_range_days memotong tanggal yang ditampilkan; chart_point_width justru
 * memberi ruang per tanggal/bar sehingga chart bisa digeser horizontal tanpa
 * menyembunyikan data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dashboard_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('chart_point_width')
                ->default(32)
                ->after('weekly_defect_threshold');

            $table->dropColumn('max_range_days');
        });
    }

    public function down(): void
    {
        Schema::table('dashboard_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_range_days')
                ->default(0)
                ->after('weekly_defect_threshold');

            $table->dropColumn('chart_point_width');
        });
    }
};
