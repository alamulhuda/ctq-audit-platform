<?php

namespace App\Support;

use App\Models\Area;
use App\Models\ModelProcess;
use Illuminate\Database\Eloquent\Collection;

class RqcSetup
{
    /**
     * Proses aktif untuk satu model, dibatasi ke area yang dipilih.
     *
     * @param  array<int|string>|int  $areaIds
     * @return Collection<int, ModelProcess>
     */
    public static function processes(int $modelId, array|int $areaIds): Collection
    {
        $areaIds = self::normalizeAreaIds($areaIds);

        if ($areaIds === []) {
            return new Collection;
        }

        return ModelProcess::query()
            ->active()
            ->where('model_id', $modelId)
            ->whereIn('area_id', $areaIds)
            ->with([
                'area:id,name',
                'ctqType:id,name',
                'defects' => fn ($query) => $query->active(),
            ])
            ->get()
            ->sortBy([
                ['area.name', 'asc'],
                ['sort_order', 'asc'],
                ['name', 'asc'],
            ])
            ->values();
    }

    /**
     * Area yang punya proses aktif untuk model, ditambah area yang sudah
     * dipilih pada sesi lama (supaya koreksi tetap bisa menampilkannya).
     *
     * @param  array<int|string>  $includeIds
     * @return Collection<int, Area>
     */
    public static function areas(int $modelId, array $includeIds = []): Collection
    {
        $includeIds = self::normalizeAreaIds($includeIds);
        $setupAreaIds = ModelProcess::query()
            ->active()
            ->where('model_id', $modelId)
            ->distinct()
            ->pluck('area_id')
            ->all();

        $areaIds = array_values(array_unique([...$setupAreaIds, ...$includeIds]));

        if ($areaIds === []) {
            return new Collection;
        }

        return Area::query()
            ->whereIn('id', $areaIds)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Build the repeater state for a model and the selected areas.
     *
     * @param  array<int|string>|int|null  $areaIds
     * @return array<string, array<string, mixed>>
     */
    public static function formItems(?int $modelId, array|int|null $areaIds): array
    {
        $areaIds = self::normalizeAreaIds($areaIds);

        if (! $modelId || $areaIds === []) {
            return [];
        }

        $items = [];

        foreach (self::processes($modelId, $areaIds) as $process) {
            $items[(int) $process->getKey()] = self::itemState($process);
        }

        return $items;
    }

    /**
     * Gabungkan item yang sudah ada dengan proses dari pilihan area terbaru.
     * Item yang prosesnya masih ada dipertahankan; item area yang dilepas
     * dibuang; proses baru mendapat state default.
     *
     * @param  array<string, array<string, mixed>>  $existing
     * @param  array<int|string>|int|null  $areaIds
     * @return array<string, array<string, mixed>>
     */
    public static function mergeFormItems(array $existing, ?int $modelId, array|int|null $areaIds): array
    {
        $areaIds = self::normalizeAreaIds($areaIds);

        if (! $modelId || $areaIds === []) {
            return [];
        }

        $existingByProcess = [];

        foreach ($existing as $key => $item) {
            if (is_array($item) && filled($item['model_process_id'] ?? null)) {
                $existingByProcess[(int) $item['model_process_id']] = [
                    'key' => $key,
                    'item' => $item,
                ];
            }
        }

        $items = [];

        foreach (self::processes($modelId, $areaIds) as $process) {
            $entry = $existingByProcess[$process->getKey()] ?? null;

            if ($entry) {
                $items[$entry['key']] = $entry['item'];
            } else {
                $items[(int) $process->getKey()] = self::itemState($process);
            }
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function itemState(ModelProcess $process): array
    {
        $defects = [];

        foreach ($process->defects as $defect) {
            $defects[(int) $defect->getKey()] = [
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

        return [
            'model_process_id' => $process->id,
            'area_id' => $process->area_id,
            'area_name' => $process->area?->name,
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

    /**
     * @param  array<int|string>|int|null  $areaIds
     * @return array<int>
     */
    public static function normalizeAreaIds(array|int|null $areaIds): array
    {
        if ($areaIds === null) {
            return [];
        }

        return collect(is_array($areaIds) ? $areaIds : [$areaIds])
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }
}
