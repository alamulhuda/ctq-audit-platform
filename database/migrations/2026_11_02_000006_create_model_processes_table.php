<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('model_processes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('model_id')->constrained('models')->cascadeOnDelete();
            $table->foreignId('area_id')->constrained('areas')->restrictOnDelete();
            $table->foreignId('ctq_type_id')->constrained('ctq_types')->restrictOnDelete();
            $table->string('name');
            $table->unsignedInteger('qty_check_default')->default(20);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['model_id', 'area_id', 'name']);
            $table->index(['model_id', 'area_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('model_processes');
    }
};
