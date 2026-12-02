<?php

namespace Tests\Feature\Tqc;

use App\Models\Article;
use App\Models\Cell;
use App\Models\Model;
use App\Models\PurchaseOrder;
use App\Models\TqcDailyCheck;
use App\Models\TqcDefect;
use App\Models\TqcImport;
use App\Models\TqcInspection;
use App\Models\User;
use App\Services\TqcCalendarSyncService;
use App\Services\TqcImportService;
use App\Support\Tqc\TqcCsvParser;
use App\Support\Tqc\TqcParseException;
use App\Support\Tqc\TqcTemplateBuilder;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class TqcImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'Tanggal,Jam Mulai,Jam Akhir,Cell,No PO,Seq,Category,Type,Defect Name,PWI No,Article,Destination,Model,Defect Code,Qty,Qty Check';

    private TqcImportService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);
        $this->service = app(TqcImportService::class);
    }

    public function test_preview_reads_header_file_with_indonesian_dates_without_writing(): void
    {
        $path = $this->csv([
            self::HEADER,
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,HEEL HEIGHT,,,ID9474,,D002,3,960',
        ]);

        $preview = $this->service->preview($path);

        $this->assertSame(2, $preview['rows_read']);
        $this->assertSame(1, $preview['inspections']);
        $this->assertSame(2, $preview['defects']);
        $this->assertSame(5, $preview['defect_qty']);
        $this->assertSame(['from' => '2026-01-02', 'to' => '2026-01-02'], $preview['dates']);
        $this->assertSame(0, $preview['rows_failed']);
        $this->assertSame('Tanggal', $preview['header'][0]);

        $this->assertSame(0, TqcInspection::query()->count());
        $this->assertSame(0, TqcDefect::query()->count());
        $this->assertSame(0, TqcDailyCheck::query()->count());
        $this->assertSame(4, Cell::query()->count());
    }

    public function test_import_creates_inspection_defects_and_production_day(): void
    {
        $path = $this->csv([
            self::HEADER,
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,KZ8978,,D001,2,960',
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,HEEL HEIGHT,,,KZ8978,,D002,3,960',
        ]);

        $import = $this->service->import($path, 'tqc-januari.csv', $this->admin());

        $this->assertSame(TqcImport::STATUS_COMPLETED, $import->status);
        $this->assertSame(2, $import->rows_read);
        $this->assertSame(2, $import->rows_imported);
        $this->assertSame(1, $import->rows_created);
        $this->assertSame(0, $import->rows_failed);
        $this->assertNotNull($import->imported_at);

        $inspection = TqcInspection::query()->with(['defects', 'article'])->sole();
        $this->assertSame('2026-01-02', $inspection->inspected_date->toDateString());
        $this->assertSame('07:00:00', $inspection->time_start);
        $this->assertSame('Assembly', $inspection->category);
        $this->assertSame('KZ8978', $inspection->article?->code);
        $this->assertCount(2, $inspection->defects);
        $this->assertSame(5, (int) $inspection->defects->sum('qty'));
        $this->assertSame('D001', $inspection->defects->firstWhere('defect_name', 'LINE UP')->defect_code);
        $this->assertSame(TqcDefect::ORIGIN_IMPORT, $inspection->defects->first()->origin);

        // Impor tidak membuat kalender; kalender dibuat lewat sinkronisasi.
        $this->assertSame(0, TqcDailyCheck::query()->count());

        app(TqcCalendarSyncService::class)->sync();

        $check = TqcDailyCheck::query()->sole();
        $this->assertSame('2026-01-02', $check->check_date->toDateString());
        $this->assertSame(120, $check->target_per_hour);
        $this->assertSame(8, $check->hours);
        $this->assertSame(960, $check->qty_check);
        $this->assertSame(TqcDailyCheck::ORIGIN_FILE, $check->origin);
    }

    public function test_reimport_of_identical_file_does_not_duplicate(): void
    {
        $path = $this->csv([
            self::HEADER,
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
        ]);

        $this->service->import($path, 'a.csv', $this->admin());
        $second = $this->service->import($path, 'a.csv', $this->admin());

        $this->assertSame(1, TqcInspection::query()->count());
        $this->assertSame(1, TqcDefect::query()->count());
        $this->assertSame(2, (int) TqcDefect::query()->value('qty'));
        $this->assertSame(0, $second->rows_created);
        $this->assertSame(1, $second->rows_imported);
    }

    public function test_reimport_with_different_qty_sums_the_defect(): void
    {
        $this->service->import($this->csv([
            self::HEADER,
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
        ]), 'a.csv', $this->admin());

        $this->service->import($this->csv([
            self::HEADER,
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,3,960',
        ]), 'b.csv', $this->admin());

        $this->assertSame(1, TqcDefect::query()->count());
        $this->assertSame(5, (int) TqcDefect::query()->value('qty'));
    }

    public function test_positional_file_with_bom_crlf_and_semicolon_is_read(): void
    {
        $path = $this->csvWithBom([
            '02 Januari 2026;07:00;08:00;F1-1;0902069753;1;Assembly;APPEARANCE;LINE UP;PWI-9;ART-9;USA;;D001;2;960',
        ], ';');

        $preview = $this->service->preview($path);

        $this->assertNull($preview['header']);
        $this->assertSame(1, $preview['inspections']);
        $this->assertSame(1, $preview['defects']);
        $this->assertSame(2, $preview['defect_qty']);

        $this->service->import($path, 'posisi.csv', $this->admin());

        $inspection = TqcInspection::query()->sole();

        $this->assertSame('07:00:00', $inspection->time_start);
        $this->assertSame(2, PurchaseOrder::query()->count());
    }

    public function test_duplicate_defect_rows_with_same_qty_are_deduped(): void
    {
        $path = $this->csv([
            self::HEADER,
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,3,960',
        ]);

        $import = $this->service->import($path, 'dupe.csv', $this->admin());

        $this->assertSame(1, TqcDefect::query()->count());
        $this->assertSame(5, (int) TqcDefect::query()->value('qty'));
        $this->assertSame(5, $import->defect_qty);
    }

    public function test_new_cell_order_and_model_are_created_from_the_file(): void
    {
        $path = $this->csv([
            self::HEADER,
            '03/02/2026,13:00,14:00,F9-9,MTF-999,2,Stitching,APPEARANCE,Jahitan lepas,PWI-9,ART-9,Indonesia,MODEL BARU,K-9,4,960',
        ]);

        $this->service->import($path, 'baru.csv', $this->admin());

        $cell = Cell::query()->where('name', 'F9-9')->sole();
        $model = Model::query()->where('name', 'MODEL BARU')->sole();
        $order = PurchaseOrder::query()->where('po_number', 'MTF-999')->sole();

        $this->assertSame($model->id, $order->model_id);
        $this->assertSame('PWI-9', $order->pwi_no);
        $this->assertSame('ART-9', $order->article);
        $this->assertSame('Indonesia', $order->destination);

        $inspection = TqcInspection::query()->with('article')->sole();
        $this->assertSame($cell->id, $inspection->cell_id);
        $this->assertSame($order->id, $inspection->purchase_order_id);
        $this->assertSame('ART-9', $inspection->article?->code);

        // Artikel belum dipetakan: kalender belum dibuat.
        $this->assertSame(0, TqcDailyCheck::query()->count());

        $model->articles()->attach($inspection->article_id);
        app(TqcCalendarSyncService::class)->sync();

        $this->assertSame(1, TqcDailyCheck::query()->where('cell_id', $cell->id)->where('model_id', $model->id)->count());
    }

    public function test_preview_counts_unique_new_masters(): void
    {
        $path = $this->csv([
            self::HEADER,
            '04/02/2026,07:00,08:00,F9-9,MTF-999,1,Assembly,APPEARANCE,Jahitan lepas,,,ID1,MODEL BARU,K-1,1,960',
            '04/02/2026,07:00,08:00,F9-9,MTF-999,1,Assembly,APPEARANCE,LINE UP,,,ID1,MODEL BARU,K-2,2,960',
        ]);

        $preview = $this->service->preview($path);

        $this->assertSame(['cells' => 1, 'models' => 1, 'orders' => 1, 'articles' => 0], $preview['new']);
        $this->assertSame(0, Cell::query()->where('name', 'F9-9')->count());
        $this->assertSame(0, Model::query()->where('name', 'MODEL BARU')->count());
    }

    public function test_leading_zero_po_number_matches_existing_order(): void
    {
        $path = $this->csv([
            self::HEADER,
            '02 Januari 2026,07:00,08:00,F1-1,0902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
        ]);

        $this->service->import($path, 'nol.csv', $this->admin());

        $this->assertSame(2, PurchaseOrder::query()->count());
        $this->assertSame(1, TqcInspection::query()->count());
    }

    public function test_manual_production_day_is_not_overwritten_by_import(): void
    {
        $cell = Cell::query()->where('name', 'F1-1')->sole();
        $order = PurchaseOrder::query()->where('po_number', '902069753')->sole();

        $manual = TqcDailyCheck::query()->create([
            'check_date' => '2026-01-02',
            'cell_id' => $cell->id,
            'model_id' => $order->model_id,
            'target_per_hour' => 100,
            'hours' => 6,
            'origin' => TqcDailyCheck::ORIGIN_MANUAL,
        ]);

        $this->service->import($this->csv([
            self::HEADER,
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,KZ8978,,D001,2,960',
        ]), 'manual.csv', $this->admin());

        app(TqcCalendarSyncService::class)->sync();

        $manual->refresh();

        $this->assertSame(TqcDailyCheck::ORIGIN_MANUAL, $manual->origin);
        $this->assertSame(100, $manual->target_per_hour);
        $this->assertSame(600, $manual->qty_check);
        $this->assertSame(1, TqcDailyCheck::query()->count());
    }

    public function test_invalid_rows_are_logged_and_zero_qty_rows_skipped(): void
    {
        $path = $this->csv([
            self::HEADER,
            '31 Februari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,0,960',
        ]);

        $import = $this->service->import($path, 'gagal.csv', $this->admin());

        $this->assertSame(1, $import->rows_failed);
        $this->assertSame(1, $import->rows_skipped);
        $this->assertSame(0, $import->rows_imported);
        $this->assertSame(0, TqcInspection::query()->count());
        $this->assertStringContainsString('Tanggal tidak dikenali', $import->failed_rows[0]['reason']);
    }

    public function test_header_without_required_columns_is_rejected(): void
    {
        $path = $this->csv([
            'Tanggal,Cell,Qty',
            '02 Januari 2026,F1-1,2',
        ]);

        $this->expectException(TqcParseException::class);
        $this->expectExceptionMessage('Kolom wajib tidak ditemukan');

        app(TqcCsvParser::class)->parse($path);
    }

    public function test_parser_accepts_multiple_date_and_time_formats(): void
    {
        $parser = app(TqcCsvParser::class);

        $path = $this->csv([
            'Tanggal,Jam Mulai,Cell,No PO,Defect Name,Qty',
            '2026-01-05,7.30,F1-1,902069753,LINE UP,1',
            '05/01/2026,13:45,F1-1,902069753,HEEL HEIGHT,1',
            '5 Jan 2026,1:45 PM,F1-1,902069753,LEBIH LEM,1',
        ]);

        $result = $parser->parse($path);

        $this->assertCount(3, $result->rows);
        $this->assertSame('2026-01-05', $result->rows[0]['date']);
        $this->assertSame('07:30:00', $result->rows[0]['time_start']);
        $this->assertSame('2026-01-05', $result->rows[1]['date']);
        $this->assertSame('13:45:00', $result->rows[1]['time_start']);
        $this->assertSame('13:45:00', $result->rows[2]['time_start']);
    }

    public function test_erp_defect_analysis_layout_maps_defect_column_to_qty(): void
    {
        $path = $this->csv([
            'Date,Time,Building,Cell,Model,Article,PO,Seq,Destination,Category,Defect Name,Defect',
            '20260917,A007,F1,F1-13,DURAMO SL2 M,IH8218,0903397258,1,U.S.A,Assembly,Midsole to Upper,1',
            '20260917,A008,F1,F1-13,DURAMO SL2 M,IH8218,0903397259,1,U.S.A,Assembly,Quarter/shank wrinkle,2',
        ]);

        $preview = $this->service->preview($path);

        $this->assertSame(0, $preview['rows_failed']);
        $this->assertSame(2, $preview['rows_read']);
        $this->assertSame(2, $preview['defects']);
        $this->assertSame(3, $preview['defect_qty']);
        $this->assertSame(10, $preview['mapping']['defect_name']);
        $this->assertSame(11, $preview['mapping']['qty']);
        $this->assertSame(6, $preview['mapping']['po_number']);
        $this->assertSame(2, $preview['mapping']['factory']);
        $this->assertArrayNotHasKey('qty_check', $preview['mapping']);

        $import = $this->service->import($path, 'erp-defect-analysis.csv', $this->admin());

        $this->assertSame(2, $import->rows_imported);
        $this->assertSame(2, $import->rows_created);
        $this->assertSame(3, $import->defect_qty);

        $inspection = TqcInspection::query()
            ->with(['cell', 'purchaseOrder', 'defects'])
            ->orderBy('purchase_order_id')
            ->firstOrFail();

        $this->assertSame('2026-09-17', $inspection->inspected_date->toDateString());
        $this->assertSame('A007', $inspection->time_start);
        $this->assertSame('Assembly', $inspection->category);
        $this->assertSame('F1-13', $inspection->cell->name);
        // "F1" dari file disamakan dengan ejaan master "Factory 1".
        $this->assertSame('Factory 1', $inspection->cell->factory);
        $this->assertSame('903397258', $inspection->purchaseOrder->po_number);
        $this->assertSame('DURAMO SL2 M', $inspection->purchaseOrder->model->name);
        $this->assertSame('IH8218', $inspection->article?->code);
        $this->assertSame('Midsole to Upper', $inspection->defects->sole()->defect_name);
        $this->assertSame(1, (int) $inspection->defects->sum('qty'));

        $this->assertSame(0, TqcDailyCheck::query()->count());

        $inspection->article->models()->attach($inspection->purchaseOrder->model_id);
        app(TqcCalendarSyncService::class)->sync();

        $this->assertSame(1, TqcDailyCheck::query()->count());
    }

    public function test_order_qty_is_ignored_when_defect_qty_column_exists(): void
    {
        $path = $this->csv([
            'Date,Time,Building,Cell,Model,Article,PO,Seq,Qty,Destination,Category,Type,Defect Name,Part,Defect',
            '20260917,A007,F1,F1-13,DURAMO SL2 M,IH8218,0903397258,1,5.0,U.S.A,Assembly,Bottom Part,Midsole to Upper,MID,3',
        ]);

        $preview = $this->service->preview($path);

        $this->assertSame(0, $preview['rows_failed']);
        $this->assertSame(3, $preview['defect_qty']);
        $this->assertSame(14, $preview['mapping']['qty']);
        $this->assertSame(8, $preview['mapping']['qty_check']);
        $this->assertSame(13, $preview['mapping']['defect_code']);

        $this->service->import($path, 'erp-grid.csv', $this->admin());

        $defect = TqcDefect::query()->sole();

        $this->assertSame(3, (int) $defect->qty);
        $this->assertSame('MID', $defect->defect_code);
        $this->assertSame('Assembly', $defect->inspection->category);
    }

    public function test_xlsx_export_can_be_previewed_and_imported(): void
    {
        $path = $this->xlsx([
            'Date,Time,Building,Cell,Model,Article,PO,Seq,Destination,Category,Defect Name,Defect',
            '20260917,A007,F1,F1-13,DURAMO SL2 M,IH8218,0903397258,1,U.S.A,Assembly,Midsole to Upper,1',
            '20260917,A008,F1,F1-13,DURAMO SL2 M,IH8218,0903397259,1,U.S.A,Assembly,Quarter/shank wrinkle,2',
        ]);

        $preview = $this->service->preview($path);

        $this->assertSame(0, $preview['rows_failed']);
        $this->assertSame(2, $preview['rows_read']);
        $this->assertSame(3, $preview['defect_qty']);

        $this->service->import($path, 'ERP 2027.xlsx', $this->admin());

        $this->assertSame(2, TqcInspection::query()->count());
        $this->assertSame(2, TqcDefect::query()->count());
        $this->assertSame(3, (int) TqcDefect::query()->sum('qty'));
    }

    public function test_shift_codes_keep_rows_with_the_same_defect_apart(): void
    {
        $path = $this->csv([
            'Date,Time,Building,Cell,Model,Article,PO,Seq,Destination,Category,Defect Name,Defect',
            '20261028,A009,F1,F1-12,DURAMO SL2 M,IH8218,0903248289,1,OMNI,Assembly/ Finished Shoe,Over cementing,1',
            '20261028,A013,F1,F1-12,DURAMO SL2 M,IH8218,0903248289,1,OMNI,Assembly/ Finished Shoe,Over cementing,1',
        ]);

        $preview = $this->service->preview($path);

        $this->assertSame(2, $preview['defects']);
        $this->assertSame(2, $preview['defect_qty']);

        $this->service->import($path, 'erp-shifts.csv', $this->admin());

        $this->assertSame(2, TqcInspection::query()->count());
        $this->assertSame(2, TqcDefect::query()->count());
        $this->assertSame(2, (int) TqcDefect::query()->sum('qty'));
        $this->assertSame(
            ['A009', 'A013'],
            TqcInspection::query()->orderBy('time_start')->pluck('time_start')->all(),
        );
    }

    public function test_import_records_the_uploader(): void
    {
        $user = $this->admin();

        $import = $this->service->import($this->csv([
            self::HEADER,
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
        ]), 'user.csv', $user);

        $this->assertSame($user->id, $import->user_id);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'tqc', 'causer_id' => $user->id]);
    }

    public function test_downloadable_template_matches_erp_layout_and_can_be_imported(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tqc-template').'.xlsx';

        (new TqcTemplateBuilder)->write($path);

        $spreadsheet = IOFactory::load($path);

        $this->assertSame('Data TQC', $spreadsheet->getSheet(0)->getTitle());
        $this->assertSame(TqcTemplateBuilder::HEADER, $spreadsheet->getSheet(0)->rangeToArray('A1:L1')[0]);
        $this->assertSame('Petunjuk', $spreadsheet->getSheet(1)->getTitle());

        $spreadsheet->disconnectWorksheets();

        $preview = $this->service->preview($path);

        $this->assertSame(0, $preview['rows_failed']);
        $this->assertSame(3, $preview['rows_read']);
        $this->assertSame(2, $preview['inspections']);
        $this->assertSame(3, $preview['defects']);
        $this->assertSame(4, $preview['defect_qty']);
        $this->assertSame(TqcTemplateBuilder::HEADER, $preview['header']);
        $this->assertSame(11, $preview['mapping']['qty']);
        $this->assertArrayNotHasKey('defect_code', $preview['mapping']);
        $this->assertSame('2026-12-01', $preview['dates']['from']);

        $this->service->import($path, 'template-tqc.xlsx', $this->admin());

        $this->assertSame(2, TqcInspection::query()->count());
        $this->assertSame(3, TqcDefect::query()->count());
        $this->assertSame(4, (int) TqcDefect::query()->sum('qty'));
        $this->assertNull(TqcDefect::query()->where('defect_name', 'Midsole to Upper')->value('defect_code'));

        $this->assertSame(0, TqcDailyCheck::query()->count());

        $article = Article::query()->where('code', 'IH8218')->sole();
        $model = Model::query()->where('name', 'DURAMO SL2 M')->sole();
        $article->models()->attach($model->id);

        app(TqcCalendarSyncService::class)->sync();

        $this->assertSame(1, TqcDailyCheck::query()->count());
    }

    public function test_new_cell_adopts_existing_factory_spelling(): void
    {
        // ERP menulis pabrik sebagai "F1", master memakai "Factory 1".
        $import = $this->service->import($this->csv([
            'Date,Time,Building,Cell,Model,Article,PO,Seq,Destination,Category,Defect Name,Defect',
            '20261201,A007,F1,F1-13,DURAMO SL2 M,IH8218,0903397258,1,U.S.A,Assembly,Midsole to Upper,1',
        ]), 'factory.csv', $this->admin());

        $cell = Cell::query()->where('name', 'F1-13')->sole();

        $this->assertSame('Factory 1', $cell->factory);
        $this->assertSame(5, Cell::query()->count());
        $this->assertSame(1, $import->rows_created);
    }

    public function test_cell_with_different_spacing_reuses_the_existing_record(): void
    {
        $existing = Cell::query()->where('name', 'F1-1')->sole();

        $this->service->import($this->csv([
            'Date,Time,Building,Cell,Model,Article,PO,Seq,Destination,Category,Defect Name,Defect',
            '20261201,A007,F1,  f1-1  ,DURAMO SL2 M,IH8218,0903397258,1,U.S.A,Assembly,Midsole to Upper,1',
        ]), 'spasi.csv', $this->admin());

        $inspection = TqcInspection::query()->sole();

        $this->assertSame($existing->id, $inspection->cell_id);
        $this->assertSame('Factory 1', $existing->refresh()->factory);
        $this->assertSame(4, Cell::query()->count());
    }

    public function test_template_offers_master_factory_and_cell_choices(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tqc-template').'.xlsx';

        (new TqcTemplateBuilder(
            factories: ['Factory 1', 'Factory 2'],
            cells: ['F1-1', 'F1-2'],
        ))->write($path);

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getSheet(0);

        $this->assertSame('Factory 1', $sheet->getCell('C2')->getValue());
        $this->assertTrue($sheet->dataValidationExists('C2'));
        $this->assertTrue($sheet->dataValidationExists('D5'));

        $formulas = array_map(
            fn ($validation): string => $validation->getFormula1(),
            $sheet->getDataValidationCollection(),
        );

        $this->assertContains('"Factory 1,Factory 2"', $formulas);
        $this->assertContains('"F1-1,F1-2"', $formulas);

        $spreadsheet->disconnectWorksheets();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function csv(array $lines, string $delimiter = ','): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tqc').'.csv';
        file_put_contents($path, implode("\r\n", $lines)."\r\n");

        return $path;
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function csvWithBom(array $lines, string $delimiter = ','): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tqc').'.csv';
        file_put_contents($path, "\xEF\xBB\xBF".implode("\r\n", $lines)."\r\n");

        return $path;
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function xlsx(array $lines): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        foreach ($lines as $rowIndex => $line) {
            foreach (str_getcsv($line) as $columnIndex => $value) {
                $sheet->setCellValueExplicit(
                    [$columnIndex + 1, $rowIndex + 1],
                    $value,
                    DataType::TYPE_STRING,
                );
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'tqc').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }
}
