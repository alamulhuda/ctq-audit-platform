<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('process_defects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('model_process_id')->constrained('model_processes')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['model_process_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('process_defects');
    }
};
