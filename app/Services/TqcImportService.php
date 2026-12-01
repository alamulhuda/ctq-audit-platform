<?php

namespace App\Services;

use App\Models\Cell;
use App\Models\Model as ProductionModel;
use App\Models\PurchaseOrder;
use App\Models\Setting;
use App\Models\TqcDailyCheck;
use App\Models\TqcDefect;
use App\Models\TqcImport;
use App\Models\TqcInspection;
use App\Models\User;
use App\Support\FactoryName;
use App\Support\Tqc\TqcCsvParser;
use App\Support\Tqc\TqcParseException;
use App\Support\Tqc\TqcParseResult;
use App\Support\Tqc\TqcSpreadsheetReader;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Impor TQC dari CSV/XLSX ERP: pratinjau, upsert idempoten, dan hari produksi.
 *
 * Kunci idempoten mengikuti keputusan 0001: satu baris pemeriksaan per
 * tanggal + jam mulai + cell + PO + seq; defect unik per nama defect (TQC
 * tidak memakai tipe CTQ). Duplikat persis diabaikan, qty yang berbeda
 * dijumlahkan.
 */
final class TqcImportService
{
    private const FAILURE_LIMIT = 100;

    public function __construct(
        private readonly TqcCsvParser $parser,
        private readonly TqcSpreadsheetReader $spreadsheet,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(string $path): array
    {
        $parsed = $this->parseFile($path);
        $groups = $this->groupRows($parsed->rows);
        $resolved = $this->resolveMasters($groups, persist: false);

        return $this->report($parsed, $resolved);
    }

    public function import(string $path, string $fileName, User $user): TqcImport
    {
        $parsed = $this->parseFile($path);
        $groups = $this->groupRows($parsed->rows);

        $import = DB::transaction(function () use ($parsed, $groups, $fileName, $user): TqcImport {
            $resolved = $this->resolveMasters($groups, persist: true);

            $record = TqcImport::query()->create([
                'user_id' => $user->getKey(),
                'file_name' => $fileName,
                'status' => TqcImport::STATUS_COMPLETED,
                'rows_read' => $parsed->rowsRead,
                'header' => $parsed->hasHeader() ? $parsed->header : null,
                'mapping' => $parsed->mapping,
            ]);

            [$created, $defectQty] = $this->persistGroups($record, $resolved['groups']);
            $this->syncDailyChecks($resolved['groups']);

            $failures = array_slice(
                array_merge($parsed->failures, $resolved['failures']),
                0,
                self::FAILURE_LIMIT,
            );

            $skipped = $parsed->rowsSkipped + $resolved['skipped'];
            $failed = count($parsed->failures) + count($resolved['failures']);
            $imported = max(0, $parsed->rowsRead - $skipped - $failed);

            $record->update([
                'rows_imported' => $imported,
                'rows_created' => $created,
                'rows_skipped' => $skipped,
                'rows_failed' => $failed,
                'defect_qty' => $defectQty,
                'failed_rows' => $failures === [] ? null : $failures,
                'imported_at' => now(),
            ]);

            return $record;
        });

        activity('tqc')
            ->causedBy($user)
            ->withProperties([
                'file' => $fileName,
                'rows_read' => $import->rows_read,
                'rows_imported' => $import->rows_imported,
                'rows_failed' => $import->rows_failed,
            ])
            ->log('Impor TQC');

        return $import->refresh();
    }

    /**
     * Kelompokkan baris CSV menjadi satu pemeriksaan TQC + daftar defect.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    private function groupRows(array $rows): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $key = implode('|', [
                $row['date'],
                $row['time_start'],
                mb_strtolower($row['cell']),
                $row['po_number'],
                $row['seq'],
            ]);

            $groups[$key] ??= [
                'inspected_date' => $row['date'],
                'time_start' => $row['time_start'],
                'cell' => $row['cell'],
                'factory' => $row['factory'],
                'po_number' => $row['po_number'],
                'pwi_no' => $row['pwi_no'],
                'article' => $row['article'],
                'destination' => $row['destination'],
                'model' => $row['model'],
                'seq' => $row['seq'],
                'category' => $row['category'],
                'row' => $row['row'],
                'defects' => [],
            ];

            $defectKey = mb_strtolower($row['defect_name']);

            $groups[$key]['defects'][$defectKey] ??= [
                'defect_name' => $row['defect_name'],
                'defect_code' => $row['defect_code'],
                'qtys' => [],
            ];

            // Duplikat persis (qty sama) diabaikan; qty berbeda dijumlahkan.
            $groups[$key]['defects'][$defectKey]['qtys'][$row['qty']] = true;

            foreach (['pwi_no', 'article', 'destination', 'model', 'category'] as $field) {
                if (($groups[$key][$field] ?? null) === null && ($row[$field] ?? null) !== null) {
                    $groups[$key][$field] = $row[$field];
                }
            }
        }

        return $groups;
    }

    /**
     * @param  array<string, array<string, mixed>>  $groups
     * @return array{groups: array<string, array<string, mixed>>, failures: array<int, array{row: int, reason: string}>, skipped: int, created: array<string, int>}
     */
    private function resolveMasters(array $groups, bool $persist): array
    {
        $cells = [];
        $factoryNames = [];

        foreach (Cell::query()->get(['id', 'name', 'factory']) as $record) {
            $cells[FactoryName::cellKey($record->name)] ??= $record;
            $factoryNames[FactoryName::key($record->factory)][] = (string) $record->factory;
        }

        $factoryDisplays = [];

        foreach ($factoryNames as $factoryKey => $names) {
            $factoryDisplays[$factoryKey] = FactoryName::preferred($names);
        }

        $models = $this->caseInsensitiveMap(ProductionModel::query()->get(['id', 'name']), 'name');
        $orders = PurchaseOrder::query()
            ->get(['id', 'po_number', 'model_id', 'article', 'destination', 'pwi_no'])
            ->keyBy(fn (PurchaseOrder $order): string => mb_strtoupper((string) $order->po_number));

        // Kumpulan unik supaya pratinjau tidak menghitung master baru per baris.
        $newCells = [];
        $newModels = [];
        $newOrders = [];
        $failures = [];
        $skipped = 0;
        $resolved = [];

        foreach ($groups as $key => $group) {
            $cellKey = FactoryName::cellKey($group['cell']);
            $cell = $cells[$cellKey] ?? null;

            if ($cell === null) {
                $newCells[$cellKey] = true;

                if ($persist) {
                    // Samakan penulisan pabrik dengan data lama: "F1" dan
                    // "Factory 1" dianggap satu pabrik.
                    $factoryKey = FactoryName::key($group['factory']);
                    $factory = $factoryDisplays[$factoryKey] ?? trim((string) ($group['factory'] ?? ''));

                    $cell = Cell::query()->create([
                        'name' => trim((string) $group['cell']),
                        'factory' => $factory,
                    ]);
                    $cells[$cellKey] = $cell;
                    $factoryDisplays[$factoryKey] ??= $factory;
                }
            }

            $order = $orders[$group['po_number']] ?? null;

            if ($order === null) {
                $modelId = $this->resolveModelId($group['model'] ?? null, $models, $persist, $newModels);

                if ($modelId === null) {
                    $failures[] = [
                        'row' => $group['row'],
                        'reason' => 'PO '.$group['po_number'].' belum ada dan model tidak dikenali dari file.',
                    ];
                    $skipped++;

                    continue;
                }

                $newOrders[$group['po_number']] = true;

                if ($persist) {
                    $order = PurchaseOrder::query()->create([
                        'po_number' => $group['po_number'],
                        'pwi_no' => $group['pwi_no'],
                        'model_id' => $modelId,
                        'article' => $group['article'] ?? '',
                        'qty_order' => 0,
                        'destination' => $group['destination'],
                    ]);
                    $orders[mb_strtoupper($order->po_number)] = $order;
                }
            } elseif ($persist) {
                $this->fillEmptyOrderFields($order, $group);
            }

            if (! $persist) {
                $resolved[$key] = $group + [
                    'cell_id' => $cell?->getKey(),
                    'purchase_order_id' => $order?->getKey(),
                ];

                continue;
            }

            $resolved[$key] = $group + [
                'cell_id' => $cell->getKey(),
                'purchase_order_id' => $order->getKey(),
            ];
        }

        return [
            'groups' => $resolved,
            'failures' => $failures,
            'skipped' => $skipped,
            'created' => [
                'cells' => count($newCells),
                'models' => count($newModels),
                'orders' => count($newOrders),
            ],
        ];
    }

    /**
     * @param  array<string, ProductionModel>  $models
     * @param  array<string, bool>  $newModels
     */
    private function resolveModelId(?string $name, array &$models, bool $persist, array &$newModels): ?int
    {
        if ($name === null || trim($name) === '') {
            return null;
        }

        $key = mb_strtolower(trim($name));

        if (isset($models[$key])) {
            return (int) $models[$key]->getKey();
        }

        $newModels[$key] = true;

        if (! $persist) {
            return -1;
        }

        $model = ProductionModel::query()->create(['name' => $name]);
        $models[$key] = $model;

        return (int) $model->getKey();
    }

    /**
     * @param  array<string, mixed>  $group
     */
    private function fillEmptyOrderFields(PurchaseOrder $order, array $group): void
    {
        $changes = [];

        foreach (['pwi_no' => 'pwi_no', 'article' => 'article', 'destination' => 'destination'] as $column => $field) {
            if (blank($order->{$column}) && filled($group[$field] ?? null)) {
                $changes[$column] = $group[$field];
            }
        }

        if ($changes !== []) {
            $order->update($changes);
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $groups
     * @return array{0: int, 1: int} pemeriksaan baru, total qty defect
     */
    private function persistGroups(TqcImport $import, array $groups): array
    {
        $createdRows = 0;
        $defectQty = 0;

        $byDate = [];

        foreach ($groups as $group) {
            $byDate[$group['inspected_date']][] = $group;
        }

        foreach ($byDate as $date => $dateGroups) {
            $existing = TqcInspection::query()
                ->where('inspected_date', $date)
                ->get()
                ->keyBy(fn (TqcInspection $inspection): string => $this->inspectionKey($inspection));

            $defects = TqcDefect::query()
                ->whereIn('tqc_inspection_id', $existing->pluck('id'))
                ->get()
                ->keyBy(fn (TqcDefect $defect): string => $defect->tqc_inspection_id.'|'.
                    mb_strtolower((string) $defect->defect_name));

            $newInspections = [];

            foreach ($dateGroups as $group) {
                $key = $this->groupInspectionKey($group);

                if ($existing->has($key)) {
                    continue;
                }

                $newInspections[] = [
                    'tqc_import_id' => $import->getKey(),
                    'inspected_date' => $group['inspected_date'],
                    'time_start' => $group['time_start'],
                    'cell_id' => $group['cell_id'],
                    'purchase_order_id' => $group['purchase_order_id'],
                    'seq' => $group['seq'],
                    'category' => $group['category'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            foreach (array_chunk($newInspections, 500) as $chunk) {
                TqcInspection::query()->insert($chunk);
            }

            $createdRows += count($newInspections);

            if ($newInspections !== []) {
                $existing = TqcInspection::query()
                    ->where('inspected_date', $date)
                    ->get()
                    ->keyBy(fn (TqcInspection $inspection): string => $this->inspectionKey($inspection));
            }

            $newDefects = [];

            foreach ($dateGroups as $group) {
                $inspection = $existing->get($this->groupInspectionKey($group));

                if ($inspection === null) {
                    continue;
                }

                foreach ($group['defects'] as $defectKey => $defect) {
                    $qty = array_sum(array_keys($defect['qtys']));
                    $defectQty += $qty;
                    $lookup = $inspection->getKey().'|'.$defectKey;

                    /** @var TqcDefect|null $stored */
                    $stored = $defects->get($lookup);

                    if ($stored === null) {
                        $newDefects[] = [
                            'tqc_inspection_id' => $inspection->getKey(),
                            'defect_name' => $defect['defect_name'],
                            'defect_code' => $defect['defect_code'],
                            'qty' => $qty,
                            'origin' => TqcDefect::ORIGIN_IMPORT,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];

                        continue;
                    }

                    if ((int) $stored->qty !== $qty) {
                        TqcDefect::query()
                            ->whereKey($stored->getKey())
                            ->update(['qty' => (int) $stored->qty + $qty, 'updated_at' => now()]);
                    }
                }
            }

            foreach (array_chunk($newDefects, 500) as $chunk) {
                TqcDefect::query()->insert($chunk);
            }
        }

        return [$createdRows, $defectQty];
    }

    /**
     * Hari produksi TQC: satu baris per tanggal + cell + model. Baris manual
     * tidak ditimpa. Hanya tanggal yang muncul di file yang dibuat.
     *
     * @param  array<string, array<string, mixed>>  $groups
     */
    private function syncDailyChecks(array $groups): void
    {
        $targetPerHour = max(1, (int) Setting::get('tqc_target_per_hour', 120));
        $hours = max(1, (int) Setting::get('tqc_hours', 8));

        $wanted = [];
        $modelIds = PurchaseOrder::query()
            ->whereIn('id', array_values(array_unique(array_column(array_values($groups), 'purchase_order_id'))))
            ->pluck('model_id', 'id');

        foreach ($groups as $group) {
            $modelId = $modelIds[$group['purchase_order_id']] ?? null;

            if ($modelId === null) {
                continue;
            }

            $wanted[$group['inspected_date'].'|'.$group['cell_id'].'|'.$modelId] = [
                'check_date' => $group['inspected_date'],
                'cell_id' => $group['cell_id'],
                'model_id' => (int) $modelId,
            ];
        }

        if ($wanted === []) {
            return;
        }

        $existing = TqcDailyCheck::query()
            ->whereIn('check_date', array_values(array_unique(array_column($wanted, 'check_date'))))
            ->get()
            ->keyBy(fn (TqcDailyCheck $check): string => $check->check_date->toDateString().'|'.$check->cell_id.'|'.$check->model_id);

        foreach ($wanted as $key => $attributes) {
            $check = $existing->get($key);

            if ($check !== null && $check->origin === TqcDailyCheck::ORIGIN_MANUAL) {
                continue;
            }

            TqcDailyCheck::query()->updateOrCreate(
                $attributes,
                [
                    'target_per_hour' => $targetPerHour,
                    'hours' => $hours,
                    'origin' => TqcDailyCheck::ORIGIN_FILE,
                ],
            );
        }
    }

    /**
     * @param  array{groups: array<string, array<string, mixed>>, failures: array<int, array{row: int, reason: string}>, skipped: int, created: array<string, int>}  $resolved
     * @return array<string, mixed>
     */
    private function report(TqcParseResult $parsed, array $resolved): array
    {
        $groups = $resolved['groups'];
        $defects = 0;
        $defectQty = 0;
        $dates = [];

        $groupList = array_values($groups);

        foreach ($groups as $group) {
            $dates[] = $group['inspected_date'];
            $defects += count($group['defects']);

            foreach ($group['defects'] as $defect) {
                $defectQty += array_sum(array_keys($defect['qtys']));
            }
        }

        $failures = array_merge($parsed->failures, $resolved['failures']);

        return [
            'rows_read' => $parsed->rowsRead,
            'rows_imported' => max(0, $parsed->rowsRead - $parsed->rowsSkipped - $resolved['skipped'] - count($failures)),
            'rows_skipped' => $parsed->rowsSkipped + $resolved['skipped'],
            'rows_failed' => count($failures),
            'inspections' => count($groups),
            'defects' => $defects,
            'defect_qty' => $defectQty,
            'dates' => $dates === [] ? null : ['from' => min($dates), 'to' => max($dates)],
            'cells' => count(array_unique(array_map(
                fn (array $group): string => mb_strtolower((string) $group['cell']),
                array_values($groups),
            ))),
            'orders' => count(array_unique(array_column(array_values($groups), 'po_number'))),
            'new' => $resolved['created'],
            'header' => $parsed->hasHeader() ? $parsed->header : null,
            'mapping' => $parsed->mapping,
            'failures' => array_slice($failures, 0, self::FAILURE_LIMIT),
            'sample' => $this->sampleRows($groupList),
            'defect_summary' => $this->defectSummary($groupList),
            'date_summary' => $this->dateSummary($groupList),
        ];
    }

    /**
     * Contoh pemeriksaan siap tampil: jam aktual, defect beserta qty, dan total.
     *
     * @param  array<int, array<string, mixed>>  $groups
     * @return array<int, array<string, mixed>>
     */
    private function sampleRows(array $groups): array
    {
        $rows = [];

        foreach (array_slice($groups, 0, 20) as $group) {
            $defects = [];
            $total = 0;

            foreach ($group['defects'] as $defect) {
                $qty = (int) array_sum(array_keys($defect['qtys']));
                $total += $qty;

                $defects[] = [
                    'defect_name' => $defect['defect_name'],
                    'defect_code' => $defect['defect_code'],
                    'qty' => $qty,
                ];
            }

            usort($defects, fn (array $a, array $b): int => $b['qty'] <=> $a['qty']);

            $rows[] = [
                'inspected_date' => $group['inspected_date'],
                'time_start' => $group['time_start'],
                'time_label' => TqcInspection::hourFrom($group['time_start']),
                'cell' => $group['cell'],
                'factory' => $group['factory'] ?? null,
                'po_number' => $group['po_number'],
                'pwi_no' => $group['pwi_no'] ?? null,
                'article' => $group['article'] ?? null,
                'destination' => $group['destination'] ?? null,
                'model' => $group['model'] ?? null,
                'seq' => $group['seq'],
                'category' => $group['category'] ?? null,
                'defects' => $defects,
                'defect_total' => $total,
            ];
        }

        return $rows;
    }

    /**
     * Defect terbanyak sepanjang file, dijumlahkan lintas pemeriksaan.
     *
     * @param  array<int, array<string, mixed>>  $groups
     * @return array{items: array<int, array<string, mixed>>, total: int, qty: int}
     */
    private function defectSummary(array $groups, int $limit = 10): array
    {
        $summary = [];
        $totalQty = 0;

        foreach ($groups as $group) {
            foreach ($group['defects'] as $defect) {
                $key = mb_strtolower((string) $defect['defect_name']);
                $qty = (int) array_sum(array_keys($defect['qtys']));
                $totalQty += $qty;

                $summary[$key] ??= [
                    'defect_name' => $defect['defect_name'],
                    'defect_code' => $defect['defect_code'],
                    'qty' => 0,
                    'inspections' => 0,
                ];

                $summary[$key]['qty'] += $qty;
                $summary[$key]['inspections']++;
            }
        }

        usort($summary, fn (array $a, array $b): int => $b['qty'] <=> $a['qty']
            ?: $b['inspections'] <=> $a['inspections']);

        return [
            'items' => array_slice(array_values($summary), 0, $limit),
            'total' => count($summary),
            'qty' => $totalQty,
        ];
    }

    /**
     * Rekap per tanggal: jumlah pemeriksaan, baris defect, dan qty defect.
     *
     * @param  array<int, array<string, mixed>>  $groups
     * @return array<int, array<string, mixed>>
     */
    private function dateSummary(array $groups): array
    {
        $dates = [];

        foreach ($groups as $group) {
            $date = $group['inspected_date'];
            $dates[$date] ??= [
                'date' => $date,
                'inspections' => 0,
                'defects' => 0,
                'qty' => 0,
            ];

            $dates[$date]['inspections']++;
            $dates[$date]['defects'] += count($group['defects']);

            foreach ($group['defects'] as $defect) {
                $dates[$date]['qty'] += (int) array_sum(array_keys($defect['qtys']));
            }
        }

        ksort($dates);

        return array_values($dates);
    }

    /**
     * @param  Collection<int, Model>  $records
     * @return array<string, mixed>
     */
    private function caseInsensitiveMap($records, string $column): array
    {
        $map = [];

        foreach ($records as $record) {
            $map[mb_strtolower(trim((string) $record->{$column}))] = $record;
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $group
     */
    private function groupInspectionKey(array $group): string
    {
        return implode('|', [
            $group['time_start'],
            $group['cell_id'],
            $group['purchase_order_id'],
            $group['seq'],
        ]);
    }

    private function inspectionKey(TqcInspection $inspection): string
    {
        return implode('|', [
            $inspection->time_start,
            $inspection->cell_id,
            $inspection->purchase_order_id,
            $inspection->seq,
        ]);
    }

    public function parseErrorDetail(string $path): ?string
    {
        try {
            $this->parseFile($path);
        } catch (TqcParseException $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * CSV dibaca streaming; XLSX/XLS dibaca dari sheet aktif lalu dinormalisasi
     * dengan aturan parser yang sama.
     */
    private function parseFile(string $path): TqcParseResult
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (in_array($extension, ['xlsx', 'xls'], true)) {
            try {
                return $this->parser->parseRows($this->spreadsheet->rows($path));
            } catch (TqcParseException $exception) {
                // Sebagian export ERP berlabel .xls sebenarnya CSV/HTML.
                if ($extension !== 'xls') {
                    throw $exception;
                }

                return $this->parser->parse($path);
            }
        }

        return $this->parser->parse($path);
    }
}
