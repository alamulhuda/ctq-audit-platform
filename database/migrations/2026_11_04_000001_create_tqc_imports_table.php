<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tqc_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('file_name');
            $table->string('status', 20);
            $table->unsignedInteger('rows_read')->default(0);
            $table->unsignedInteger('rows_imported')->default(0);
            $table->unsignedInteger('rows_created')->default(0);
            $table->unsignedInteger('rows_skipped')->default(0);
            $table->unsignedInteger('rows_failed')->default(0);
            $table->unsignedInteger('defect_qty')->default(0);
            $table->json('header')->nullable();
            $table->json('mapping')->nullable();
            $table->json('failed_rows')->nullable();
            $table->dateTime('imported_at')->nullable();
            $table->timestamps();

            $table->index('imported_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tqc_imports');
    }
};
