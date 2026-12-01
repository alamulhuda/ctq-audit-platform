<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data TQC bisa diisi manual (selain impor ERP):
 *
 * - `tqc_defects.origin` menandai baris berasal dari impor atau input manual.
 * - `tqc_inspections.tqc_import_id` boleh null untuk pemeriksaan yang dibuat
 *   dari input manual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tqc_defects', function (Blueprint $table) {
            $table->string('origin', 20)->default('import')->after('qty')->index();
        });

        Schema::table('tqc_inspections', function (Blueprint $table) {
            $table->dropForeign(['tqc_import_id']);
        });

        Schema::table('tqc_inspections', function (Blueprint $table) {
            $table->foreignId('tqc_import_id')->nullable()->change();
        });

        Schema::table('tqc_inspections', function (Blueprint $table) {
            $table->foreign('tqc_import_id')->references('id')->on('tqc_imports')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        // Pemeriksaan manual tidak punya impor induk, jadi tidak bisa
        // dikembalikan ke kolom NOT NULL.
        DB::table('tqc_inspections')->whereNull('tqc_import_id')->delete();

        Schema::table('tqc_inspections', function (Blueprint $table) {
            $table->dropForeign(['tqc_import_id']);
        });

        Schema::table('tqc_inspections', function (Blueprint $table) {
            $table->foreignId('tqc_import_id')->nullable(false)->change();
        });

        Schema::table('tqc_inspections', function (Blueprint $table) {
            $table->foreign('tqc_import_id')->references('id')->on('tqc_imports')->cascadeOnDelete();
        });

        Schema::table('tqc_defects', function (Blueprint $table) {
            $table->dropColumn('origin');
        });
    }
};
