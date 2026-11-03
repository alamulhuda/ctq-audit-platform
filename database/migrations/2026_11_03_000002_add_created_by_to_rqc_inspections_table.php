<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `user_id` tetap roving yang diinspeksi. `created_by` mencatat siapa yang
     * benar-benar menginput (admin yang menginput atas nama roving).
     *
     * Nullable karena data lama belum punya jejak ini.
     */
    public function up(): void
    {
        Schema::table('rqc_inspections', function (Blueprint $table) {
            $table->foreignId('created_by')
                ->nullable()
                ->after('user_id')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('rqc_inspections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
