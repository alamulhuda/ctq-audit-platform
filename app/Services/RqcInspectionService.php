<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Cell;
use App\Models\ModelProcess;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\RqcItemDefect;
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
     * Koreksi sesi RQC. Admin boleh mengubah header sesi (kecuali model dan
     * area) beserta qty/catatan. Roving boleh mengoreksi sesinya sendiri:
     * checking time, cell, PO, dan item (qty defect, foto, tindakan).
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
            return DB::transaction(function () use ($inspection, $data, $actor, $isAdmin, $isOwner): RqcInspection {
                if ($isAdmin) {
                    $inspector = $this->resolveInspector($data, $actor, $inspection);
                    $this->updateHeader($inspection, $data, $inspector);
                } elseif ($isOwner) {
                    $this->updateRovingHeader($inspection, $data);
                }

                $this->updateItems($inspection, $data);

                activity('rqc')
                    ->performedOn($inspection)
                    ->causedBy($actor)
                    ->withProperties(['changes' => $inspection->getChanges()])
                    ->log($isAdmin ? 'Koreksi RQC' : 'Koreksi RQC oleh roving');

                return $inspection->load('items.defects');
            });
        } catch (UniqueConstraintViolationException) {
            $name = $inspection->user?->name ?? 'roving';

            throw ValidationException::withMessages([
                'inspected_date' => "Sesi ini sudah diinput untuk {$name} pada tanggal, waktu, cell, dan area yang sama.",
            ]);
        }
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

        if ((int) ($data['area_id'] ?? 0) !== (int) $inspection->area_id) {
            throw ValidationException::withMessages([
                'area_id' => 'Area tidak bisa diubah saat koreksi karena menentukan snapshot proses.',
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
            ->where('user_id', $inspector->getKey())
            ->whereDate('inspected_date', $inspectedDate)
            ->where('checking_time', $checkingTime)
            ->where('cell_id', $data['cell_id'] ?? null)
            ->where('area_id', $inspection->area_id)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'inspected_date' => "Sesi ini sudah diinput untuk {$inspector->name} pada tanggal, waktu, cell, dan area yang sama.",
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
     * Koreksi header oleh roving pemilik sesi: hanya checking time, cell, dan PO.
     * Tanggal, model, dan area tetap terkunci agar periode laporan dan
     * snapshot setup tidak berubah.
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
            ->where('user_id', $inspection->user_id)
            ->whereDate('inspected_date', $inspection->inspected_date)
            ->where('checking_time', $checkingTime)
            ->where('cell_id', $cellId)
            ->where('area_id', $inspection->area_id)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'checking_time' => 'Sesi lain dengan tanggal, waktu, cell, dan area yang sama sudah ada.',
            ]);
        }

        $inspection->fill([
            'checking_time' => $checkingTime,
            'cell_id' => $cellId,
            'purchase_order_id' => $purchaseOrder->getKey(),
        ])->save();
    }

    /**
     * Perbarui qty defect dan catatan pada item yang sudah tersimpan.
     * Snapshot `ctq_type_id`/`qty_check` tidak diubah. Defect baru boleh
     * ditambahkan selama masih berasal dari proses item tersebut, sehingga
     * proses yang semula "lolos" bisa dikoreksi menjadi defect.
     *
     * @param  array<string, mixed>  $data
     */
    protected function updateItems(RqcInspection $inspection, array $data): void
    {
        $submittedItems = $this->submittedItems($data['items'] ?? []);

        $items = $inspection->items()
            ->with(['defects.processDefect', 'process.defects'])
            ->get();

        foreach ($items as $item) {
            $submittedItem = $submittedItems->get((int) $item->model_process_id);

            if ($submittedItem === null) {
                continue;
            }

            $submittedDefects = $this->submittedDefects($submittedItem['defects'] ?? []);

            $allowedDefectIds = collect()
                ->merge($item->process?->defects->pluck('id') ?? [])
                ->merge($item->defects->pluck('process_defect_id'))
                ->map(fn (mixed $id): int => (int) $id)
                ->unique()
                ->values();

            foreach ($submittedDefects as $defectId => $submittedDefect) {
                if (! $allowedDefectIds->contains((int) $defectId)) {
                    throw ValidationException::withMessages([
                        'items' => "Defect bukan bagian dari proses {$item->process?->name}.",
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

            if ($qtyTotal > (int) $item->qty_check) {
                throw ValidationException::withMessages([
                    'items' => "Jumlah defect proses {$item->process?->name} ({$qtyTotal}) melebihi qty check ({$item->qty_check}).",
                ]);
            }

            $firstDetails = null;

            foreach ($allowedDefectIds as $defectId) {
                $submittedDefect = $submittedDefects->get($defectId, []);
                $qty = (int) ($submittedDefect['qty'] ?? 0);
                $existing = $item->defects->first(
                    fn ($defect): bool => (int) $defect->process_defect_id === $defectId,
                );

                if ($qty > 0) {
                    $details = $this->defectDetails($submittedDefect, $existing);
                    $processDefect = $item->process?->defects->firstWhere('id', $defectId)
                        ?? $existing?->processDefect;
                    $this->assertDefectDetails($processDefect?->name ?? 'defect', $details);

                    if ($existing) {
                        $existing->update(['qty' => $qty] + $details);
                    } else {
                        $item->defects()->create([
                            'process_defect_id' => $defectId,
                            'qty' => $qty,
                            ...$details,
                        ]);
                    }

                    $firstDetails ??= $details;
                } elseif ($existing) {
                    $existing->delete();
                }
            }

            $item->update($this->mirrorItemDetails($firstDetails));
            $item->recalculateQtyDefect();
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

        $areaId = (int) ($data['area_id'] ?? 0);

        if (! Area::query()->whereKey($areaId)->exists()) {
            throw ValidationException::withMessages([
                'area_id' => 'Area tidak ditemukan.',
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
        $processesById = $processes->keyBy(fn (ModelProcess $process): int => (int) $process->getKey());
        $unknownProcessIds = $submittedItems->keys()
            ->map(fn (mixed $id): int => (int) $id)
            ->diff($processesById->keys());

        if ($unknownProcessIds->isNotEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Proses tidak sesuai dengan model dan area sesi ini.',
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
                    $details = $this->defectDetails(
                        $submittedDefects->get($defect->getKey(), []),
                    );
                    $this->assertDefectDetails($defect->name, $details);

                    $defectsToCreate[$defect->getKey()] = ['qty' => $qty] + $details;
                }
            }

            if ($qtyTotal > $process->qty_check_default) {
                throw ValidationException::withMessages([
                    'items' => "Jumlah defect proses {$process->name} ({$qtyTotal}) melebihi qty check "
                        ."{$process->qty_check_default} pcs per proses.",
                ]);
            }

            $firstDetails = collect($defectsToCreate)->first();

            $item = $inspection->items()->create([
                'model_process_id' => $process->getKey(),
                'ctq_type_id' => $process->ctq_type_id,
                'qty_check' => $process->qty_check_default,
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
}
