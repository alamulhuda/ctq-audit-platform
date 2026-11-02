<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rqc_item_defects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rqc_item_id')->constrained('rqc_items')->cascadeOnDelete();
            $table->foreignId('process_defect_id')->constrained('process_defects')->restrictOnDelete();
            $table->unsignedInteger('qty')->default(0);
            $table->timestamps();

            $table->unique(['rqc_item_id', 'process_defect_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rqc_item_defects');
    }
};
