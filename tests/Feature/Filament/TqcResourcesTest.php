<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\ImportTqc;
use App\Filament\Resources\TqcDailyChecks\Pages\CreateTqcDailyCheck;
use App\Filament\Resources\TqcDailyChecks\Pages\ListTqcDailyChecks;
use App\Filament\Resources\TqcDailyChecks\Pages\ViewTqcDailyCheck;
use App\Filament\Resources\TqcDailyChecks\RelationManagers\TqcDefectsRelationManager;
use App\Filament\Resources\TqcDailyChecks\RelationManagers\TqcInspectionsRelationManager;
use App\Filament\Resources\TqcImports\Pages\ListTqcImports;
use App\Filament\Resources\TqcInspections\Pages\ListTqcInspections;
use App\Models\Cell;
use App\Models\Model;
use App\Models\PurchaseOrder;
use App\Models\TqcDailyCheck;
use App\Models\TqcDefect;
use App\Models\TqcImport;
use App\Models\TqcInspection;
use App\Models\User;
use App\Services\TqcImportService;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class TqcResourcesTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'Tanggal,Jam Mulai,Jam Akhir,Cell,No PO,Seq,Category,Type,Defect Name,PWI No,Article,Destination,Model,Defect Code,Qty,Qty Check';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);
    }

    public function test_admin_can_open_tqc_pages(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/tqc-import')->assertOk();
        $this->actingAs($admin)->get('/admin/tqc-inspections')->assertOk();
        $this->actingAs($admin)->get('/admin/tqc-imports')->assertOk();
        $this->actingAs($admin)->get('/admin/tqc-daily-checks')->assertOk();
        $this->actingAs($admin)->get('/admin/tqc-daily-checks/create')->assertOk();
    }

    public function test_tqc_data_list_renders_defects_as_flat_rows(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $path = tempnam(sys_get_temp_dir(), 'tqc').'.csv';
        file_put_contents($path, implode("\r\n", [
            self::HEADER,
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
        ]));

        $inspection = app(TqcImportService::class)
            ->import($path, 'render.csv', $admin)
            ->inspections()
            ->sole();

        $this->get('/admin/tqc-inspections')
            ->assertOk()
            ->assertSee('LINE UP')
            ->assertSee('07:00');

        // Data TQC datar: tidak ada lagi halaman detail pemeriksaan.
        $this->get('/admin/tqc-inspections/'.$inspection->id)->assertNotFound();

        $this->get('/admin/tqc-imports')->assertOk();
        $this->get('/admin/tqc-imports/'.$inspection->tqc_import_id)->assertOk();
    }

    public function test_tqc_data_can_not_be_created_or_opened_as_a_form(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->get('/admin/tqc-inspections/create')->assertNotFound();
        $this->get('/admin/tqc-imports/create')->assertNotFound();

        $inspection = $this->importedInspection($admin);

        $this->get('/admin/tqc-inspections/'.$inspection->id.'/edit')->assertNotFound();
    }

    public function test_admin_can_edit_defect_and_its_header_from_flat_list(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $inspection = $this->importedInspection($admin);
        $defect = $inspection->defects()->where('defect_name', 'LINE UP')->sole();

        Livewire::test(ListTqcInspections::class)
            ->callTableAction('edit', $defect, data: [
                'defect_name' => 'LINE UP',
                'defect_code' => 'D001',
                'qty' => 7,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(7, (int) $defect->refresh()->qty);

        Livewire::test(ListTqcInspections::class)
            ->callTableAction('inspection', $defect, data: [
                'inspected_date' => '2026-01-02',
                'time_start' => '07:00',
                'cell_id' => $inspection->cell_id,
                'purchase_order_id' => $inspection->purchase_order_id,
                'seq' => 1,
                'category' => 'Assembly revisi',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame('Assembly revisi', $inspection->refresh()->category);
    }

    public function test_import_page_previews_and_imports_csv(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $path = 'tqc-imports/januari.csv';
        Storage::disk('local')->put($path, "\xEF\xBB\xBF".implode("\r\n", [
            self::HEADER,
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,HEEL HEIGHT,,,ID9474,,D002,3,960',
        ])."\r\n");

        Livewire::test(ImportTqc::class)
            ->set('data.file', [$path])
            ->set('data.file_name', 'januari.csv')
            ->call('preview')
            ->assertSet('preview.rows_read', 2)
            ->assertSet('preview.inspections', 1)
            ->assertSet('preview.defect_qty', 5)
            ->call('import')
            ->assertSet('preview', null)
            ->assertSet('result.rows_created', 1);

        $this->assertSame(1, TqcInspection::query()->count());
        $this->assertSame(2, TqcDefect::query()->count());
        $this->assertSame(1, TqcDailyCheck::query()->count());
        Storage::disk('local')->assertMissing($path);
    }

    public function test_import_page_reports_unreadable_file(): void
    {
        Storage::fake('local');

        $this->actingAs(User::factory()->admin()->create());

        $path = 'tqc-imports/rusak.csv';
        Storage::disk('local')->put($path, "Tanggal,Cell,Qty\r\n02 Januari 2026,F1-1,2\r\n");

        Livewire::test(ImportTqc::class)
            ->set('data.file', [$path])
            ->set('data.file_name', 'rusak.csv')
            ->call('preview')
            ->assertSet('preview', null);

        $this->assertSame(0, TqcInspection::query()->count());
    }

    public function test_daily_check_can_be_created_manually(): void
    {
        $admin = User::factory()->admin()->create();
        $cell = Cell::query()->where('name', 'F1-1')->sole();
        $model = Model::query()->where('name', 'GALAXY 8 M')->sole();

        $this->actingAs($admin);

        Livewire::test(CreateTqcDailyCheck::class)
            ->fillForm([
                'check_date' => '2026-01-05',
                'cell_id' => $cell->id,
                'model_id' => $model->id,
                'target_per_hour' => 120,
                'hours' => 8,
                'origin' => TqcDailyCheck::ORIGIN_MANUAL,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $check = TqcDailyCheck::query()->sole();

        $this->assertSame(960, $check->qty_check);
        $this->assertSame(TqcDailyCheck::ORIGIN_MANUAL, $check->origin);
    }

    public function test_daily_check_combination_must_be_unique(): void
    {
        $admin = User::factory()->admin()->create();
        $cell = Cell::query()->where('name', 'F1-1')->sole();
        $model = Model::query()->where('name', 'GALAXY 8 M')->sole();

        TqcDailyCheck::query()->create([
            'check_date' => '2026-01-05',
            'cell_id' => $cell->id,
            'model_id' => $model->id,
            'target_per_hour' => 120,
            'hours' => 8,
            'origin' => TqcDailyCheck::ORIGIN_MANUAL,
        ]);

        $this->actingAs($admin);

        Livewire::test(CreateTqcDailyCheck::class)
            ->fillForm([
                'check_date' => '2026-01-05',
                'cell_id' => $cell->id,
                'model_id' => $model->id,
                'target_per_hour' => 120,
                'hours' => 8,
                'origin' => TqcDailyCheck::ORIGIN_MANUAL,
            ])
            ->call('create')
            ->assertHasFormErrors(['model_id']);

        $this->assertSame(1, TqcDailyCheck::query()->count());
    }

    public function test_add_period_uses_actual_dates_with_their_own_hours(): void
    {
        $admin = User::factory()->admin()->create();
        $cell = Cell::query()->where('name', 'F1-1')->sole();
        $model = Model::query()->where('name', 'GALAXY 8 M')->sole();

        TqcDailyCheck::query()->create([
            'check_date' => '2026-01-06',
            'cell_id' => $cell->id,
            'model_id' => $model->id,
            'target_per_hour' => 120,
            'hours' => 8,
            'origin' => TqcDailyCheck::ORIGIN_FILE,
        ]);

        $this->actingAs($admin);

        Livewire::test(ListTqcDailyChecks::class)
            ->callAction('addPeriod', [
                'cell_id' => $cell->id,
                'model_id' => $model->id,
                'target_per_hour' => 110,
                'days' => [
                    ['date' => '2026-01-05', 'hours' => 7],
                    ['date' => '2026-01-06', 'hours' => 4],
                    ['date' => '2026-01-08', 'hours' => 6],
                ],
            ])
            ->assertNotified();

        $this->assertSame(3, TqcDailyCheck::query()->count());
        $this->assertSame(
            770,
            TqcDailyCheck::query()->whereDate('check_date', '2026-01-05')->sole()->qty_check,
        );
        $this->assertSame(
            660,
            TqcDailyCheck::query()->whereDate('check_date', '2026-01-08')->sole()->qty_check,
        );

        // Tanggal yang sudah tercatat tidak ditimpa.
        $existing = TqcDailyCheck::query()->whereDate('check_date', '2026-01-06')->sole();
        $this->assertSame(960, $existing->qty_check);
        $this->assertSame(TqcDailyCheck::ORIGIN_FILE, $existing->origin);
    }

    public function test_period_fields_generate_the_date_rows(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ListTqcDailyChecks::class)
            ->mountAction('addPeriod')
            ->set('mountedActions.0.data.date_from', '2026-01-05')
            ->set('mountedActions.0.data.date_to', '2026-01-09')
            ->set('mountedActions.0.data.weekdays', [1, 2, 3])
            ->set('mountedActions.0.data.hours', 6)
            ->assertSet('mountedActions.0.data.days', [
                ['date' => '2026-01-05', 'hours' => 6],
                ['date' => '2026-01-06', 'hours' => 6],
                ['date' => '2026-01-07', 'hours' => 6],
            ]);
    }

    public function test_generated_period_can_be_saved_as_production_days(): void
    {
        $admin = User::factory()->admin()->create();
        $cell = Cell::query()->where('name', 'F1-1')->sole();
        $model = Model::query()->where('name', 'GALAXY 8 M')->sole();

        $this->actingAs($admin);

        Livewire::test(ListTqcDailyChecks::class)
            ->mountAction('addPeriod')
            ->set('mountedActions.0.data.cell_id', $cell->id)
            ->set('mountedActions.0.data.model_id', $model->id)
            ->set('mountedActions.0.data.target_per_hour', 120)
            ->set('mountedActions.0.data.date_from', '2026-01-05')
            ->set('mountedActions.0.data.date_to', '2026-01-07')
            ->set('mountedActions.0.data.weekdays', [1, 2, 3])
            ->set('mountedActions.0.data.hours', 6)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame(3, TqcDailyCheck::query()->count());
        $this->assertSame(2160, (int) TqcDailyCheck::query()->sum('qty_check'));
        $this->assertSame(720, TqcDailyCheck::query()->first()->qty_check);
        $this->assertSame(
            TqcDailyCheck::ORIGIN_MANUAL,
            TqcDailyCheck::query()->first()->origin,
        );
    }

    public function test_add_period_skips_a_date_that_already_runs_another_model(): void
    {
        $admin = User::factory()->admin()->create();
        $cell = Cell::query()->where('name', 'F1-1')->sole();
        $galaxy = Model::query()->where('name', 'GALAXY 8 M')->sole();
        $duramo = Model::query()->where('name', 'DURAMO SL2 M')->sole();

        TqcDailyCheck::query()->create([
            'check_date' => '2026-01-07',
            'cell_id' => $cell->id,
            'model_id' => $duramo->id,
            'target_per_hour' => 120,
            'hours' => 8,
            'origin' => TqcDailyCheck::ORIGIN_MANUAL,
        ]);

        $this->actingAs($admin);

        Livewire::test(ListTqcDailyChecks::class)
            ->callAction('addPeriod', [
                'cell_id' => $cell->id,
                'model_id' => $galaxy->id,
                'target_per_hour' => 120,
                'days' => [
                    ['date' => '2026-01-07', 'hours' => 8],
                ],
            ]);

        $this->assertSame(1, TqcDailyCheck::query()->count());
        $this->assertSame(0, TqcDailyCheck::query()->where('model_id', $galaxy->id)->count());
    }

    public function test_calendar_view_shows_related_tqc_data(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $check = $this->importedDay($admin);

        $this->get('/admin/tqc-daily-checks/'.$check->id)
            ->assertOk()
            ->assertSee('Penyebut TQC')
            ->assertSee('Data TQC terkait')
            ->assertSee('960');

        Livewire::test(TqcInspectionsRelationManager::class, [
            'ownerRecord' => $check,
            'pageClass' => ViewTqcDailyCheck::class,
        ])
            ->assertSuccessful()
            ->assertDontSee('Jam mulai')
            ->assertSee('Assembly');

        Livewire::test(TqcDefectsRelationManager::class, [
            'ownerRecord' => $check,
            'pageClass' => ViewTqcDailyCheck::class,
        ])
            ->assertSuccessful()
            ->assertSee('LINE UP')
            ->assertSee('HEEL HEIGHT');
    }

    public function test_calendar_view_only_shows_data_for_its_own_date(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $check = $this->importedDay($admin);

        $otherDay = TqcDailyCheck::query()->create([
            'check_date' => '2026-01-05',
            'cell_id' => $check->cell_id,
            'model_id' => $check->model_id,
            'target_per_hour' => 120,
            'hours' => 8,
            'origin' => TqcDailyCheck::ORIGIN_MANUAL,
        ]);

        Livewire::test(TqcDefectsRelationManager::class, [
            'ownerRecord' => $otherDay,
            'pageClass' => ViewTqcDailyCheck::class,
        ])->assertSuccessful()->assertDontSee('LINE UP');

        Livewire::test(TqcInspectionsRelationManager::class, [
            'ownerRecord' => $otherDay,
            'pageClass' => ViewTqcDailyCheck::class,
        ])->assertSuccessful()->assertDontSee('Assembly');
    }

    public function test_calendar_defect_tab_shows_import_and_manual_origin(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $check = $this->importedDay($admin);
        $inspection = TqcInspection::query()->orderBy('time_start')->firstOrFail();

        Livewire::test(ListTqcInspections::class)
            ->callAction('createDefect', [
                'inspected_date' => '2026-01-02',
                'time_start' => '07:00:00',
                'cell_id' => $inspection->cell_id,
                'purchase_order_id' => $inspection->purchase_order_id,
                'seq' => 1,
                'defect_name' => 'LEBIH LEM',
                'defect_code' => 'C001',
                'qty' => 1,
            ])
            ->assertHasNoActionErrors();

        Livewire::test(TqcDefectsRelationManager::class, [
            'ownerRecord' => $check,
            'pageClass' => ViewTqcDailyCheck::class,
        ])
            ->assertSuccessful()
            ->assertSee('Impor')
            ->assertSee('Manual');
    }

    public function test_tqc_time_is_displayed_as_actual_hour(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $inspection = $this->importedInspection($admin);

        $this->assertSame('07:00:00', $inspection->time_start);

        Livewire::test(ListTqcInspections::class)
            ->assertSuccessful()
            ->assertSee('07:00')
            ->assertDontSee('07:00:00')
            ->assertDontSee('Jam mulai')
            ->assertDontSee('Jam akhir');
    }

    public function test_erp_shift_code_is_displayed_as_actual_hour(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $path = tempnam(sys_get_temp_dir(), 'tqc').'.csv';
        file_put_contents($path, implode("\r\n", [
            'Date,Time,Building,Cell,Model,Article,PO,Seq,Destination,Category,Defect Name,Defect',
            '20260917,A007,F1,F1-13,DURAMO SL2 M,IH8218,0903397258,1,U.S.A,Assembly,Midsole to Upper,1',
        ]));

        $inspection = app(TqcImportService::class)
            ->import($path, 'shift.csv', $admin)
            ->inspections()
            ->sole();

        $this->assertSame('A007', $inspection->time_start);

        Livewire::test(ListTqcInspections::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords($inspection->defects()->get())
            ->assertSee('07:00')
            ->assertDontSee('A007');
    }

    public function test_flat_data_tqc_page_lists_and_edits_defects(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $inspection = $this->importedInspection($admin);
        $defect = $inspection->defects()->sole();

        Livewire::test(ListTqcInspections::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$defect])
            ->callTableAction('edit', $defect, data: [
                'defect_name' => 'LINE UP',
                'defect_code' => 'D001',
                'qty' => 9,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(9, (int) $defect->refresh()->qty);
        $this->assertDatabaseHas('activity_log', [
            'subject_type' => TqcDefect::class,
            'event' => 'updated',
        ]);
    }

    public function test_admin_can_add_manual_defect_with_origin(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $cell = Cell::query()->where('name', 'F1-1')->sole();
        $order = PurchaseOrder::query()->where('po_number', '902069753')->sole();

        Livewire::test(ListTqcInspections::class)
            ->callAction('createDefect', [
                'inspected_date' => '2026-01-05',
                'time_start' => 'A007',
                'cell_id' => $cell->id,
                'purchase_order_id' => $order->id,
                'seq' => 0,
                'category' => 'Assembly',
                'defect_name' => 'LEBIH LEM',
                'defect_code' => 'C001',
                'qty' => 3,
            ])
            ->assertHasNoActionErrors();

        $inspection = TqcInspection::query()->sole();
        $defect = TqcDefect::query()->sole();

        $this->assertNull($inspection->tqc_import_id);
        $this->assertSame('A007', $inspection->time_start);
        $this->assertSame(TqcDefect::ORIGIN_MANUAL, $defect->origin);
        $this->assertSame(3, $defect->qty);
        $this->assertDatabaseHas('activity_log', [
            'subject_type' => TqcDefect::class,
            'event' => 'created',
        ]);
    }

    public function test_manual_defect_attaches_to_existing_import_inspection(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $import = $this->importFile(
            $admin,
            'manual-attach.csv',
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
        );

        $inspection = $import->inspections()->sole();

        Livewire::test(ListTqcInspections::class)
            ->callAction('createDefect', [
                'inspected_date' => '2026-01-02',
                'time_start' => '07:00:00',
                'cell_id' => $inspection->cell_id,
                'purchase_order_id' => $inspection->purchase_order_id,
                'seq' => 1,
                'defect_name' => 'LINE UP',
                'defect_code' => 'D001',
                'qty' => 5,
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(1, TqcInspection::query()->count());
        $this->assertSame(1, TqcDefect::query()->count());
        $this->assertSame(7, (int) TqcDefect::query()->value('qty'));
        $this->assertSame(TqcDefect::ORIGIN_IMPORT, TqcDefect::query()->sole()->origin);
    }

    public function test_auditor_can_not_open_tqc_data(): void
    {
        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)->get('/admin/tqc-inspections')->assertForbidden();
    }

    public function test_coverage_widget_is_not_rendered(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get('/admin/tqc-daily-checks')
            ->assertOk()
            ->assertDontSee('Cakupan penyebut bulan ini')
            ->assertDontSee('Tanggal bolong');
    }

    public function test_admin_can_delete_import_with_its_tqc_data_and_calendar(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $import = $this->importFile($admin, 'hapus.csv', '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960');

        $this->assertSame(1, TqcInspection::query()->count());
        $this->assertSame(1, TqcDefect::query()->count());
        $this->assertSame(1, TqcDailyCheck::query()->count());

        Livewire::test(ListTqcImports::class)
            ->callTableAction('delete', $import)
            ->assertHasNoTableActionErrors();

        $this->assertSame(0, TqcImport::query()->count());
        $this->assertSame(0, TqcInspection::query()->count());
        $this->assertSame(0, TqcDefect::query()->count());
        $this->assertSame(0, TqcDailyCheck::query()->count());

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'tqc',
            'description' => 'Hapus impor TQC',
        ]);
    }

    public function test_deleting_import_keeps_manual_calendar_row(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $import = $this->importFile($admin, 'manual.csv', '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960');

        TqcDailyCheck::query()->sole()->update(['origin' => TqcDailyCheck::ORIGIN_MANUAL]);

        $import->delete();

        $this->assertSame(0, TqcInspection::query()->count());
        $this->assertSame(1, TqcDailyCheck::query()->count());
        $this->assertSame(TqcDailyCheck::ORIGIN_MANUAL, TqcDailyCheck::query()->sole()->origin);
    }

    public function test_deleting_import_keeps_calendar_still_used_by_another_import(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $first = $this->importFile($admin, 'shift-1.csv', '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960');
        $this->importFile($admin, 'shift-2.csv', '02 Januari 2026,07:00,08:00,F1-1,902069753,2,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960');

        $this->assertSame(2, TqcInspection::query()->count());
        $this->assertSame(1, TqcDailyCheck::query()->count());

        $first->delete();

        $this->assertSame(1, TqcInspection::query()->count());
        $this->assertSame(1, TqcDailyCheck::query()->count());
    }

    private function importFile(User $admin, string $fileName, string ...$rows): TqcImport
    {
        $path = tempnam(sys_get_temp_dir(), 'tqc').'.csv';
        file_put_contents($path, implode("\r\n", array_merge([self::HEADER], $rows))."\r\n");

        return app(TqcImportService::class)->import($path, $fileName, $admin);
    }

    private function importedInspection(User $admin): TqcInspection
    {
        $path = tempnam(sys_get_temp_dir(), 'tqc').'.csv';
        file_put_contents($path, implode("\r\n", [
            self::HEADER,
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
        ])."\r\n");

        return app(TqcImportService::class)->import($path, 'edit.csv', $admin)->inspections()->sole();
    }

    private function importedDay(User $admin): TqcDailyCheck
    {
        $path = tempnam(sys_get_temp_dir(), 'tqc').'.csv';
        file_put_contents($path, implode("\r\n", [
            self::HEADER,
            '02 Januari 2026,07:00,08:00,F1-1,902069753,1,Assembly,APPEARANCE,LINE UP,,,ID9474,,D001,2,960',
            '02 Januari 2026,09:00,15:00,F1-1,902069753,1,Assembly,APPEARANCE,HEEL HEIGHT,,,ID9474,,D002,1,960',
        ])."\r\n");

        app(TqcImportService::class)->import($path, 'view.csv', $admin);

        return TqcDailyCheck::query()->sole();
    }
}
