<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Area;
use App\Models\Cell;
use App\Models\ModelProcess;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\RqcItem;
use App\Models\RqcItemDefect;
use App\Models\User;
use App\Notifications\RqcSubmittedNotification;
use App\Support\RqcSetup;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class RqcInspectionService
{
    /**
     * Target sesi RQC per cell per hari. Sesi berikutnya tetap disimpan
     * tetapi memunculkan peringatan (lihat docs/decisions/0008).
     */
    public const DAILY_SESSION_TARGET = 2;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): RqcInspection
    {
        $inspector = $this->resolveInspector($data, $actor);

        try {
            $inspection = DB::transaction(fn (): RqcInspection => $this->persist($data, $actor, $inspector));
        } catch (UniqueConstraintViolationException) {
            // Dua tab / dua perangkat submit sesi yang sama hampir bersamaan.
            // Cek exists() di atas bisa lolos, unique index yang menahan.
            throw ValidationException::withMessages([
                'inspected_date' => "Sesi ini sudah diinput untuk {$inspector->name} pada tanggal, waktu, dan cell yang sama.",
            ]);
        }

        $this->notifyAdmins($inspection, $actor, 'created');

        return $inspection;
    }

    /**
     * Peringatan saat sesi baru membuat sebuah cell melewati target harian.
     * Sesi ke-3 dan seterusnya tetap disimpan, hanya diberi peringatan.
     */
    public function overflowWarning(RqcInspection $inspection): ?string
    {
        $sessions = RqcInspection::query()
            ->whereDate('inspected_date', $inspection->inspected_date)
            ->where('cell_id', $inspection->cell_id)
            ->withSum('items as items_sum_qty_check', 'qty_check')
            ->get();

        if ($sessions->count() <= self::DAILY_SESSION_TARGET) {
            return null;
        }

        $sample = (int) $sessions->sum('items_sum_qty_check');
        $cell = $inspection->cell?->name ?? 'Cell';

        return "{$cell} sudah memiliki {$sessions->count()} sesi hari ini, melewati target "
            .self::DAILY_SESSION_TARGET.' sesi. '
            ."Sesi ini tetap tersimpan sehingga total sampel cell menjadi {$sample} pcs.";
    }

    /**
     * Koreksi sesi RQC. Admin boleh mengubah header sesi (kecuali model),
     * area, qty check, proses, qty defect, dan catatan. Roving boleh
     * mengoreksi sesinya sendiri: checking time, cell, PO, area, dan item.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(RqcInspection $inspection, array $data, User $actor): RqcInspection
    {
        $isAdmin = $actor->isAdmin();
        $isOwner = $actor->isRoving()
            && (int) $inspection->user_id === (int) $actor->getKey();

        if (! $isAdmin && ! $isOwner) {
            throw ValidationException::withMessages([
                'user_id' => 'Hanya pemilik sesi atau admin yang boleh mengoreksi sesi RQC.',
            ]);
        }

        try {
            $updated = DB::transaction(function () use ($inspection, $data, $actor, $isAdmin, $isOwner): RqcInspection {
                if ($isAdmin) {
                    $inspector = $this->resolveInspector($data, $actor, $inspection);
                    $this->updateHeader($inspection, $data, $inspector);
                } elseif ($isOwner) {
                    $this->updateRovingHeader($inspection, $data);
                }

                $currentAreaIds = $inspection->areas()->pluck('areas.id')->all();
                $areaChanges = $this->syncAreas(
                    $inspection,
                    $data['area_ids'] ?? $currentAreaIds,
                    $currentAreaIds,
                );

                $this->updateItems($inspection, $data);

                activity('rqc')
                    ->performedOn($inspection)
                    ->causedBy($actor)
                    ->withProperties([
                        'changes' => $inspection->getChanges(),
                        'areas' => $areaChanges,
                    ])
                    ->log($isAdmin ? 'Koreksi RQC' : 'Koreksi RQC oleh roving');

                return $inspection->load(['items.defects', 'areas']);
            });
        } catch (UniqueConstraintViolationException) {
            $name = $inspection->user?->name ?? 'roving';

            throw ValidationException::withMessages([
                'inspected_date' => "Sesi ini sudah diinput untuk {$name} pada tanggal, waktu, dan cell yang sama.",
            ]);
        }

        $this->notifyAdmins($updated, $actor, 'updated');

        return $updated;
    }

    /**
     * Siapa roving yang diinspeksi. Roving selalu atas namanya sendiri;
     * admin wajib memilih roving yang diwakili. Saat koreksi, roving lama
     * tetap boleh dipakai walau sudah nonaktif karena sesinya sudah tercatat.
     *
     * @param  array<string, mixed>  $data
     */
    protected function resolveInspector(array $data, User $actor, ?RqcInspection $current = null): User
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

        if (! $inspector || ! $inspector->isRoving() || (! $inspector->is_active && $inspector->getKey() !== $current?->user_id)) {
            throw ValidationException::withMessages([
                'user_id' => 'Roving tidak ditemukan atau tidak aktif.',
            ]);
        }

        return $inspector;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function updateHeader(RqcInspection $inspection, array $data, User $inspector): void
    {
        $purchaseOrder = PurchaseOrder::query()->find($data['purchase_order_id'] ?? null);

        if (! $purchaseOrder) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'PO tidak ditemukan.',
            ]);
        }

        if ((int) ($data['model_id'] ?? 0) !== (int) $inspection->model_id) {
            throw ValidationException::withMessages([
                'model_id' => 'Model tidak bisa diubah saat koreksi karena menentukan snapshot proses.',
            ]);
        }

        if ((int) $purchaseOrder->model_id !== (int) $inspection->model_id) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'PO tidak sesuai dengan model sesi ini.',
            ]);
        }

        $checkingTime = (string) ($data['checking_time'] ?? '');

        if (! array_key_exists($checkingTime, RqcInspection::checkingTimeOptions())) {
            throw ValidationException::withMessages([
                'checking_time' => 'Waktu pengecekan harus Pagi atau Sore.',
            ]);
        }

        $inspectedDate = CarbonImmutable::parse($data['inspected_date'] ?? 'today')->toDateString();

        $duplicate = RqcInspection::query()
            ->whereKeyNot($inspection->getKey())
            ->forSlot(
                (int) $inspector->getKey(),
                $inspectedDate,
                $checkingTime,
                (int) ($data['cell_id'] ?? 0),
            )
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'inspected_date' => "Sesi ini sudah diinput untuk {$inspector->name} pada tanggal, waktu, dan cell yang sama.",
            ]);
        }

        $inspection->fill([
            'user_id' => $inspector->getKey(),
            'inspected_date' => $inspectedDate,
            'checking_time' => $checkingTime,
            'cell_id' => $data['cell_id'] ?? null,
            'purchase_order_id' => $purchaseOrder->getKey(),
            'note' => $data['note'] ?? null,
        ])->save();
    }

    /**
     * Koreksi header oleh roving pemilik sesi: checking time, cell, PO, dan
     * area. Tanggal dan model tetap terkunci.
     *
     * @param  array<string, mixed>  $data
     */
    protected function updateRovingHeader(RqcInspection $inspection, array $data): void
    {
        $checkingTime = (string) ($data['checking_time'] ?? $inspection->checking_time);

        if (! array_key_exists($checkingTime, RqcInspection::checkingTimeOptions())) {
            throw ValidationException::withMessages([
                'checking_time' => 'Waktu pengecekan harus Pagi atau Sore.',
            ]);
        }

        $cellId = (int) ($data['cell_id'] ?? $inspection->cell_id);

        if (! Cell::query()->whereKey($cellId)->exists()) {
            throw ValidationException::withMessages([
                'cell_id' => 'Cell tidak ditemukan.',
            ]);
        }

        $purchaseOrder = PurchaseOrder::query()->find(
            $data['purchase_order_id'] ?? $inspection->purchase_order_id,
        );

        if (! $purchaseOrder) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'PO tidak ditemukan.',
            ]);
        }

        if ((int) $purchaseOrder->model_id !== (int) $inspection->model_id) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'PO tidak sesuai dengan model sesi ini.',
            ]);
        }

        $duplicate = RqcInspection::query()
            ->whereKeyNot($inspection->getKey())
            ->forSlot(
                (int) $inspection->user_id,
                $inspection->inspected_date->toDateString(),
                $checkingTime,
                $cellId,
            )
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'checking_time' => 'Sesi lain dengan tanggal, waktu, dan cell yang sama sudah ada.',
            ]);
        }

        $inspection->fill([
            'checking_time' => $checkingTime,
            'cell_id' => $cellId,
            'purchase_order_id' => $purchaseOrder->getKey(),
        ])->save();
    }

    /**
     * Perbarui item sesi: qty check, proses, qty defect, dan catatan.
     * Proses yang tidak diubah mempertahankan snapshot `ctq_type_id`; proses
     * pengganti memakai snapshot dari setup saat koreksi. Item yang dihapus
     * dari form ikut dihapus dari sesi.
     *
     * @param  array<string, mixed>  $data
     */
    protected function updateItems(RqcInspection $inspection, array $data): void
    {
        $submittedItems = $this->submittedItems($data['items'] ?? []);

        if ($submittedItems->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Minimal satu proses harus diisi pada sesi RQC.',
            ]);
        }

        $items = $inspection->items()
            ->with(['defects.processDefect', 'process.defects'])
            ->get()
            ->keyBy(fn (RqcItem $item): int => (int) $item->model_process_id);

        $areaIds = $inspection->areas()->pluck('areas.id')->all();
        $processes = RqcSetup::processes((int) $inspection->model_id, $areaIds)
            ->keyBy(fn (ModelProcess $process): int => (int) $process->getKey());

        $allowedProcessIds = $processes->keys()
            ->merge($items->keys())
            ->map(fn (mixed $id): int => (int) $id)
            ->unique();

        $unknownProcessIds = $submittedItems->keys()
            ->map(fn (mixed $id): int => (int) $id)
            ->diff($allowedProcessIds);

        if ($unknownProcessIds->isNotEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Proses tidak termasuk area yang dipilih pada sesi ini.',
            ]);
        }

        foreach ($submittedItems as $processId => $submittedItem) {
            $processId = (int) $processId;
            $existing = $items->get($processId);
            $process = $existing?->process ?? $processes->get($processId);

            if (! $process) {
                continue;
            }

            // Qty check adalah snapshot setup CTQ. Koreksi hanya mengubah qty
            // defect dan proses; qty check baru hanya diambil untuk proses baru.
            $qtyCheck = $existing
                ? (int) $existing->qty_check
                : (int) $process->qty_check_default;

            $submittedDefects = $this->submittedDefects($submittedItem['defects'] ?? []);

            $allowedDefectIds = collect()
                ->merge(
                    collect($process->defects ?? [])
                        ->filter(fn ($defect): bool => (bool) $defect->is_active)
                        ->pluck('id'),
                )
                ->merge($existing?->defects->pluck('process_defect_id') ?? [])
                ->map(fn (mixed $id): int => (int) $id)
                ->unique()
                ->values();

            foreach ($submittedDefects as $defectId => $submittedDefect) {
                if (! $allowedDefectIds->contains((int) $defectId)) {
                    throw ValidationException::withMessages([
                        'items' => "Defect bukan bagian dari proses {$process->name}.",
                    ]);
                }

                if ((int) ($submittedDefect['qty'] ?? 0) < 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Qty defect tidak boleh negatif.',
                    ]);
                }
            }

            $qtyTotal = 0;

            foreach ($allowedDefectIds as $defectId) {
                $qtyTotal += (int) ($submittedDefects->get($defectId)['qty'] ?? 0);
            }

            if ($qtyTotal > $qtyCheck) {
                throw ValidationException::withMessages([
                    'items' => "Jumlah defect proses {$process->name} ({$qtyTotal}) melebihi qty check ({$qtyCheck}).",
                ]);
            }

            if (! $existing) {
                $existing = $inspection->items()->create([
                    'model_process_id' => $process->getKey(),
                    'ctq_type_id' => $process->ctq_type_id,
                    'qty_check' => $qtyCheck,
                    'qty_defect' => 0,
                    ...$this->mirrorItemDetails(null),
                ]);

                $existing->setRelation('defects', collect());
            }

            $firstDetails = null;

            foreach ($allowedDefectIds as $defectId) {
                $submittedDefect = $submittedDefects->get($defectId, []);
                $qty = (int) ($submittedDefect['qty'] ?? 0);
                $existingDefect = $existing->defects->first(
                    fn ($defect): bool => (int) $defect->process_defect_id === (int) $defectId,
                );

                if ($qty > 0) {
                    $details = $this->defectDetails($submittedDefect, $existingDefect);
                    $processDefect = collect($process->defects ?? [])->firstWhere('id', $defectId)
                        ?? $existingDefect?->processDefect;
                    $this->assertDefectDetails($processDefect?->name ?? 'defect', $details);

                    if ($existingDefect) {
                        $existingDefect->update(['qty' => $qty] + $details);
                    } else {
                        $existing->defects()->create([
                            'process_defect_id' => $defectId,
                            'qty' => $qty,
                            ...$details,
                        ]);
                    }

                    $firstDetails ??= $details;
                } elseif ($existingDefect) {
                    $existingDefect->delete();
                }
            }

            $existing->update($this->mirrorItemDetails($firstDetails));
            $existing->recalculateQtyDefect();
        }

        $removedProcessIds = $items->keys()
            ->map(fn (mixed $id): int => (int) $id)
            ->diff($submittedItems->keys()->map(fn (mixed $id): int => (int) $id));

        // Form Filament mengirim seluruh baris proses, sehingga baris yang
        // hilang berarti dihapus admin. Jalur lain (mis. koreksi roving) boleh
        // mengirim sebagian item, jadi penghapusan hanya saat diminta eksplisit.
        if ((bool) ($data['sync_items'] ?? false) && $removedProcessIds->isNotEmpty()) {
            $inspection->items()
                ->whereIn('model_process_id', $removedProcessIds->all())
                ->delete();
        }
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

        if (! $purchaseOrder->model?->is_active) {
            throw ValidationException::withMessages([
                'model_id' => 'Model ini sudah dinonaktifkan.',
            ]);
        }

        if (! $inspector->hasModel((int) $purchaseOrder->model_id)) {
            throw ValidationException::withMessages([
                'model_id' => 'Model ini belum ditugaskan ke roving tersebut.',
            ]);
        }

        $areaIds = $this->resolveAreaIds(
            $data['area_ids'] ?? null,
            (int) $purchaseOrder->model_id,
        );

        $checkingTime = (string) ($data['checking_time'] ?? '');

        if (! array_key_exists($checkingTime, RqcInspection::checkingTimeOptions())) {
            throw ValidationException::withMessages([
                'checking_time' => 'Waktu pengecekan harus Pagi atau Sore.',
            ]);
        }

        $inspectedDate = CarbonImmutable::parse($data['inspected_date'] ?? 'today')->toDateString();

        $duplicate = RqcInspection::query()
            ->forSlot(
                (int) $inspector->getKey(),
                $inspectedDate,
                $checkingTime,
                (int) ($data['cell_id'] ?? 0),
            )
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'inspected_date' => "Sesi ini sudah diinput untuk {$inspector->name} pada tanggal, waktu, dan cell yang sama.",
            ]);
        }

        $processes = RqcSetup::processes((int) $purchaseOrder->model_id, $areaIds);

        if ($processes->isEmpty()) {
            throw ValidationException::withMessages([
                'area_ids' => 'Setup CTQ untuk area yang dipilih belum tersedia.',
            ]);
        }

        $submittedItems = $this->submittedItems($data['items'] ?? []);
        $processesById = $processes->keyBy(fn (ModelProcess $process): int => (int) $process->getKey());
        $unknownProcessIds = $submittedItems->keys()
            ->map(fn (mixed $id): int => (int) $id)
            ->diff($processesById->keys());

        if ($unknownProcessIds->isNotEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Proses tidak sesuai dengan model dan area yang dipilih.',
            ]);
        }

        foreach ($submittedItems as $processId => $submittedItem) {
            $process = $processesById->get((int) $processId);

            if (! $process) {
                continue;
            }

            $allowedDefectIds = $process->defects
                ->pluck('id')
                ->map(fn (mixed $id): int => (int) $id);

            foreach ($this->submittedDefects($submittedItem['defects'] ?? []) as $defectId => $submittedDefect) {
                if (! $allowedDefectIds->contains((int) $defectId)) {
                    throw ValidationException::withMessages([
                        'items' => "Defect bukan bagian dari proses {$process->name}.",
                    ]);
                }

                if ((int) ($submittedDefect['qty'] ?? 0) < 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Qty defect tidak boleh negatif.',
                    ]);
                }
            }
        }

        $inspection = RqcInspection::query()->create([
            'user_id' => $inspector->getKey(),
            'created_by' => $actor->getKey(),
            'inspected_date' => $inspectedDate,
            'checking_time' => $checkingTime,
            'cell_id' => $data['cell_id'],
            'model_id' => $purchaseOrder->model_id,
            'purchase_order_id' => $purchaseOrder->getKey(),
            'note' => $data['note'] ?? null,
        ]);

        $inspection->areas()->sync($areaIds);

        foreach ($processes as $process) {
            $submittedItem = $submittedItems->get($process->getKey(), []);
            $submittedDefects = $this->submittedDefects($submittedItem['defects'] ?? []);

            $qtyCheck = (int) $process->qty_check_default;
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
                    $details = $this->defectDetails(
                        $submittedDefects->get($defect->getKey(), []),
                    );
                    $this->assertDefectDetails($defect->name, $details);

                    $defectsToCreate[$defect->getKey()] = ['qty' => $qty] + $details;
                }
            }

            if ($qtyTotal > $qtyCheck) {
                throw ValidationException::withMessages([
                    'items' => "Jumlah defect proses {$process->name} ({$qtyTotal}) melebihi qty check "
                        ."{$qtyCheck} pcs per proses.",
                ]);
            }

            $firstDetails = collect($defectsToCreate)->first();

            $item = $inspection->items()->create([
                'model_process_id' => $process->getKey(),
                'ctq_type_id' => $process->ctq_type_id,
                'qty_check' => $qtyCheck,
                'qty_defect' => $qtyTotal,
                ...$this->mirrorItemDetails($firstDetails),
            ]);

            foreach ($defectsToCreate as $defectId => $defectData) {
                $item->defects()->create([
                    'process_defect_id' => $defectId,
                    ...$defectData,
                ]);
            }

            $item->recalculateQtyDefect();
        }

        return $inspection->load(['items.defects', 'areas']);
    }

    /**
     * @param  array<int|string>|int|null  $areaIds
     * @param  array<int|string>  $allowedExisting
     * @return array<int>
     */
    protected function resolveAreaIds(mixed $areaIds, int $modelId, array $allowedExisting = []): array
    {
        $ids = RqcSetup::normalizeAreaIds(
            is_array($areaIds) ? $areaIds : ($areaIds === null ? [] : [$areaIds]),
        );

        if ($ids === []) {
            throw ValidationException::withMessages([
                'area_ids' => 'Pilih minimal satu area.',
            ]);
        }

        $foundIds = Area::query()
            ->whereIn('id', $ids)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $unknownIds = array_values(array_diff($ids, $foundIds));

        if ($unknownIds !== []) {
            throw ValidationException::withMessages([
                'area_ids' => 'Area tidak ditemukan.',
            ]);
        }

        $existingIds = RqcSetup::normalizeAreaIds($allowedExisting);
        $newIds = array_values(array_diff($ids, $existingIds));

        if ($newIds !== []) {
            $setupIds = ModelProcess::query()
                ->active()
                ->where('model_id', $modelId)
                ->whereIn('area_id', $newIds)
                ->distinct()
                ->pluck('area_id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

            $withoutSetup = array_values(array_diff($newIds, $setupIds));

            if ($withoutSetup !== []) {
                $names = Area::query()
                    ->whereIn('id', $withoutSetup)
                    ->orderBy('name')
                    ->pluck('name')
                    ->implode(', ');

                throw ValidationException::withMessages([
                    'area_ids' => "Area berikut belum punya proses aktif: {$names}.",
                ]);
            }
        }

        return $ids;
    }

    /**
     * @param  array<int|string>  $currentAreaIds
     * @return array{added: array<int, string>, removed: array<int, string>, sample_before: int, sample_after: int}
     */
    protected function syncAreas(RqcInspection $inspection, mixed $areaIds, array $currentAreaIds): array
    {
        $requested = $this->resolveAreaIds(
            $areaIds,
            (int) $inspection->model_id,
            $currentAreaIds,
        );
        $current = RqcSetup::normalizeAreaIds($currentAreaIds);
        $added = array_values(array_diff($requested, $current));
        $removed = array_values(array_diff($current, $requested));
        $sampleBefore = (int) $inspection->items()->sum('qty_check');

        if ($removed !== []) {
            $processIds = ModelProcess::query()
                ->whereIn('area_id', $removed)
                ->pluck('id');

            if ($processIds->isNotEmpty()) {
                $inspection->items()
                    ->whereIn('model_process_id', $processIds)
                    ->delete();
            }
        }

        if ($added !== []) {
            foreach (RqcSetup::processes((int) $inspection->model_id, $added) as $process) {
                $inspection->items()->firstOrCreate(
                    ['model_process_id' => $process->getKey()],
                    [
                        'ctq_type_id' => $process->ctq_type_id,
                        'qty_check' => $process->qty_check_default,
                        'qty_defect' => 0,
                        ...$this->mirrorItemDetails(null),
                    ],
                );
            }
        }

        $inspection->areas()->sync($requested);
        $inspection->load('items');
        $sampleAfter = (int) $inspection->items->sum('qty_check');
        $names = Area::query()
            ->whereIn('id', array_merge($added, $removed))
            ->pluck('name', 'id');

        return [
            'added' => collect($added)
                ->map(fn (int $id): string => $names[$id] ?? (string) $id)
                ->values()
                ->all(),
            'removed' => collect($removed)
                ->map(fn (int $id): string => $names[$id] ?? (string) $id)
                ->values()
                ->all(),
            'sample_before' => $sampleBefore,
            'sample_after' => $sampleAfter,
        ];
    }

    /**
     * @param  array<int|string, mixed>  $items
     * @return Collection<int|string, array<string, mixed>>
     */
    protected function submittedItems(array $items): Collection
    {
        return collect($items)
            ->filter(fn (mixed $item): bool => is_array($item) && filled($item['model_process_id'] ?? null))
            ->groupBy(fn (array $item): int => (int) $item['model_process_id'])
            ->map(fn (Collection $group): array => $group
                ->sortByDesc(fn (array $item): int => $this->submittedItemWeight($item))
                ->first())
            ->keyBy(fn (array $item): int => (int) $item['model_process_id']);
    }

    /**
     * Kalau form mengirim item ganda untuk proses yang sama (mis. sisa state
     * default ditambah item yang sudah diisi), pilih yang paling berisi.
     *
     * @param  array<string, mixed>  $item
     */
    protected function submittedItemWeight(array $item): int
    {
        $weight = 0;

        foreach ($item['defects'] ?? [] as $defect) {
            if (! is_array($defect)) {
                continue;
            }

            $weight += (int) ($defect['qty'] ?? 0);

            foreach (['action_plan', 'root_cause', 'corrective', 'stop_line_duration', 'photo', 'photo_action_plan'] as $key) {
                if (filled($defect[$key] ?? null)) {
                    $weight++;
                }
            }
        }

        foreach (['action_plan', 'root_cause', 'corrective', 'stop_line_duration', 'photo', 'photo_action_plan'] as $key) {
            if (filled($item[$key] ?? null)) {
                $weight++;
            }
        }

        return $weight;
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

    /**
     * @param  array<string, mixed>  $submitted
     * @return array<string, string|null>
     */
    protected function defectDetails(array $submitted, ?RqcItemDefect $existing = null): array
    {
        $details = [];

        foreach (['photo', 'action_plan', 'photo_action_plan', 'stop_line_duration', 'root_cause', 'corrective'] as $key) {
            $details[$key] = array_key_exists($key, $submitted)
                ? $this->stringOrNull($submitted[$key])
                : $existing?->{$key};
        }

        return $details;
    }

    /**
     * @param  array<string, string|null>  $details
     */
    protected function assertDefectDetails(string $defectName, array $details): void
    {
        if (blank($details['action_plan'] ?? null)) {
            throw ValidationException::withMessages([
                'items' => "Action plan defect {$defectName} wajib diisi.",
            ]);
        }

        if (blank($details['root_cause'] ?? null)) {
            throw ValidationException::withMessages([
                'items' => "Root cause defect {$defectName} wajib diisi.",
            ]);
        }
    }

    /**
     * Kolom detail item-level dipertahankan sebagai cermin defect pertama
     * supaya dashboard lama tetap punya data sampai perombakan F5.
     *
     * @param  array<string, string|null>|null  $details
     * @return array<string, string|null>
     */
    protected function mirrorItemDetails(?array $details): array
    {
        return [
            'photo' => $details['photo'] ?? null,
            'action_plan' => $details['action_plan'] ?? null,
            'photo_action_plan' => $details['photo_action_plan'] ?? null,
            'stop_line_duration' => $details['stop_line_duration'] ?? null,
            'root_cause' => $details['root_cause'] ?? null,
            'corrective' => $details['corrective'] ?? null,
        ];
    }

    protected function notifyAdmins(RqcInspection $inspection, User $actor, string $event): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        $admins = User::query()
            ->where('role', UserRole::Admin)
            ->where('is_active', true)
            ->when($actor->isAdmin(), fn ($q) => $q->whereKeyNot($actor->getKey()))
            ->get();

        if ($admins->isEmpty()) {
            return;
        }

        $isOverflow = $event === 'created' && $this->overflowWarning($inspection) !== null;

        Notification::send($admins, new RqcSubmittedNotification($inspection, $event, $isOverflow));
    }
}
