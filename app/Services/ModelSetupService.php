<?php

namespace App\Services;

use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use Illuminate\Support\Facades\DB;

/**
 * Menyalin setup proses + defect dari satu model ke model lain.
 *
 * Hanya menambah: proses dengan kombinasi area + nama yang sudah ada dilewati.
 * Riwayat RQC dan setup model tujuan tidak pernah dihapus.
 */
class ModelSetupService
{
    /**
     * @return array{processes_created: int, processes_skipped: int, defects_created: int, defects_skipped: int}
     */
    public function duplicate(ProductionModel $source, ProductionModel $target): array
    {
        return DB::transaction(function () use ($source, $target): array {
            $processesCreated = 0;
            $processesSkipped = 0;
            $defectsCreated = 0;
            $defectsSkipped = 0;

            $processes = $source->processes()
                ->with('defects')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

            foreach ($processes as $process) {
                $copy = ModelProcess::query()->firstOrCreate(
                    [
                        'model_id' => $target->getKey(),
                        'area_id' => $process->area_id,
                        'name' => $process->name,
                    ],
                    [
                        'ctq_type_id' => $process->ctq_type_id,
                        'qty_check_default' => $process->qty_check_default,
                        'is_usp' => $process->is_usp,
                        'sort_order' => $process->sort_order,
                        'is_active' => $process->is_active,
                    ],
                );

                $copy->wasRecentlyCreated ? $processesCreated++ : $processesSkipped++;

                foreach ($process->defects as $defect) {
                    $defectCopy = ProcessDefect::query()->firstOrCreate(
                        [
                            'model_process_id' => $copy->getKey(),
                            'name' => $defect->name,
                        ],
                        [
                            'sort_order' => $defect->sort_order,
                            'is_active' => $defect->is_active,
                        ],
                    );

                    $defectCopy->wasRecentlyCreated ? $defectsCreated++ : $defectsSkipped++;
                }
            }

            return [
                'processes_created' => $processesCreated,
                'processes_skipped' => $processesSkipped,
                'defects_created' => $defectsCreated,
                'defects_skipped' => $defectsSkipped,
            ];
        });
    }
}
