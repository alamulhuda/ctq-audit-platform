<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Area;
use App\Models\Article;
use App\Models\Cell;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\User;
use App\Support\ArticleCode;
use App\Support\Rqc\RqcSpreadsheetParser;
use App\Support\RqcSetup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pratinjau dan impor sesi RQC dari file XLSX/XLS/CSV tanpa kolom foto.
 *
 * Aturan utama:
 * - Baris dengan kunci sesi sama (Roving + Tanggal + Checking Time + Cell)
 *   digabung menjadi satu sesi RQC.
 * - Sesi yang sudah ada di database dilewati (skip).
 * - PO yang belum terdaftar di master dibuat otomatis untuk model sesi.
 * - Semua penyimpanan sesi wajib lewat `RqcInspectionService::create`.
 */
class RqcImportService
{
    public function __construct(
        private readonly RqcSpreadsheetParser $parser,
        private readonly RqcInspectionService $inspectionService,
    ) {}

    /**
     * Pratinjau tanpa menulis apa pun ke database.
     *
     * @return array<string, mixed>
     */
    public function preview(string $path): array
    {
        $analysis = $this->analyze($path);

        $dates = collect($analysis['sessions'])
            ->merge($analysis['skipped_sessions'])
            ->pluck('inspected_date')
            ->filter()
            ->sort()
            ->values();

        return [
            'header' => $analysis['header'],
            'mapping' => $analysis['mapping'],
            'rows_read' => $analysis['rows_read'],
            'rows_ready' => $analysis['rows_ready'],
            'rows_skipped' => $analysis['rows_skipped'],
            'rows_failed' => $analysis['rows_failed'],
            'sessions_ready' => count($analysis['sessions']),
            'sessions_skipped' => count($analysis['skipped_sessions']),
            'sessions_failed' => $analysis['sessions_failed'],
            'processes' => $analysis['processes_count'],
            'defect_qty' => $analysis['defect_qty'],
            'new_pos' => $analysis['new_pos'],
            'dates' => $dates->isEmpty() ? null : [
                'from' => $dates->first(),
                'to' => $dates->last(),
            ],
            'sample' => array_slice(array_map(fn (array $session): array => [
                'inspected_date' => $session['inspected_date'],
                'checking_time_label' => RqcInspection::checkingTimeOptions()[$session['checking_time']] ?? $session['checking_time'],
                'cell' => $session['cell_name'],
                'model' => $session['model_name'],
                'areas' => $session['area_names'],
                'po_number' => $session['po_number'],
                'po_is_new' => $session['po_is_new'],
                'roving' => $session['roving_name'],
                'process_count' => $session['process_count'],
                'defect_qty' => $session['defect_qty'],
                'defects' => $session['defect_badges'],
            ], $analysis['sessions']), 0, 20),
            'warnings' => array_slice($analysis['warnings'], 0, 50),
            'failures' => array_slice($analysis['failures'], 0, 100),
        ];
    }

