<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role ENUM('roving', 'admin', 'auditor', 'document') NOT NULL DEFAULT 'roving'");
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('can_access_dashboard')->default(true)->after('is_active');
            $table->boolean('can_access_documents')->default(true)->after('can_access_dashboard');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['can_access_dashboard', 'can_access_documents']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::table('users')->where('role', 'document')->update(['role' => 'auditor']);
            DB::statement("ALTER TABLE users MODIFY role ENUM('roving', 'admin', 'auditor') NOT NULL DEFAULT 'roving'");
        }
    }
};
