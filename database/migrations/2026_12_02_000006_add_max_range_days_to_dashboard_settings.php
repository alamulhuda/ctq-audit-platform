<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batas maksimum sumbu X chart garis/batang. Nilai 0 berarti tanpa batas.
 *
 * Hanya memotong jendela chart (daily/weekly pass rate dan defect rate);
 * donut, ringkasan, dan panel horizontal tetap memakai rentang filter penuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dashboard_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_range_days')
                ->default(0)
                ->after('default_range_days');
        });
    }

    public function down(): void
    {
        Schema::table('dashboard_settings', function (Blueprint $table) {
            $table->dropColumn('max_range_days');
        });
    }
};