    /**
     * Jalankan impor ke database lewat RqcInspectionService.
     *
     * @return array<string, mixed>
     */
    public function import(string $path, string $fileName, User $actor): array
    {
        $analysis = $this->analyze($path);

        $sessionsCreated = 0;
        $sessionsSkipped = count($analysis['skipped_sessions']);
        $sessionsFailed = $analysis['sessions_failed'];
        $rowsImported = 0;
        $rowsSkipped = $analysis['rows_skipped'];
        $rowsFailed = $analysis['rows_failed'];
        $defectQty = 0;
        $posCreated = 0;
        $warnings = $analysis['warnings'];
        $failures = $analysis['failures'];

        foreach ($analysis['sessions'] as $session) {
            // Re-cek duplikat sesaat sebelum tulis (antisipasi paralel / data baru)
            $alreadyExists = RqcInspection::query()
                ->forSlot(
                    $session['user_id'],
                    $session['inspected_date'],
                    $session['checking_time'],
                    $session['cell_id'],
                )
                ->exists();

            if ($alreadyExists) {
                $sessionsSkipped++;
                $rowsSkipped += count($session['row_numbers']);

                continue;
            }

            try {
                [$inspection, $createdPo] = DB::transaction(function () use ($session, $actor): array {
                    [$purchaseOrder, $createdPo] = $this->resolveOrCreatePurchaseOrder($session);

                    $payload = [
                        'user_id' => $session['user_id'],
                        'inspected_date' => $session['inspected_date'],
                        'checking_time' => $session['checking_time'],
                        'cell_id' => $session['cell_id'],
                        'model_id' => $session['model_id'],
                        'purchase_order_id' => $purchaseOrder->getKey(),
                        'area_ids' => $session['area_ids'],
                        'note' => $session['note'],
                        'items' => $session['items'],
                    ];

                    $inspection = $this->inspectionService->create($payload, $actor);

                    return [$inspection, $createdPo];
                });

                $sessionsCreated++;
                $rowsImported += count($session['row_numbers']);
                $defectQty += $session['defect_qty'];

                if ($createdPo) {
                    $posCreated++;
                }

                $overflow = $this->inspectionService->overflowWarning($inspection);

                if ($overflow !== null) {
                    $warnings[] = [
                        'row' => $session['row_numbers'][0],
                        'reason' => $overflow,
                    ];
                }
            } catch (ValidationException $exception) {
                $sessionsFailed++;
                $rowsFailed += count($session['row_numbers']);
                $message = collect($exception->errors())->flatten()->first() ?? $exception->getMessage();

                $failures[] = [
                    'row' => $session['row_numbers'][0],
                    'reason' => (string) $message,
                ];
            }
        }

        return [
            'file_name' => $fileName,
            'rows_read' => $analysis['rows_read'],
            'rows_imported' => $rowsImported,
            'rows_skipped' => $rowsSkipped,
            'rows_failed' => $rowsFailed,
            'sessions_created' => $sessionsCreated,
            'sessions_skipped' => $sessionsSkipped,
            'sessions_failed' => $sessionsFailed,
            'pos_created' => $posCreated,
            'defect_qty' => $defectQty,
            'warnings' => array_slice($warnings, 0, 50),
            'failures' => array_slice($failures, 0, 100),
        ];
    }

