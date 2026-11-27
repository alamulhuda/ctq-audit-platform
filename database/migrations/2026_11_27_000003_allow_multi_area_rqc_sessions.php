<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('rqc_inspections')
            ->select('user_id', 'inspected_date', 'checking_time', 'cell_id')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('user_id', 'inspected_date', 'checking_time', 'cell_id')
            ->having('total', '>', 1)
            ->get();

        if ($duplicates->isNotEmpty()) {
            $ids = DB::table('rqc_inspections')
                ->where(function ($query) use ($duplicates): void {
                    foreach ($duplicates as $duplicate) {
                        $query->orWhere(function ($query) use ($duplicate): void {
                            $query
                                ->where('user_id', $duplicate->user_id)
                                ->where('inspected_date', $duplicate->inspected_date)
                                ->where('checking_time', $duplicate->checking_time)
                                ->where('cell_id', $duplicate->cell_id);
                        });
                    }
                })
                ->orderBy('id')
                ->pluck('id')
                ->implode(', ');

            throw new RuntimeException(
                'Migrasi dihentikan: ada beberapa sesi di slot yang sama (user + tanggal + checking time + cell). '
                ."Sesi yang terlibat: {$ids}. Gabungkan atau putuskan data lama terlebih dahulu."
            );
        }

        Schema::table('rqc_inspections', function (Blueprint $table) {
            $table->unique(
                ['user_id', 'inspected_date', 'checking_time', 'cell_id'],
                'rqc_inspections_slot_unique',
            );
        });

        Schema::table('rqc_inspections', function (Blueprint $table) {
            $table->dropUnique('rqc_inspections_session_unique');
            $table->dropForeign(['area_id']);
            $table->unsignedBigInteger('area_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        $multiAreaSessions = DB::table('rqc_inspection_areas')
            ->select('rqc_inspection_id')
            ->groupBy('rqc_inspection_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($multiAreaSessions) {
            throw new RuntimeException(
                'Rollback dihentikan: sudah ada sesi multi-area. Kembalikan ke satu area per sesi terlebih dahulu.'
            );
        }

        DB::table('rqc_inspections')
            ->whereNull('area_id')
            ->update([
                'area_id' => DB::raw(
                    '(SELECT area_id FROM rqc_inspection_areas WHERE rqc_inspection_id = rqc_inspections.id LIMIT 1)'
                ),
            ]);

        Schema::table('rqc_inspections', function (Blueprint $table) {
            $table->dropUnique('rqc_inspections_slot_unique');
            $table->unsignedBigInteger('area_id')->nullable(false)->change();
            $table->foreign('area_id')->references('id')->on('areas')->restrictOnDelete();
            $table->unique(
                ['user_id', 'inspected_date', 'checking_time', 'cell_id', 'area_id'],
                'rqc_inspections_session_unique',
            );
        });
    }
};
