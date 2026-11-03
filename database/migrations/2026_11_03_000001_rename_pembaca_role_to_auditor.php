<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Rename role `pembaca` menjadi `auditor`.
     *
     * Tiga langkah: lebarkan enum, pindahkan data, lalu sempitkan enum.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE users MODIFY role ENUM('roving', 'admin', 'pembaca', 'auditor') NOT NULL DEFAULT 'roving'");

        DB::table('users')->where('role', 'pembaca')->update(['role' => 'auditor']);

        DB::statement("ALTER TABLE users MODIFY role ENUM('roving', 'admin', 'auditor') NOT NULL DEFAULT 'roving'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE users MODIFY role ENUM('roving', 'admin', 'pembaca', 'auditor') NOT NULL DEFAULT 'roving'");

        DB::table('users')->where('role', 'auditor')->update(['role' => 'pembaca']);

        DB::statement("ALTER TABLE users MODIFY role ENUM('roving', 'admin', 'pembaca') NOT NULL DEFAULT 'roving'");
    }
};
