<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('model_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('model_id')->constrained('models')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'model_id']);
        });

        $this->backfill();
    }

    /**
     * Roving yang sudah ada tetap mendapat akses ke semua model yang punya
     * setup CTQ aktif, supaya migrasi tidak mengunci siapa pun.
     */
    private function backfill(): void
    {
        $modelIds = DB::table('models')
            ->where('is_active', true)
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('model_processes')
                    ->whereColumn('model_processes.model_id', 'models.id')
                    ->where('is_active', true);
            })
            ->orderBy('id')
            ->pluck('id');

        if ($modelIds->isEmpty()) {
            return;
        }

        $now = now();
        $rows = [];

        DB::table('users')
            ->where('role', 'roving')
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $userId) use ($modelIds, $now, &$rows): void {
                foreach ($modelIds as $modelId) {
                    $rows[] = [
                        'user_id' => $userId,
                        'model_id' => $modelId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            });

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('model_user')->insertOrIgnore($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('model_user');
    }
};
