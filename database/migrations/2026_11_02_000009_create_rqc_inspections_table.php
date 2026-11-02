<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rqc_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('inspected_date');
            $table->string('checking_time', 20);
            $table->foreignId('cell_id')->constrained('cells')->restrictOnDelete();
            $table->foreignId('model_id')->constrained('models')->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(
                ['user_id', 'inspected_date', 'checking_time', 'cell_id', 'area_id'],
                'rqc_inspections_session_unique',
            );
            $table->index(['inspected_date', 'cell_id', 'model_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rqc_inspections');
    }
};
