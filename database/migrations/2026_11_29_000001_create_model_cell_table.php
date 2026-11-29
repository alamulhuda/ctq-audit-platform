<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penugasan cell per model untuk filter dashboard. Cell yang dinonaktifkan
 * pada pivot ini disembunyikan dari filter tanpa menghapus riwayat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('model_cell', function (Blueprint $table) {
            $table->id();
            $table->foreignId('model_id')->constrained('models')->cascadeOnDelete();
            $table->foreignId('cell_id')->constrained('cells')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['model_id', 'cell_id']);
        });

        // Backfill dari data yang sudah ada supaya filter tidak berubah:
        // cell sesi RQC dan cell inspeksi TQC (lewat PO) per model.
        $now = now();

        $rows = DB::table('rqc_inspections')
            ->select('model_id', 'cell_id')
            ->distinct()
            ->union(
                DB::table('tqc_inspections')
                    ->join('purchase_orders', 'purchase_orders.id', '=', 'tqc_inspections.purchase_order_id')
                    ->select('purchase_orders.model_id', 'tqc_inspections.cell_id')
                    ->distinct(),
            )
            ->get();

        DB::table('model_cell')->insertOrIgnore(
            $rows
                ->filter(fn (object $row): bool => $row->model_id !== null && $row->cell_id !== null)
                ->map(fn (object $row): array => [
                    'model_id' => (int) $row->model_id,
                    'cell_id' => (int) $row->cell_id,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
                ->values()
                ->all(),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('model_cell');
    }
};
