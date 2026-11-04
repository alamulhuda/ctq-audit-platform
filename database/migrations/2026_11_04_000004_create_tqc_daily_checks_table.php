<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tqc_daily_checks', function (Blueprint $table) {
            $table->id();
            $table->date('check_date');
            $table->foreignId('cell_id')->constrained('cells')->restrictOnDelete();
            $table->foreignId('model_id')->constrained('models')->restrictOnDelete();
            $table->unsignedInteger('target_per_hour')->default(120);
            $table->unsignedTinyInteger('hours')->default(8);
            $table->unsignedInteger('qty_check')->default(960);
            $table->string('origin', 20)->default('manual');
            $table->timestamps();

            $table->unique(['check_date', 'cell_id', 'model_id'], 'tqc_daily_checks_row_unique');
            $table->index(['check_date', 'model_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tqc_daily_checks');
    }
};
