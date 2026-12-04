<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jumlah baris per panel area (RQC/TQC). Defect/proses di luar batas
 * digabung menjadi satu baris "Lainnya" agar panel tidak sempit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dashboard_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('panel_row_limit')
                ->default(6)
                ->after('findings_limit');
        });
    }

    public function down(): void
    {
        Schema::table('dashboard_settings', function (Blueprint $table) {
            $table->dropColumn('panel_row_limit');
        });
    }
};
