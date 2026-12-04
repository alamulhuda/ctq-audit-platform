<?php

namespace Tests\Feature\Rqc;

use App\Enums\UserRole;
use App\Filament\Pages\ImportRqc;
use App\Models\Area;
use App\Models\Cell;
use App\Models\CtqType;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\User;
use App\Services\RqcImportService;
use App\Services\RqcInspectionService;
use App\Support\Rqc\RqcExportBuilder;
use App\Support\Rqc\RqcTemplateBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class RqcExcelImportExportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $roving;

    private Cell $cell;

    private Area $area;

    private ProductionModel $model;

    private ModelProcess $processA;

    private ModelProcess $processB;

    private ProcessDefect $defectA1;

    private ProcessDefect $defectA2;

    private RqcImportService $importService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => UserRole::Admin,
            'is_active' => true,
        ]);

        $this->roving = User::factory()->create([
            'name' => 'Roving Satu',
            'nik' => 'ROV001',
            'role' => UserRole::Roving,
            'is_active' => true,
        ]);

        $this->cell = Cell::query()->create([
            'name' => 'F1-13',
            'factory' => 'Factory 1',
        ]);

        $this->area = Area::query()->create([
            'name' => 'Assembly',
        ]);

        $ctqType = CtqType::query()->create([
            'name' => 'Appearance',
        ]);

        $this->model = ProductionModel::query()->create([
            'name' => 'DURAMO SL2 M',
            'is_active' => true,
        ]);

        $this->roving->models()->attach($this->model->getKey());

        $this->processA = ModelProcess::query()->create([
            'model_id' => $this->model->getKey(),
            'area_id' => $this->area->getKey(),
            'ctq_type_id' => $ctqType->getKey(),
            'name' => 'Cementing',
            'qty_check_default' => 20,
            'is_active' => true,
        ]);

        $this->processB = ModelProcess::query()->create([
            'model_id' => $this->model->getKey(),
            'area_id' => $this->area->getKey(),
            'ctq_type_id' => $ctqType->getKey(),
            'name' => 'Pressing',
            'qty_check_default' => 20,
            'is_active' => true,
        ]);

        $this->defectA1 = ProcessDefect::query()->create([
            'model_process_id' => $this->processA->getKey(),
            'name' => 'Over cementing',
            'is_active' => true,
        ]);

        $this->defectA2 = ProcessDefect::query()->create([
            'model_process_id' => $this->processA->getKey(),
            'name' => 'Open bond',
            'is_active' => true,
        ]);

        $this->importService = app(RqcImportService::class);
    }

    public function test_template_has_no_photo_columns_and_passes_preview(): void
    {
        $path = $this->tempPath('template-rqc.xlsx');

        $rows = [
            ['2026-12-01', 'Pagi', 'F1-13', 'DURAMO SL2 M', 'Assembly', 'PO-AUTO-001', 'ART001', '500', 'ROV001', 'Catatan sesi', 'Cementing', 'Over cementing', '2', 'Lem terlalu tebal', 'Setel ulang nozzle', '5 menit', 'Kalibrasi mesin'],
            ['2026-12-01', 'Pagi', 'F1-13', 'DURAMO SL2 M', 'Assembly', 'PO-AUTO-001', 'ART001', '500', 'ROV001', '', 'Pressing', '', '0', '', '', '', ''],
        ];

        (new RqcTemplateBuilder(
            cells: ['F1-13'],
            models: ['DURAMO SL2 M'],
            areas: ['Assembly'],
            rovings: ['ROV001'],
            exampleRows: $rows,
        ))->write($path);

        $spreadsheet = IOFactory::load($path);
        $this->assertSame(['Data RQC', 'Petunjuk'], $spreadsheet->getSheetNames());

        $headers = [];
        $sheet = $spreadsheet->getSheetByName('Data RQC');
        for ($col = 1; $col <= count(RqcTemplateBuilder::HEADER); $col++) {
            $headers[] = (string) $sheet->getCell([$col, 1])->getValue();
        }
        $spreadsheet->disconnectWorksheets();

        $this->assertNotContains('Foto defect', $headers);
        $this->assertNotContains('Foto action plan', $headers);

        $preview = $this->importService->preview($path);

        $this->assertSame(2, $preview['rows_read']);
        $this->assertSame(2, $preview['rows_ready']);
        $this->assertSame(0, $preview['rows_failed']);
        $this->assertSame(1, $preview['sessions_ready']);
        $this->assertSame(0, $preview['sessions_skipped']);
        $this->assertSame(2, $preview['processes']);
        $this->assertSame(2, $preview['defect_qty']);
        $this->assertSame(['PO-AUTO-001'], $preview['new_pos']);

        // Pratinjau tidak menulis apa pun ke DB
        $this->assertSame(0, RqcInspection::query()->count());
        $this->assertSame(0, PurchaseOrder::query()->count());
    }

    public function test_import_creates_session_auto_creates_po_without_photos_and_skips_duplicate(): void
    {
        $path = $this->writeXlsx([
            RqcTemplateBuilder::HEADER,
            ['2026-12-01', 'Pagi', 'f1 13', 'DURAMO SL2 M', 'Assembly', 'MTF-0046039874', 'IH8218', '500', 'ROV001', 'Catatan pagi', 'Cementing', 'Over cementing', '2', 'Lem tebal', 'Bersihkan upper', '5 menit', 'Kalibrasi'],
            ['2026-12-01', 'Pagi', 'f1 13', 'DURAMO SL2 M', 'Assembly', 'MTF-0046039874', 'IH8218', '500', 'ROV001', '', 'Cementing', 'Open bond', '1', 'Suhu kurang', 'Naikkan suhu oven', '', ''],
            ['2026-12-01', 'Pagi', 'f1 13', 'DURAMO SL2 M', 'Assembly', 'MTF-0046039874', 'IH8218', '500', 'ROV001', '', 'Pressing', '', '0', '', '', '', ''],
        ]);

        $result = $this->importService->import($path, 'rqc-desember.xlsx', $this->admin);

        $this->assertSame(3, $result['rows_read']);
        $this->assertSame(3, $result['rows_imported']);
        $this->assertSame(0, $result['rows_skipped']);
        $this->assertSame(0, $result['rows_failed']);
        $this->assertSame(1, $result['sessions_created']);
        $this->assertSame(0, $result['sessions_skipped']);
        $this->assertSame(1, $result['pos_created']);
        $this->assertSame(3, $result['defect_qty']);

        $po = PurchaseOrder::query()->where('po_number', 'MTF-0046039874')->first();
        $this->assertNotNull($po);
        $this->assertSame($this->model->getKey(), $po->model_id);
        $this->assertSame('IH8218', $po->article);
        $this->assertSame(500, $po->qty_order);

        $inspection = RqcInspection::query()->with(['items.defects', 'areas'])->first();
        $this->assertNotNull($inspection);
        $this->assertSame($this->roving->getKey(), $inspection->user_id);
        $this->assertSame($this->admin->getKey(), $inspection->created_by);
        $this->assertSame(RqcInspection::MORNING, $inspection->checking_time);
        $this->assertSame('2026-12-01', $inspection->inspected_date->toDateString());
        $this->assertSame(2, $inspection->items->count());
        $this->assertSame(40, $inspection->sample_size);
        $this->assertSame(3, $inspection->total_defect);

        $cementingItem = $inspection->items->firstWhere('model_process_id', $this->processA->getKey());
        $this->assertSame(3, $cementingItem->qty_defect);
        $this->assertSame(2, $cementingItem->defects->count());

        foreach ($cementingItem->defects as $defect) {
            $this->assertNull($defect->photo);
            $this->assertNull($defect->photo_action_plan);
        }

        // Impor ulang file yang sama -> sesi dilewati (skip)
        $second = $this->importService->import($path, 'rqc-desember.xlsx', $this->admin);

        $this->assertSame(0, $second['sessions_created']);
        $this->assertSame(1, $second['sessions_skipped']);
        $this->assertSame(3, $second['rows_skipped']);
        $this->assertSame(0, $second['pos_created']);
        $this->assertSame(1, RqcInspection::query()->count());
        $this->assertSame(1, PurchaseOrder::query()->count());
    }

    public function test_export_xlsx_writes_sessions_and_exported_file_can_be_reimported_for_new_date(): void
    {
        $po = PurchaseOrder::query()->create([
            'po_number' => '0903397258',
            'model_id' => $this->model->getKey(),
            'article' => 'IH8218',
            'qty_order' => 1000,
        ]);

        $inspection = app(RqcInspectionService::class)->create([
            'user_id' => $this->roving->getKey(),
            'inspected_date' => '2026-12-02',
            'checking_time' => RqcInspection::AFTERNOON,
            'cell_id' => $this->cell->getKey(),
            'model_id' => $this->model->getKey(),
            'purchase_order_id' => $po->getKey(),
            'area_ids' => [$this->area->getKey()],
            'note' => 'Sesi sore',
            'items' => [
                [
                    'model_process_id' => $this->processA->getKey(),
                    'defects' => [
                        [
                            'process_defect_id' => $this->defectA1->getKey(),
                            'qty' => 2,
                            'root_cause' => 'Tekanan rendah',
                            'action_plan' => 'Naikkan tekanan',
                            'photo' => 'rqc-photos/dummy.jpg',
                            'photo_action_plan' => 'rqc-photos/dummy-ap.jpg',
                        ],
                    ],
                ],
                [
                    'model_process_id' => $this->processB->getKey(),
                    'defects' => [],
                ],
            ],
        ], $this->admin);

        $exportPath = $this->tempPath('export-rqc.xlsx');
        $loaded = RqcInspection::query()
            ->with(['user', 'createdBy', 'cell', 'model', 'areas', 'purchaseOrder', 'items.process', 'items.ctqType', 'items.defects.processDefect'])
            ->withSum('items', 'qty_defect')
            ->get();

        (new RqcExportBuilder)->write($loaded, $exportPath);

        $spreadsheet = IOFactory::load($exportPath);
        $sheet = $spreadsheet->getActiveSheet();
        $this->assertSame('Data RQC', $sheet->getTitle());
        $this->assertSame('2026-12-02', (string) $sheet->getCell('A2')->getValue());
        $this->assertSame('Sore', (string) $sheet->getCell('B2')->getValue());
        $this->assertSame('0903397258', (string) $sheet->getCell('F2')->getValue());
        $this->assertSame(3, $sheet->getHighestDataRow()); // header + 2 proses

        // Ubah tanggal ke 2026-12-03 lalu impor ulang file hasil ekspor:
        // kolom Foto defect & Foto action plan otomatis diabaikan
        $sheet->setCellValueExplicit('A2', '2026-12-03', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('A3', '2026-12-03', DataType::TYPE_STRING);
        $reimportPath = $this->tempPath('reimport-rqc.xlsx');
        (new Xlsx($spreadsheet))->save($reimportPath);
        $spreadsheet->disconnectWorksheets();

        $result = $this->importService->import($reimportPath, 'reimport-rqc.xlsx', $this->admin);

        $this->assertSame(1, $result['sessions_created']);
        $this->assertSame(0, $result['rows_failed']);
        $this->assertSame(2, $result['defect_qty']);

        $newInspection = RqcInspection::query()
            ->whereDate('inspected_date', '2026-12-03')
            ->with('items.defects')
            ->first();

        $this->assertNotNull($newInspection);
        $defect = $newInspection->items->firstWhere('model_process_id', $this->processA->getKey())->defects->first();
        $this->assertNull($defect->photo);
        $this->assertNull($defect->photo_action_plan);
    }

    public function test_import_rejects_missing_root_cause_or_action_plan_and_wrong_model_po(): void
    {
        $otherModel = ProductionModel::query()->create([
            'name' => 'OTHER MODEL',
            'is_active' => true,
        ]);

        PurchaseOrder::query()->create([
            'po_number' => 'PO-OTHER-MODEL',
            'model_id' => $otherModel->getKey(),
        ]);

        $path = $this->writeXlsx([
            RqcTemplateBuilder::HEADER,
            // Root cause kosong saat qty > 0
            ['2026-12-04', 'Pagi', 'F1-13', 'DURAMO SL2 M', 'Assembly', 'PO-NEW-1', '', '', 'ROV001', '', 'Cementing', 'Over cementing', '1', '', 'Ada action plan', '', ''],
            // PO terdaftar di model lain
            ['2026-12-05', 'Pagi', 'F1-13', 'DURAMO SL2 M', 'Assembly', 'PO-OTHER-MODEL', '', '', 'ROV001', '', 'Pressing', '', '0', '', '', '', ''],
        ]);

        $preview = $this->importService->preview($path);

        $this->assertSame(0, $preview['sessions_ready']);
        $this->assertSame(2, $preview['rows_failed']);
        $this->assertCount(2, $preview['failures']);
    }

    public function test_import_rqc_page_is_admin_only(): void
    {
        $this->actingAs($this->admin)
            ->get(ImportRqc::getUrl())
            ->assertOk();

        $this->actingAs($this->roving)
            ->get(ImportRqc::getUrl())
            ->assertForbidden();
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     */
    private function writeXlsx(array $rows): string
    {
        $path = $this->tempPath('rqc-test-'.uniqid().'.xlsx');
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $colIndex => $value) {
                $sheet->setCellValueExplicit([$colIndex + 1, $rowIndex + 1], $value, DataType::TYPE_STRING);
            }
        }

        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }

    private function tempPath(string $name): string
    {
        $dir = storage_path('framework/testing/rqc-excel');

        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        return $dir.'/'.$name;
    }
}