    /**
     * @return array{
     *     header: array<int, string>,
     *     mapping: array<string, int>,
     *     rows_read: int,
     *     rows_ready: int,
     *     rows_skipped: int,
     *     rows_failed: int,
     *     sessions: array<int, array<string, mixed>>,
     *     skipped_sessions: array<int, array<string, mixed>>,
     *     sessions_failed: int,
     *     processes_count: int,
     *     defect_qty: int,
     *     new_pos: array<int, string>,
     *     warnings: array<int, array{row: int, reason: string}>,
     *     failures: array<int, array{row: int, reason: string}>,
     * }
     */
    private function analyze(string $path): array
    {
        $parsed = $this->parser->parse($path);
        $lookups = $this->loadLookups();

        $failures = [];
        $warnings = [];
        $grouped = [];
        $rowsFailed = 0;

        foreach ($parsed['rows'] as $entry) {
            $rowNumber = $entry['row_number'];
            $raw = $entry['data'];

            $date = $this->parser->parseDate($raw['inspected_date'] ?? '');

            if ($date === null) {
                $failures[] = ['row' => $rowNumber, 'reason' => 'Tanggal tidak valid: "'.($raw['inspected_date'] ?? '').'".'];
                $rowsFailed++;

                continue;
            }

            $checkingTime = $this->parser->parseCheckingTime($raw['checking_time'] ?? '');

            if ($checkingTime === null) {
                $failures[] = ['row' => $rowNumber, 'reason' => 'Checking Time harus Pagi atau Sore (terbaca: "'.($raw['checking_time'] ?? '').'").'];
                $rowsFailed++;

                continue;
            }

            $cellKey = $this->normalizeCellKey($raw['cell'] ?? '');
            /** @var Cell|null $cell */
            $cell = $lookups['cells'][$cellKey] ?? null;

            if (! $cell) {
                $failures[] = ['row' => $rowNumber, 'reason' => 'Cell tidak ditemukan di master: "'.($raw['cell'] ?? '').'".'];
                $rowsFailed++;

                continue;
            }

            $modelKey = $this->normalizeKey($raw['model'] ?? '');
            /** @var ProductionModel|null $model */
            $model = $lookups['models'][$modelKey] ?? null;

            if (! $model) {
                $failures[] = ['row' => $rowNumber, 'reason' => 'Model tidak ditemukan di master: "'.($raw['model'] ?? '').'".'];
                $rowsFailed++;

                continue;
            }

            if (! $model->is_active) {
                $failures[] = ['row' => $rowNumber, 'reason' => "Model {$model->name} sedang nonaktif."];
                $rowsFailed++;

                continue;
            }

            $rovingInput = trim($raw['roving'] ?? '');
            /** @var User|null $roving */
            $roving = $this->findRoving($rovingInput, $lookups);

            if (! $roving) {
                $failures[] = ['row' => $rowNumber, 'reason' => 'Roving tidak ditemukan atau nonaktif: "'.$rovingInput.'".'];
                $rowsFailed++;

                continue;
            }

            $assignedModelIds = $lookups['roving_models'][$roving->getKey()] ?? [];

            if (! in_array((int) $model->getKey(), $assignedModelIds, true)) {
                $failures[] = ['row' => $rowNumber, 'reason' => "Model {$model->name} belum ditugaskan ke roving {$roving->name}."];
                $rowsFailed++;

                continue;
            }

            $poNumber = trim($raw['po_number'] ?? '');

            if ($poNumber === '') {
                $failures[] = ['row' => $rowNumber, 'reason' => 'Nomor PO wajib diisi.'];
                $rowsFailed++;

                continue;
            }

            $qtyOrderRaw = trim($raw['qty_order'] ?? '');
            $qtyOrder = null;

            if ($qtyOrderRaw !== '') {
                $parsedQtyOrder = $this->parser->parseNonNegativeInt($qtyOrderRaw);

                if ($parsedQtyOrder === null) {
                    $failures[] = ['row' => $rowNumber, 'reason' => 'Qty order harus berupa angka bulat non-negatif.'];
                    $rowsFailed++;

                    continue;
                }

                $qtyOrder = $parsedQtyOrder > 0 ? $parsedQtyOrder : null;
            }

            $processName = trim($raw['process'] ?? '');

            if ($processName === '') {
                $failures[] = ['row' => $rowNumber, 'reason' => 'Nama proses wajib diisi.'];
                $rowsFailed++;

                continue;
            }

            $areaInput = trim($raw['area'] ?? '');
            $process = $this->findProcess(
                (int) $model->getKey(),
                $processName,
                $areaInput,
                $lookups,
            );

            if ($process === null) {
                $failures[] = [
                    'row' => $rowNumber,
                    'reason' => "Proses aktif \"{$processName}\" tidak ditemukan pada setup CTQ model {$model->name}.",
                ];
                $rowsFailed++;

                continue;
            }

            if ($process === 'ambiguous') {
                $failures[] = [
                    'row' => $rowNumber,
                    'reason' => "Proses \"{$processName}\" ada di lebih dari satu area pada model {$model->name}. Isi kolom Area untuk memperjelas.",
                ];
                $rowsFailed++;

                continue;
            }

            $defectQty = $this->parser->parseNonNegativeInt($raw['defect_qty'] ?? '');

            if ($defectQty === null) {
                $failures[] = ['row' => $rowNumber, 'reason' => 'Qty defect harus berupa angka bulat >= 0 (terbaca: "'.($raw['defect_qty'] ?? '').'").'];
                $rowsFailed++;

                continue;
            }

            $defectId = null;
            $defectLabel = null;
            $rootCause = trim($raw['root_cause'] ?? '');
            $actionPlan = trim($raw['action_plan'] ?? '');
            $stopLineDuration = trim($raw['stop_line_duration'] ?? '');
            $corrective = trim($raw['corrective'] ?? '');

            if ($defectQty > 0) {
                $defectName = trim($raw['defect_name'] ?? '');

                if ($defectName === '') {
                    $failures[] = ['row' => $rowNumber, 'reason' => 'Nama defect wajib diisi saat Qty defect > 0.'];
                    $rowsFailed++;

                    continue;
                }

                $defectModel = $this->findDefect($process, $defectName);

                if (! $defectModel) {
                    $failures[] = [
                        'row' => $rowNumber,
                        'reason' => "Defect aktif \"{$defectName}\" tidak terdaftar pada proses {$process->name}.",
                    ];
                    $rowsFailed++;

                    continue;
                }

                if ($rootCause === '') {
                    $failures[] = ['row' => $rowNumber, 'reason' => "Root cause wajib diisi untuk defect {$defectModel->name} (qty {$defectQty})."];
                    $rowsFailed++;

                    continue;
                }

                if ($actionPlan === '') {
                    $failures[] = ['row' => $rowNumber, 'reason' => "Action plan wajib diisi untuk defect {$defectModel->name} (qty {$defectQty})."];
                    $rowsFailed++;

                    continue;
                }

                $defectId = (int) $defectModel->getKey();
                $defectLabel = $defectModel->name;
            }

            $slotKey = $roving->getKey().'|'.$date.'|'.$checkingTime.'|'.$cell->getKey();

            $grouped[$slotKey] ??= [
                'user_id' => (int) $roving->getKey(),
                'roving_name' => $roving->name,
                'inspected_date' => $date,
                'checking_time' => $checkingTime,
                'cell_id' => (int) $cell->getKey(),
                'cell_name' => $cell->name,
                'model_id' => (int) $model->getKey(),
                'model_name' => $model->name,
                'po_number' => $poNumber,
                'article' => trim($raw['article'] ?? '') ?: null,
                'qty_order' => $qtyOrder,
                'note' => trim($raw['note'] ?? '') ?: null,
                'rows' => [],
            ];

            $grouped[$slotKey]['rows'][] = [
                'row_number' => $rowNumber,
                'model_id' => (int) $model->getKey(),
                'model_name' => $model->name,
                'po_number' => $poNumber,
                'article' => trim($raw['article'] ?? '') ?: null,
                'qty_order' => $qtyOrder,
                'note' => trim($raw['note'] ?? '') ?: null,
                'process' => $process,
                'defect_id' => $defectId,
                'defect_name' => $defectLabel,
                'defect_qty' => $defectQty,
                'root_cause' => $rootCause,
                'action_plan' => $actionPlan,
                'stop_line_duration' => $stopLineDuration !== '' ? $stopLineDuration : null,
                'corrective' => $corrective !== '' ? $corrective : null,
            ];
        }

        $sessions = [];
        $skippedSessions = [];
        $sessionsFailed = 0;
        $rowsReady = 0;
        $rowsSkipped = 0;
        $processesCount = 0;
        $totalDefectQty = 0;
        $newPos = [];

        foreach ($grouped as $group) {
            $rowNumbers = array_column($group['rows'], 'row_number');
            $firstRow = $rowNumbers[0];

            // Cek konsistensi model dan PO dalam satu sesi
            $distinctModels = array_values(array_unique(array_column($group['rows'], 'model_id')));

            if (count($distinctModels) > 1) {
                $failures[] = [
                    'row' => $firstRow,
                    'reason' => "Sesi {$group['inspected_date']} ({$group['cell_name']}, {$group['roving_name']}) memiliki lebih dari satu model berbeda.",
                ];
                $sessionsFailed++;
                $rowsFailed += count($rowNumbers);

                continue;
            }

            $distinctPos = array_values(array_unique(array_column($group['rows'], 'po_number')));

            if (count($distinctPos) > 1) {
                $failures[] = [
                    'row' => $firstRow,
                    'reason' => "Sesi {$group['inspected_date']} ({$group['cell_name']}, {$group['roving_name']}) memiliki lebih dari satu nomor PO: ".implode(', ', $distinctPos).'.',
                ];
                $sessionsFailed++;
                $rowsFailed += count($rowNumbers);

                continue;
            }

            // Cek apakah sesi sudah ada di database -> SKIP
            $existingSession = RqcInspection::query()
                ->forSlot(
                    $group['user_id'],
                    $group['inspected_date'],
                    $group['checking_time'],
                    $group['cell_id'],
                )
                ->exists();

            if ($existingSession) {
                $skippedSessions[] = [
                    'inspected_date' => $group['inspected_date'],
                    'checking_time' => $group['checking_time'],
                    'cell_name' => $group['cell_name'],
                    'roving_name' => $group['roving_name'],
                    'row_count' => count($rowNumbers),
                ];
                $rowsSkipped += count($rowNumbers);

                continue;
            }

            // Validasi PO: bila sudah ada harus cocok dengan model sesi; bila belum ada akan dibuat otomatis
            $poKey = $this->normalizeKey($group['po_number']);
            /** @var PurchaseOrder|null $existingPo */
            $existingPo = $lookups['pos'][$poKey] ?? null;
            $poIsNew = false;

            if ($existingPo !== null) {
                if ((int) $existingPo->model_id !== $group['model_id']) {
                    $failures[] = [
                        'row' => $firstRow,
                        'reason' => "PO {$group['po_number']} sudah terdaftar untuk model lain ({$existingPo->model?->name}), bukan {$group['model_name']}.",
                    ];
                    $sessionsFailed++;
                    $rowsFailed += count($rowNumbers);

                    continue;
                }
            } else {
                $poIsNew = true;
                $newPos[$group['po_number']] = $group['po_number'];
            }

            // Gabungkan proses & defect
            $areaIds = [];
            $itemsPayload = [];
            $writtenProcessIds = [];
            $processObjects = [];
            $defectBadges = [];
            $sessionDefectQty = 0;

            foreach ($group['rows'] as $row) {
                /** @var ModelProcess $process */
                $process = $row['process'];
                $pid = (int) $process->getKey();
                $areaIds[(int) $process->area_id] = (int) $process->area_id;
                $writtenProcessIds[$pid] = $pid;
                $processObjects[$pid] = $process;

                $itemsPayload[$pid] ??= [
                    'model_process_id' => $pid,
                    'defects' => [],
                ];

                if ($row['defect_id'] !== null && $row['defect_qty'] > 0) {
                    $did = (int) $row['defect_id'];

                    if (isset($itemsPayload[$pid]['defects'][$did])) {
                        $itemsPayload[$pid]['defects'][$did]['qty'] += $row['defect_qty'];
                    } else {
                        $itemsPayload[$pid]['defects'][$did] = [
                            'process_defect_id' => $did,
                            'qty' => $row['defect_qty'],
                            'root_cause' => $row['root_cause'],
                            'action_plan' => $row['action_plan'],
                            'stop_line_duration' => $row['stop_line_duration'],
                            'corrective' => $row['corrective'],
                        ];
                    }

                    $badgeKey = $process->name.' — '.$row['defect_name'];
                    $defectBadges[$badgeKey] = ($defectBadges[$badgeKey] ?? 0) + $row['defect_qty'];
                    $sessionDefectQty += $row['defect_qty'];
                }
            }

            // Validasi total defect per proses <= qty_check_default
            $processOverflow = null;

            foreach ($itemsPayload as $pid => $itemData) {
                $process = $processObjects[$pid];
                $qtyTotal = array_sum(array_column($itemData['defects'], 'qty'));
                $qtyCheck = (int) $process->qty_check_default;

                if ($qtyTotal > $qtyCheck) {
                    $processOverflow = "Jumlah defect proses {$process->name} ({$qtyTotal}) melebihi qty check ({$qtyCheck} pcs).";
                    break;
                }
            }

            if ($processOverflow !== null) {
                $failures[] = ['row' => $firstRow, 'reason' => $processOverflow];
                $sessionsFailed++;
                $rowsFailed += count($rowNumbers);

                continue;
            }

            $areaIdList = array_values($areaIds);
            $activeAreaProcesses = RqcSetup::processes($group['model_id'], $areaIdList);
            $missingProcesses = $activeAreaProcesses
                ->reject(fn (ModelProcess $p): bool => isset($writtenProcessIds[(int) $p->getKey()]))
                ->pluck('name')
                ->all();

            if ($missingProcesses !== []) {
                $warnings[] = [
                    'row' => $firstRow,
                    'reason' => "Sesi {$group['inspected_date']} ({$group['cell_name']}, {$group['roving_name']}): proses aktif berikut belum tertulis di file dan akan otomatis dicatat dengan qty defect 0: ".implode(', ', $missingProcesses).'.',
                ];
            }

            $areaNames = array_values(array_filter(array_map(
                fn (int $areaId): ?string => $lookups['areas_by_id'][$areaId] ?? null,
                $areaIdList,
            )));

            // Ambil note / article / qty_order pertama yang terisi di sesi
            $article = collect($group['rows'])->pluck('article')->first(fn ($v): bool => filled($v));
            $qtyOrder = collect($group['rows'])->pluck('qty_order')->first(fn ($v): bool => $v !== null);
            $note = collect($group['rows'])->pluck('note')->first(fn ($v): bool => filled($v));

            $sessions[] = [
                'user_id' => $group['user_id'],
                'roving_name' => $group['roving_name'],
                'inspected_date' => $group['inspected_date'],
                'checking_time' => $group['checking_time'],
                'cell_id' => $group['cell_id'],
                'cell_name' => $group['cell_name'],
                'model_id' => $group['model_id'],
                'model_name' => $group['model_name'],
                'area_ids' => $areaIdList,
                'area_names' => $areaNames,
                'po_number' => $group['po_number'],
                'po_is_new' => $poIsNew,
                'article' => $article,
                'qty_order' => $qtyOrder,
                'note' => $note,
                'items' => array_values(array_map(fn (array $item): array => [
                    'model_process_id' => $item['model_process_id'],
                    'defects' => array_values($item['defects']),
                ], $itemsPayload)),
                'process_count' => $activeAreaProcesses->count(),
                'defect_qty' => $sessionDefectQty,
                'defect_badges' => array_map(
                    fn (string $label, int $qty): array => ['label' => $label, 'qty' => $qty],
                    array_keys($defectBadges),
                    array_values($defectBadges),
                ),
                'row_numbers' => $rowNumbers,
            ];

            $rowsReady += count($rowNumbers);
            $processesCount += $activeAreaProcesses->count();
            $totalDefectQty += $sessionDefectQty;
        }

        return [
            'header' => $parsed['header'],
            'mapping' => $parsed['mapping'],
            'rows_read' => count($parsed['rows']),
            'rows_ready' => $rowsReady,
            'rows_skipped' => $rowsSkipped,
            'rows_failed' => $rowsFailed,
            'sessions' => $sessions,
            'skipped_sessions' => $skippedSessions,
            'sessions_failed' => $sessionsFailed,
            'processes_count' => $processesCount,
            'defect_qty' => $totalDefectQty,
            'new_pos' => array_values($newPos),
            'warnings' => $warnings,
            'failures' => $failures,
        ];
    }

