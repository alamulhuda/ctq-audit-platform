<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cells', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('factory');
            $table->timestamps();

            $table->unique(['name', 'factory']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cells');
    }
};
