<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TQC tidak memakai dimensi tipe CTQ. Kolom `type` dan `ctq_type_id` dihapus
 * dari `tqc_defects`; kunci unik defect menjadi pemeriksaan + nama defect.
 *
 * Defect dengan nama sama pada satu pemeriksaan (dulu dibedakan oleh tipe)
 * digabung qty-nya sebelum unique baru dipasang.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('
            UPDATE tqc_defects d
            JOIN (
                SELECT MIN(id) AS keep_id, tqc_inspection_id, LOWER(defect_name) AS name_key, SUM(qty) AS total
                FROM tqc_defects
                GROUP BY tqc_inspection_id, LOWER(defect_name)
            ) agg ON d.id = agg.keep_id
            SET d.qty = agg.total
        ');

        DB::statement('
            DELETE d FROM tqc_defects d
            JOIN (
                SELECT MIN(id) AS keep_id, tqc_inspection_id, LOWER(defect_name) AS name_key
                FROM tqc_defects
                GROUP BY tqc_inspection_id, LOWER(defect_name)
            ) agg ON d.tqc_inspection_id = agg.tqc_inspection_id
                AND LOWER(d.defect_name) = agg.name_key
                AND d.id <> agg.keep_id
        ');

        // Index biasa untuk FK: unique lama ikut menopang foreign key
        // tqc_inspection_id, jadi index pengganti harus ada sebelum unique
        // lama dihapus.
        Schema::table('tqc_defects', function (Blueprint $table) {
            $table->index('tqc_inspection_id', 'tqc_defects_tqc_inspection_id_index');
        });

        Schema::table('tqc_defects', function (Blueprint $table) {
            $table->dropUnique('tqc_defects_row_unique');
            $table->dropForeign(['ctq_type_id']);
            $table->dropColumn(['type', 'ctq_type_id']);
        });

        Schema::table('tqc_defects', function (Blueprint $table) {
            $table->unique(['tqc_inspection_id', 'defect_name'], 'tqc_defects_row_unique');
        });
    }

    public function down(): void
    {
        Schema::table('tqc_defects', function (Blueprint $table) {
            $table->dropUnique('tqc_defects_row_unique');
            $table->string('type')->default('')->after('tqc_inspection_id');
            $table->foreignId('ctq_type_id')->nullable()->after('defect_name')->constrained('ctq_types')->nullOnDelete();
            $table->unique(['tqc_inspection_id', 'type', 'defect_name'], 'tqc_defects_row_unique');
        });
    }
};