    /**
     * @param  array<string, mixed>  $session
     * @return array{0: PurchaseOrder, 1: bool}
     */
    private function resolveOrCreatePurchaseOrder(array $session): array
    {
        $existing = PurchaseOrder::query()
            ->where('po_number', $session['po_number'])
            ->first();

        if ($existing !== null) {
            if ((int) $existing->model_id !== (int) $session['model_id']) {
                throw ValidationException::withMessages([
                    'purchase_order_id' => "PO {$session['po_number']} sudah terdaftar untuk model lain.",
                ]);
            }

            return [$existing, false];
        }

        $articleCode = ArticleCode::normalize($session['article']);
        $articleId = $articleCode !== null
            ? Article::query()->where('code', $articleCode)->value('id')
            : null;

        $po = PurchaseOrder::query()->create([
            'po_number' => $session['po_number'],
            'model_id' => $session['model_id'],
            'article_id' => $articleId,
            'article' => $articleCode ?? $session['article'],
            'qty_order' => $session['qty_order'],
        ]);

        return [$po, true];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadLookups(): array
    {
        $cells = [];

        foreach (Cell::query()->get() as $cell) {
            $cells[$this->normalizeCellKey($cell->name)] = $cell;
        }

        $models = [];

        foreach (ProductionModel::query()->get() as $model) {
            $models[$this->normalizeKey($model->name)] = $model;
        }

        $areasById = Area::query()->pluck('name', 'id')->all();
        $areasByName = [];

        foreach ($areasById as $id => $name) {
            $areasByName[$this->normalizeKey($name)] = (int) $id;
        }

        $rovingsByNik = [];
        $rovingsByName = [];
        $rovingModels = [];

        $rovings = User::query()
            ->where('role', UserRole::Roving)
            ->where('is_active', true)
            ->with('models:id')
            ->get();

        foreach ($rovings as $roving) {
            if (filled($roving->nik)) {
                $rovingsByNik[$this->normalizeKey((string) $roving->nik)] = $roving;
            }

            $rovingsByName[$this->normalizeKey($roving->name)] = $roving;
            $rovingModels[$roving->getKey()] = $roving->models->pluck('id')->map(fn ($id): int => (int) $id)->all();
        }

        $processesByModel = [];

        $processes = ModelProcess::query()
            ->where('is_active', true)
            ->with(['defects' => fn ($q) => $q->where('is_active', true)])
            ->get();

        foreach ($processes as $process) {
            $mid = (int) $process->model_id;
            $pKey = $this->normalizeKey($process->name);
            $processesByModel[$mid][$pKey][] = $process;
        }

        $pos = [];

        foreach (PurchaseOrder::query()->with('model:id,name')->get() as $po) {
            $pos[$this->normalizeKey($po->po_number)] = $po;
        }

        return [
            'cells' => $cells,
            'models' => $models,
            'areas_by_id' => $areasById,
            'areas_by_name' => $areasByName,
            'rovings_by_nik' => $rovingsByNik,
            'rovings_by_name' => $rovingsByName,
            'roving_models' => $rovingModels,
            'processes_by_model' => $processesByModel,
            'pos' => $pos,
        ];
    }

    /**
     * @param  array<string, mixed>  $lookups
     */
    private function findRoving(string $input, array $lookups): ?User
    {
        if ($input === '') {
            return null;
        }

        $key = $this->normalizeKey($input);

        return $lookups['rovings_by_nik'][$key]
            ?? $lookups['rovings_by_name'][$key]
            ?? null;
    }

    /**
     * @param  array<string, mixed>  $lookups
     */
    private function findProcess(int $modelId, string $processName, string $areaInput, array $lookups): ModelProcess|string|null
    {
        $candidates = $lookups['processes_by_model'][$modelId][$this->normalizeKey($processName)] ?? [];

        if ($candidates === []) {
            return null;
        }

        // Jika kolom Area diisi satu area (bukan daftar koma dari ekspor multi-area), cocokkan dulu
        if ($areaInput !== '' && ! str_contains($areaInput, ',')) {
            $areaId = $lookups['areas_by_name'][$this->normalizeKey($areaInput)] ?? null;

            if ($areaId !== null) {
                $matched = array_values(array_filter(
                    $candidates,
                    fn (ModelProcess $p): bool => (int) $p->area_id === $areaId,
                ));

                if (count($matched) === 1) {
                    return $matched[0];
                }

                if ($matched === []) {
                    return null;
                }
            }
        }

        if (count($candidates) === 1) {
            return $candidates[0];
        }

        return 'ambiguous';
    }

    private function findDefect(ModelProcess $process, string $defectName): ?ProcessDefect
    {
        $target = $this->normalizeKey($defectName);

        /** @var Collection<int, ProcessDefect> $defects */
        $defects = $process->defects;

        return $defects->first(
            fn ($defect): bool => $this->normalizeKey($defect->name) === $target,
        );
    }

    private function normalizeKey(string $value): string
    {
        $clean = mb_strtolower(trim($value));

        return preg_replace('/\s+/u', ' ', $clean) ?? $clean;
    }

    private function normalizeCellKey(string $value): string
    {
        $clean = mb_strtolower(trim($value));

        return preg_replace('/[\s\-_]+/u', '', $clean) ?? $clean;
    }
}
