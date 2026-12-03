<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hapus pengaturan yang sudah tidak dipakai dashboard Vue.
 *
 * - default_range_days: diganti konstanta 30 hari saat belum ada data.
 * - default_period: periode selalu otomatis (harian/mingguan/bulanan
 *   mengikuti panjang rentang), tanpa kontrol di UI.
 * - week_days: minggu laporan dikunci Senin-Jumat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dashboard_settings', function (Blueprint $table) {
            $table->dropColumn([
                'default_range_days',
                'default_period',
                'week_days',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('dashboard_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('default_range_days')->default(30);
            $table->string('default_period', 20)->default('auto');
            $table->json('week_days')->nullable();
        });
    }
};
