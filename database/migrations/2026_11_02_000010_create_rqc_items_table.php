<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rqc_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rqc_inspection_id')->constrained('rqc_inspections')->cascadeOnDelete();
            $table->foreignId('model_process_id')->constrained('model_processes')->restrictOnDelete();
            $table->foreignId('ctq_type_id')->constrained('ctq_types')->restrictOnDelete();
            $table->unsignedInteger('qty_check')->default(20);
            $table->unsignedInteger('qty_defect')->default(0);
            $table->string('photo')->nullable();
            $table->text('action_plan')->nullable();
            $table->string('photo_action_plan')->nullable();
            $table->string('stop_line_duration')->nullable();
            $table->text('root_cause')->nullable();
            $table->text('corrective')->nullable();
            $table->timestamps();

            $table->unique(['rqc_inspection_id', 'model_process_id']);
            $table->index(['model_process_id', 'ctq_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rqc_items');
    }
};
