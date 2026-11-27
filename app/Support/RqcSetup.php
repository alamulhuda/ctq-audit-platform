<?php

namespace App\Support;

use App\Models\ModelProcess;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class RqcSetup
{
    /**
     * @return Collection<int, ModelProcess>
     */
    public static function processes(int $modelId, int $areaId): Collection
    {
        return ModelProcess::query()
            ->active()
            ->where('model_id', $modelId)
            ->where('area_id', $areaId)
            ->with(['defects' => fn ($query) => $query->active()])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * Build the repeater state for a model and area.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function formItems(?int $modelId, ?int $areaId): array
    {
        if (! $modelId || ! $areaId) {
            return [];
        }

        $items = [];

        foreach (self::processes($modelId, $areaId) as $process) {
            $defects = [];

            foreach ($process->defects as $defect) {
                $defects[(string) Str::uuid()] = [
                    'process_defect_id' => $defect->id,
                    'qty' => 0,
                    'photo' => null,
                    'action_plan' => null,
                    'photo_action_plan' => null,
                    'stop_line_duration' => null,
                    'root_cause' => null,
                    'corrective' => null,
                ];
            }

            $items[(string) Str::uuid()] = [
                'model_process_id' => $process->id,
                'ctq_type_id' => $process->ctq_type_id,
                'qty_check' => $process->qty_check_default,
                'defects' => $defects,
                'photo' => null,
                'action_plan' => null,
                'photo_action_plan' => null,
                'stop_line_duration' => null,
                'root_cause' => null,
                'corrective' => null,
            ];
        }

        return $items;
    }
}
