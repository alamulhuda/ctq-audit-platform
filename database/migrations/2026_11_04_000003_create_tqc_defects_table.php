<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tqc_defects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tqc_inspection_id')->constrained('tqc_inspections')->cascadeOnDelete();
            $table->string('type')->default('');
            $table->string('defect_name');
            $table->foreignId('ctq_type_id')->nullable()->constrained('ctq_types')->nullOnDelete();
            $table->string('defect_code')->nullable();
            $table->unsignedInteger('qty')->default(0);
            $table->timestamps();

            $table->unique(['tqc_inspection_id', 'type', 'defect_name'], 'tqc_defects_row_unique');
            $table->index('defect_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tqc_defects');
    }
};
