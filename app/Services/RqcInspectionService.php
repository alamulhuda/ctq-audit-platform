<?php

namespace App\Services;

use App\Models\Area;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\User;
use App\Support\RqcSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RqcInspectionService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): RqcInspection
    {
        $inspector = $this->resolveInspector($data, $actor);

        try {
            return DB::transaction(fn (): RqcInspection => $this->persist($data, $actor, $inspector));
        } catch (UniqueConstraintViolationException) {
            // Dua tab / dua perangkat submit sesi yang sama hampir bersamaan.
            // Cek exists() di atas bisa lolos, unique index yang menahan.
            throw ValidationException::withMessages([
                'inspected_date' => "Sesi ini sudah diinput untuk {$inspector->name} pada tanggal, waktu, cell, dan area yang sama.",
            ]);
        }
    }

    /**
     * Siapa roving yang diinspeksi. Roving selalu atas namanya sendiri;
     * admin wajib memilih roving yang diwakili.
     *
     * @param  array<string, mixed>  $data
     */
    protected function resolveInspector(array $data, User $actor): User
    {
        $requestedId = $data['user_id'] ?? null;

        if (! $actor->isAdmin()) {
            if (filled($requestedId) && (int) $requestedId !== (int) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'user_id' => 'Tidak boleh menginput atas nama roving lain.',
                ]);
            }

            return $actor;
        }

        if (blank($requestedId)) {
            throw ValidationException::withMessages([
                'user_id' => 'Pilih roving yang diinspeksi.',
            ]);
        }

        $inspector = User::query()->find($requestedId);

        if (! $inspector || ! $inspector->isRoving() || ! $inspector->is_active) {
            throw ValidationException::withMessages([
                'user_id' => 'Roving tidak ditemukan atau tidak aktif.',
            ]);
        }

        return $inspector;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function persist(array $data, User $actor, User $inspector): RqcInspection
    {
        $purchaseOrder = PurchaseOrder::query()->find($data['purchase_order_id'] ?? null);

        if (! $purchaseOrder) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'PO tidak ditemukan.',
            ]);
        }

        $selectedModelId = $data['model_id'] ?? null;

        if (filled($selectedModelId) && (int) $selectedModelId !== (int) $purchaseOrder->model_id) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'PO tidak sesuai dengan model yang dipilih.',
            ]);
        }

        $areaId = (int) ($data['area_id'] ?? 0);

        if (! Area::query()->whereKey($areaId)->exists()) {
            throw ValidationException::withMessages([
                'area_id' => 'Area tidak ditemukan.',
            ]);
        }

        $checkingTime = (string) ($data['checking_time'] ?? '');

        if (! array_key_exists($checkingTime, RqcInspection::checkingTimeOptions())) {
            throw ValidationException::withMessages([
                'checking_time' => 'Waktu pengecekan harus pagi atau sore.',
            ]);
        }

        $inspectedDate = CarbonImmutable::parse($data['inspected_date'] ?? 'today')->toDateString();

        $duplicate = RqcInspection::query()
            ->where('user_id', $inspector->getKey())
            ->whereDate('inspected_date', $inspectedDate)
            ->where('checking_time', $checkingTime)
            ->where('cell_id', $data['cell_id'] ?? null)
            ->where('area_id', $areaId)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'inspected_date' => "Sesi ini sudah diinput untuk {$inspector->name} pada tanggal, waktu, cell, dan area yang sama.",
            ]);
        }

        $processes = RqcSetup::processes((int) $purchaseOrder->model_id, $areaId);

        if ($processes->isEmpty()) {
            throw ValidationException::withMessages([
                'area_id' => 'Setup CTQ untuk model dan area ini belum tersedia.',
            ]);
        }

        $submittedItems = $this->submittedItems($data['items'] ?? []);

        $inspection = RqcInspection::query()->create([
            'user_id' => $inspector->getKey(),
            'created_by' => $actor->getKey(),
            'inspected_date' => $inspectedDate,
            'checking_time' => $checkingTime,
            'cell_id' => $data['cell_id'],
            'model_id' => $purchaseOrder->model_id,
            'purchase_order_id' => $purchaseOrder->getKey(),
            'area_id' => $areaId,
            'note' => $data['note'] ?? null,
        ]);

        foreach ($processes as $process) {
            $submittedItem = $submittedItems->get($process->getKey(), []);
            $submittedDefects = $this->submittedDefects($submittedItem['defects'] ?? []);

            $qtyTotal = 0;
            $defectsToCreate = [];

            foreach ($process->defects as $defect) {
                $qty = (int) ($submittedDefects->get($defect->getKey())['qty'] ?? 0);

                if ($qty < 0) {
                    throw ValidationException::withMessages([
                        'items' => "Qty defect {$defect->name} tidak boleh negatif.",
                    ]);
                }

                $qtyTotal += $qty;

                if ($qty > 0) {
                    $defectsToCreate[$defect->getKey()] = $qty;
                }
            }

            if ($qtyTotal > $process->qty_check_default) {
                throw ValidationException::withMessages([
                    'items' => "Jumlah defect proses {$process->name} ({$qtyTotal}) melebihi qty check ({$process->qty_check_default}).",
                ]);
            }

            $item = $inspection->items()->create([
                'model_process_id' => $process->getKey(),
                'ctq_type_id' => $process->ctq_type_id,
                'qty_check' => $process->qty_check_default,
                'qty_defect' => $qtyTotal,
                'photo' => $this->stringOrNull($submittedItem['photo'] ?? null),
                'action_plan' => $this->stringOrNull($submittedItem['action_plan'] ?? null),
                'photo_action_plan' => $this->stringOrNull($submittedItem['photo_action_plan'] ?? null),
                'stop_line_duration' => $this->stringOrNull($submittedItem['stop_line_duration'] ?? null),
                'root_cause' => $this->stringOrNull($submittedItem['root_cause'] ?? null),
                'corrective' => $this->stringOrNull($submittedItem['corrective'] ?? null),
            ]);

            foreach ($defectsToCreate as $defectId => $qty) {
                $item->defects()->create([
                    'process_defect_id' => $defectId,
                    'qty' => $qty,
                ]);
            }

            $item->recalculateQtyDefect();
        }

        return $inspection->load('items.defects');
    }

    /**
     * @param  array<int|string, mixed>  $items
     * @return Collection<int|string, array<string, mixed>>
     */
    protected function submittedItems(array $items): Collection
    {
        return collect($items)
            ->filter(fn (mixed $item): bool => is_array($item) && filled($item['model_process_id'] ?? null))
            ->keyBy(fn (array $item): int => (int) $item['model_process_id']);
    }

    /**
     * @param  array<int|string, mixed>  $defects
     * @return Collection<int|string, array<string, mixed>>
     */
    protected function submittedDefects(array $defects): Collection
    {
        return collect($defects)
            ->filter(fn (mixed $defect): bool => is_array($defect) && filled($defect['process_defect_id'] ?? null))
            ->keyBy(fn (array $defect): int => (int) $defect['process_defect_id']);
    }

    protected function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
