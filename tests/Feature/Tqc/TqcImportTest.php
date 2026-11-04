<?php

namespace Tests\Feature\Tqc;

use App\Models\Cell;
use App\Models\Model;
use App\Models\PurchaseOrder;
use App\Models\TqcDailyCheck;
use App\Models\TqcDefect;
use App\Models\TqcImport;
use App\Models\TqcInspection;
use App\Models\User;
use App\Services\TqcImportService;
use App\Support\Tqc\TqcCsvParser;
use App\Support\Tqc\TqcParseException;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,HEEL HEIGHT,,,ID9474,,D002,3,960',
        ]);

        $import = $this->service->import($path, 'tqc-januari.csv', $this->admin());

        $this->assertSame(TqcImport::STATUS_COMPLETED, $import->status);
        $this->assertSame(2, $import->rows_read);
        $this->assertSame(2, $import->rows_imported);
        $this->assertSame(1, $import->rows_created);
        $this->assertSame(0, $import->rows_failed);
        $this->assertNotNull($import->imported_at);

        $inspection = TqcInspection::query()->with('defects')->sole();
        $this->assertSame('2026-01-02', $inspection->inspected_date->toDateString());
        $this->assertSame('07:00:00', $inspection->time_start);
        $this->assertSame('Assembly', $inspection->category);
        $this->assertCount(2, $inspection->defects);
        $this->assertSame(5, (int) $inspection->defects->sum('qty'));
        $this->assertSame('D001', $inspection->defects->firstWhere('defect_name', 'LINE UP')->defect_code);
        $this->assertNotNull($inspection->defects->first()->ctq_type_id);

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

        $inspection = TqcInspection::query()->sole();
        $this->assertSame($cell->id, $inspection->cell_id);
        $this->assertSame($order->id, $inspection->purchase_order_id);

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

        $this->assertSame(['cells' => 1, 'models' => 1, 'orders' => 1], $preview['new']);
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
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
        ]), 'manual.csv', $this->admin());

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
}
