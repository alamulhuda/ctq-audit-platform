<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rqc_inspection_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rqc_inspection_id')->constrained('rqc_inspections')->cascadeOnDelete();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['rqc_inspection_id', 'area_id']);
            $table->index('area_id');
        });

        DB::table('rqc_inspections')
            ->whereNotNull('area_id')
            ->orderBy('id')
            ->chunkById(500, function ($inspections): void {
                $now = now();

                $rows = $inspections->map(fn (object $inspection): array => [
                    'rqc_inspection_id' => $inspection->id,
                    'area_id' => $inspection->area_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                DB::table('rqc_inspection_areas')->insertOrIgnore($rows);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('rqc_inspection_areas');
    }
};
