<?php

use App\Support\DefectName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Grup USP per model untuk halaman Defect CTQ.
 *
 * Satu proses hanya boleh masuk satu grup (`model_processes.usp_group_id`).
 * Defect TQC tidak punya dimensi proses, jadi relasinya dipetakan manual
 * lewat `usp_group_tqc_defects` (nama dan/atau kode defect).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usp_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('model_id')->constrained('models')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['model_id', 'name']);
        });

        Schema::table('model_processes', function (Blueprint $table) {
            $table->foreignId('usp_group_id')
                ->nullable()
                ->after('is_usp')
                ->constrained('usp_groups')
                ->nullOnDelete();
        });

        Schema::create('usp_group_tqc_defects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usp_group_id')->constrained('usp_groups')->cascadeOnDelete();
            $table->string('defect_name');
            $table->string('defect_code')->nullable();
            $table->timestamps();

            $table->unique(['usp_group_id', 'defect_name']);
        });

        $this->backfillGroups();
        $this->backfillTqcMappings();
    }

    public function down(): void
    {
        Schema::dropIfExists('usp_group_tqc_defects');

        Schema::table('model_processes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('usp_group_id');
        });

        Schema::dropIfExists('usp_groups');
    }

    /**
     * Proses USP lama otomatis dibuatkan grup (nama = nama proses) supaya
     * halaman tidak kosong. Admin bisa menggabungkan/mengganti nama grup.
     */
    private function backfillGroups(): void
    {
        $now = now();
        $groups = [];
        $order = [];

        $processes = DB::table('model_processes')
            ->where('is_usp', true)
            ->orderBy('model_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'model_id', 'name']);

        foreach ($processes as $process) {
            $name = trim((string) $process->name);
            $key = $process->model_id.'|'.DefectName::normalize($name);

            if (! isset($groups[$key])) {
                $order[$process->model_id] = ($order[$process->model_id] ?? 0) + 1;

                $groups[$key] = DB::table('usp_groups')->insertGetId([
                    'model_id' => $process->model_id,
                    'name' => $name,
                    'sort_order' => $order[$process->model_id],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('model_processes')
                ->where('id', $process->id)
                ->update(['usp_group_id' => $groups[$key]]);
        }
    }

    /**
     * Petakan defect TQC yang namanya persis sama (tanpa beda huruf/spasi)
     * dengan defect proses pada grup. Sisanya diatur manual di admin.
     */
    private function backfillTqcMappings(): void
    {
        $now = now();

        $tqcNames = DB::table('tqc_defects')
            ->join('tqc_inspections', 'tqc_inspections.id', '=', 'tqc_defects.tqc_inspection_id')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'tqc_inspections.purchase_order_id')
            ->whereNotNull('purchase_orders.model_id')
            ->select('purchase_orders.model_id', 'tqc_defects.defect_name')
            ->distinct()
            ->get()
            ->groupBy('model_id')
            ->map(fn ($rows): array => $rows
                ->mapWithKeys(fn (object $row): array => [
                    DefectName::normalize($row->defect_name) => $row->defect_name,
                ])
                ->all());

        if ($tqcNames->isEmpty()) {
            return;
        }

        $groups = DB::table('usp_groups')->get(['id', 'model_id']);

        foreach ($groups as $group) {
            $names = $tqcNames->get($group->model_id, []);

            if ($names === []) {
                continue;
            }

            $defects = DB::table('process_defects')
                ->join('model_processes', 'model_processes.id', '=', 'process_defects.model_process_id')
                ->where('model_processes.usp_group_id', $group->id)
                ->where('process_defects.is_active', true)
                ->distinct()
                ->pluck('process_defects.name');

            $rows = [];

            foreach ($defects as $defect) {
                $key = DefectName::normalize($defect);

                if (! isset($names[$key])) {
                    continue;
                }

                $rows[] = [
                    'usp_group_id' => $group->id,
                    'defect_name' => $names[$key],
                    'defect_code' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                DB::table('usp_group_tqc_defects')->insertOrIgnore($rows);
            }
        }
    }
};
