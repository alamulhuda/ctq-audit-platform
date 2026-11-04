<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tqc_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tqc_import_id')->constrained('tqc_imports')->cascadeOnDelete();
            $table->date('inspected_date');
            // time_start dan seq wajib terisi: MySQL menganggap NULL unik,
            // sehingga kunci idempoten akan gagal bila dibiarkan kosong.
            $table->string('time_start', 8)->default('00:00:00');
            $table->string('time_end', 8)->nullable();
            $table->foreignId('cell_id')->constrained('cells')->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->unsignedInteger('seq')->default(0);
            $table->string('category')->nullable();
            $table->timestamps();

            $table->unique(
                ['inspected_date', 'time_start', 'cell_id', 'purchase_order_id', 'seq'],
                'tqc_inspections_row_unique',
            );
            $table->index(['inspected_date', 'cell_id']);
            $table->index('purchase_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tqc_inspections');
    }
};
