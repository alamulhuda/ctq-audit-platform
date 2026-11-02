<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('po_number')->unique();
            $table->string('pwi_no')->nullable();
            $table->foreignId('model_id')->constrained('models')->restrictOnDelete();
            $table->string('article')->nullable();
            $table->unsignedInteger('qty_order')->nullable();
            $table->string('destination')->nullable();
            $table->timestamps();

            $table->index('model_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_orders');
    }
};
