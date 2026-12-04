<?php

namespace Tests\Feature\Dashboard;

use App\Models\Area;
use App\Models\Article;
use App\Models\Cell;
use App\Models\CtqType;
use App\Models\DashboardSetting;
use App\Models\Model as ProductionModel;
use App\Models\ModelCell;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\RqcItem;
use App\Models\User;
use App\Services\RqcInspectionService;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardRqcTest extends TestCase
{
    use RefreshDatabase;

    protected PurchaseOrder $purchaseOrder;

    protected Area $assembly;

    protected Area $stitching;

    protected Cell $cell;

    protected ModelProcess $assemblyProcess;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);

        $this->purchaseOrder = PurchaseOrder::query()->where('po_number', '902069753')->firstOrFail();
        $this->assembly = Area::query()->where('name', 'Assembly')->firstOrFail();
        $this->stitching = Area::query()->where('name', 'Stitching')->firstOrFail();
        $this->cell = Cell::query()->where('name', 'F1-1')->firstOrFail();
        $this->assemblyProcess = ModelProcess::query()
            ->where('model_id', $this->purchaseOrder->model_id)
            ->where('area_id', $this->assembly->id)
            ->firstOrFail();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/dashboard/rqc')->assertRedirect(route('login'));
        $this->get('/dashboard/tqc')->assertRedirect(route('login'));
        $this->get('/dashboard/ctq/1')->assertRedirect(route('login'));
    }

    public function test_roving_is_redirected_to_the_rqc_input_page(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $this->actingAs($roving)
            ->get('/dashboard')
            ->assertRedirect(route('rqc.index'));

        $this->actingAs($roving)
            ->get('/dashboard/rqc')
            ->assertRedirect(route('rqc.index'));
    }

    public function test_auditor_sees_the_model_dashboard(): void
    {
        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('filters.resolved_period', 'daily')
                ->where('tqc.available', false)
                ->has('filterOptions.models')
                ->has('rqc')
                ->has('tqc')
                ->has('dailySeries')
                ->has('weeklySeries')
                ->has('rqcAreas')
                ->has('tqcAreas')
            );
    }

    public function test_default_range_uses_the_setting_when_no_data_exists(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 10:00:00'));

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard')
            ->assertInertia(fn ($page) => $page
                ->where('filters.date_from', '2026-10-17')
                ->where('filters.date_to', '2026-11-15')
                ->where('filters.range', 'all')
                ->where('selection.range_label', 'Semua tanggal')
                ->where('filters.period', 'auto')
                ->where('filters.resolved_period', 'daily')
            );
    }

    public function test_default_range_covers_every_available_date(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 10:00:00'));

        $roving = User::factory()->assignedToAllModels()->create();

        $this->createSession('2026-10-01', RqcInspection::MORNING, $roving, [
            'LINE UP' => 2,
        ]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?model_id='.$this->purchaseOrder->model_id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.date_from', '2026-10-01')
                ->where('filters.date_to', '2026-11-15')
                ->where('filters.range', 'all')
                ->where('selection.range_label', 'Semua tanggal')
                ->where('rqc.sample', 20)
                ->where('rqc.defect', 2)
            );
    }

    public function test_invalid_filters_fall_back_to_defaults(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 10:00:00'));

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?date_from=2026-13-01&date_to=abc&period=yearly&model_id=x&cell_id=-2&area_id=x&checking_time=sore')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.date_from', '2026-10-17')
                ->where('filters.date_to', '2026-11-15')
                ->where('filters.range', 'all')
                ->where('filters.period', 'auto')
                ->where('filters.model_id', null)
                ->where('filters.cell_id', null)
                ->where('filters.area_id', null)
                ->where('filters.checking_time', null)
            );
    }

    public function test_summary_uses_qty_check_as_sample_and_defect_sum(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $this->createSession('2026-11-02', RqcInspection::MORNING, $roving, [
            'LINE UP' => 3,
            'HEEL HEIGHT' => 2,
        ]);
        $this->createSession('2026-11-02', RqcInspection::AFTERNOON, $roving);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?'.http_build_query([
                'date_from' => '2026-11-02',
                'date_to' => '2026-11-02',
                'period' => 'daily',
            ]))
            ->assertInertia(fn ($page) => $page
                ->where('rqc.sessions', 2)
                ->where('rqc.sample', 40)
                ->where('rqc.defect', 5)
                ->where('rqc.defect_rate', 0.125)
                ->where('rqc.pass_rate', 0.875)
                ->where('rqc.threshold', 0.2)
            );
    }

    public function test_inactive_process_items_are_excluded_from_dashboard_totals(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $this->createSession('2026-11-02', RqcInspection::MORNING, $roving, [
            'LINE UP' => 2,
        ]);
        $this->createSession('2026-11-02', RqcInspection::AFTERNOON, $roving, [], null, $this->stitching);

        // Proses Assembly dinonaktifkan setelah punya riwayat: item lamanya
        // tetap tersimpan, tetapi tidak boleh menambah total dashboard.
        $this->assemblyProcess->update(['is_active' => false]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?'.http_build_query([
                'model_id' => $this->purchaseOrder->model_id,
                'date_from' => '2026-11-02',
                'date_to' => '2026-11-02',
                'period' => 'daily',
            ]))
            ->assertInertia(fn ($page) => $page
                ->where('rqc.sessions', 1)
                ->where('rqc.sample', 20)
                ->where('rqc.defect', 0)
                ->where('rqc.pass_rate', 1)
                ->has('rqcAreas', 1)
                ->where('rqcAreas.0.name', 'Stitching')
                ->where('rqcAreas.0.sample', 20)
                ->where('rqcAreas.0.defect', 0)
                ->where('dailySeries.0.sample', 20)
                ->where('dailySeries.0.defect', 0)
            );
    }

    public function test_dashboard_process_filter_narrows_totals_and_exposes_focus(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $this->createSession('2026-11-02', RqcInspection::MORNING, $roving, [
            'LINE UP' => 2,
        ]);
        $this->createSession('2026-11-02', RqcInspection::AFTERNOON, $roving, [
            'Jahitan terputus/jahitan tidak di kunci' => 1,
        ], null, $this->stitching);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?'.http_build_query([
                'model_id' => $this->purchaseOrder->model_id,
                'date_from' => '2026-11-02',
                'date_to' => '2026-11-02',
                'period' => 'daily',
                'process_id' => $this->assemblyProcess->id,
            ]))
            ->assertInertia(fn ($page) => $page
                ->where('rqc.sample', 20)
                ->where('rqc.defect', 2)
                ->where('focus.process.id', $this->assemblyProcess->id)
                ->where('focus.process.name', $this->assemblyProcess->name)
            );
    }

    public function test_focused_defect_limits_daily_series_to_dates_where_it_was_found(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $lineUp = $this->assemblyProcess->defects()->where('name', 'LINE UP')->firstOrFail();

        $this->createSession('2026-11-02', RqcInspection::MORNING, $roving, [
            'LINE UP' => 2,
        ]);
        $this->createSession('2026-11-03', RqcInspection::MORNING, $roving, [
            'HEEL HEIGHT' => 3,
        ]);
        $this->createSession('2026-11-04', RqcInspection::MORNING, $roving);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard/rqc?'.http_build_query([
                'model_id' => $this->purchaseOrder->model_id,
                'date_from' => '2026-11-02',
                'date_to' => '2026-11-04',
                'period' => 'daily',
                'defect_id' => $lineUp->id,
            ]))
            ->assertInertia(fn ($page) => $page
                ->where('consistency.sample', 20)
                ->where('consistency.defect', 2)
                ->where('consistency.pass_rate', 0.9)
                ->has('dailySeries', 3)
                ->where('dailySeries.0.sample', 20)
                ->where('dailySeries.0.defect', 2)
                ->where('dailySeries.1.sample', 0)
                ->where('dailySeries.2.sample', 0)
            );
    }

    public function test_daily_percentages_are_not_averaged(): void
    {
        $this->createSession('2026-11-02', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create());
        $this->createSession('2026-11-03', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 10,
        ]);
        $this->createSession('2026-11-03', RqcInspection::AFTERNOON, User::factory()->assignedToAllModels()->create(), [
            'HEEL HEIGHT' => 10,
        ]);
        $this->createSession('2026-11-03', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 10,
        ], Cell::query()->where('name', 'F1-2')->firstOrFail());

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?date_from=2026-11-02&date_to=2026-11-03&period=daily')
            ->assertInertia(function ($page) {
                $page
                    ->where('rqc.sessions', 4)
                    ->where('rqc.sample', 80)
                    ->where('rqc.defect', 30)
                    ->where('rqc.pass_rate', 0.625)
                    ->has('dailySeries', 2)
                    ->where('dailySeries.0.combined_pass_rate', 1)
                    ->where('dailySeries.1.combined_pass_rate', 0.5);
            });
    }

    public function test_weekly_mode_ignores_saturday(): void
    {
        $this->travelTo(Carbon::parse('2026-11-09 10:00:00'));

        $this->createSession('2026-11-02', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 2,
        ]);
        $this->createSession('2026-11-07', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 5,
        ]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?date_from=2026-11-02&date_to=2026-11-08&period=weekly')
            ->assertInertia(fn ($page) => $page
                ->where('rqc.sessions', 1)
                ->where('rqc.defect', 2)
                ->where('rqc.threshold', 0.05)
                ->has('weeklySeries', 2)
                ->where('weeklySeries.0.key', '2026-11-01')
                ->where('weeklySeries.0.label', 'Week 1')
                ->where('weeklySeries.0.month', 'Nov')
                ->where('weeklySeries.0.start', '2026-11-01')
                ->where('weeklySeries.0.end', '2026-11-07')
                ->where('weeklySeries.0.sessions', 1)
                ->where('weeklySeries.0.defect', 2)
                ->where('weeklySeries.0.sample', 20)
                ->where('weeklySeries.1.key', '2026-11-08')
                ->where('weeklySeries.1.label', 'Week 2')
                ->where('weeklySeries.1.sample', 0)
            );
    }

    public function test_auto_period_follows_range_length(): void
    {
        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get('/dashboard?date_from=2026-10-01&date_to=2026-10-31')
            ->assertInertia(fn ($page) => $page->where('filters.resolved_period', 'daily'));

        $this->actingAs($auditor)
            ->get('/dashboard?date_from=2026-10-01&date_to=2026-11-01')
            ->assertInertia(fn ($page) => $page->where('filters.resolved_period', 'weekly'));

        $this->actingAs($auditor)
            ->get('/dashboard?date_from=2026-01-01&date_to=2026-05-01')
            ->assertInertia(fn ($page) => $page->where('filters.resolved_period', 'monthly'));
    }

    public function test_model_cell_and_po_filters_are_applied(): void
    {
        $otherCell = Cell::query()->where('name', 'F1-2')->firstOrFail();

        $this->createSession('2026-11-02', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 4,
        ]);
        $this->createSession('2026-11-02', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 6,
        ], $otherCell);
        $this->createSession('2026-11-02', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create(), [], null, $this->stitching);

        $query = http_build_query([
            'date_from' => '2026-11-02',
            'date_to' => '2026-11-02',
            'period' => 'daily',
            'model_id' => $this->purchaseOrder->model_id,
            'cell_id' => $otherCell->id,
            'purchase_order_id' => $this->purchaseOrder->id,
        ]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?'.$query)
            ->assertInertia(fn ($page) => $page
                ->where('filters.cell_id', $otherCell->id)
                ->where('rqc.sessions', 1)
                ->where('rqc.defect', 6)
            );
    }

    public function test_rqc_page_lists_areas_and_area_detail_including_zero_defects(): void
    {
        $this->createSession('2026-11-02', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 3,
            'HEEL HEIGHT' => 2,
        ]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard/rqc?date_from=2026-11-02&date_to=2026-11-02&period=daily')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard/Rqc')
                ->where('model.name', 'GALAXY 8 M')
                ->has('areas', 2)
                ->where('areas.0.name', 'Assembly')
                ->where('areas.1.name', 'Stitching')
                ->where('selectedArea.name', 'Assembly')
                ->where('consistency.sample', 20)
                ->where('consistency.defect', 5)
                ->where('consistency.pass_rate', 0.75)
                ->where('processRates.0.name', 'Back height/ Quarter')
                ->where('processRates.0.defect', 5)
                ->where('processRates.0.sample', 20)
                ->where('defectRates.0.name', 'LINE UP')
                ->where('defectRates.0.qty', 3)
                ->where('defectRates.1.name', 'HEEL HEIGHT')
                ->where('defectRates.1.qty', 2)
                ->where('qtyChecking.0.value', 'MORNING')
                ->where('qtyChecking.0.sample', 20)
                ->where('qtyChecking.0.defect', 5)
                ->where('qtyChecking.1.value', 'AFTERNOON')
                ->where('qtyChecking.1.sample', 0)
                ->where('dailySeries.0.pass_rate', 0.75)
            );
    }

    public function test_rqc_page_area_and_checking_time_filters_change_the_denominator(): void
    {
        $this->createSession('2026-11-02', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 3,
        ]);
        $this->createSession('2026-11-02', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create(), [], null, $this->stitching);

        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get('/dashboard/rqc?date_from=2026-11-02&date_to=2026-11-02&period=daily&area_id='.$this->stitching->id)
            ->assertInertia(fn ($page) => $page
                ->where('selectedArea.name', 'Stitching')
                ->where('consistency.sample', 20)
                ->where('consistency.defect', 0)
                ->where('processRates.0.name', 'Stitching')
                ->has('defectRates', 0)
            );

        $this->actingAs($auditor)
            ->get('/dashboard/rqc?date_from=2026-11-02&date_to=2026-11-02&period=daily&area_id='.$this->assembly->id.'&checking_time=AFTERNOON')
            ->assertInertia(fn ($page) => $page
                ->where('filters.checking_time', 'AFTERNOON')
                ->where('consistency.sample', 0)
                ->where('consistency.pass_rate', null)
                ->where('qtyChecking.0.sample', 0)
                ->where('qtyChecking.1.sample', 0)
            );
    }

    public function test_tqc_uses_calendar_denominator_and_master_pass_rate(): void
    {
        $this->createSession('2026-11-02', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 5,
        ]);
        $this->createTqc('2026-11-02', defect: 96, sample: 960);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?date_from=2026-11-02&date_to=2026-11-02&period=daily')
            ->assertInertia(fn ($page) => $page
                ->where('tqc.available', true)
                ->where('tqc.defect', 96)
                ->where('tqc.sample', 960)
                ->where('tqc.defect_rate', 0.1)
                ->where('tqc.pass_rate', 0.9)
                ->where('totalPassRate', 0.825)
                ->where('dailySeries.0.combined_sample', 980)
                ->where('dailySeries.0.combined_defect', 101)
                ->where('dailySeries.0.combined_pass_rate', fn ($value) => abs($value - 0.8969387755102041) < 0.0000001)
                ->has('tqcAreas', 1)
                ->where('tqcAreas.0.name', 'Assembly')
                ->where('tqcAreas.0.top_defects.0.qty', 96)
            );
    }

    public function test_ctq_type_filter_narrows_rqc_items_only(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $appearance = $this->createSession('2026-11-02', RqcInspection::MORNING, $roving, [
            'LINE UP' => 3,
        ]);
        $function = $this->createSession('2026-11-02', RqcInspection::AFTERNOON, $roving, [
            'HEEL HEIGHT' => 2,
        ]);

        DB::table('rqc_items')
            ->where('rqc_inspection_id', $appearance->id)
            ->update(['ctq_type_id' => CtqType::query()->where('name', 'APPEARANCE')->value('id')]);
        DB::table('rqc_items')
            ->where('rqc_inspection_id', $function->id)
            ->update(['ctq_type_id' => CtqType::query()->where('name', 'FUNCTION')->value('id')]);

        ModelProcess::query()->create([
            'model_id' => $this->purchaseOrder->model_id,
            'area_id' => Area::query()->where('name', 'Cutting')->value('id'),
            'ctq_type_id' => CtqType::query()->where('name', 'FUNCTION')->value('id'),
            'name' => 'Function check',
            'qty_check_default' => 20,
            'sort_order' => 3,
            'is_active' => true,
        ]);

        $this->createTqcWithDefects('2026-11-02', [
            'APPEARANCE' => 96,
            'FUNCTION' => 14,
        ], 960);

        $auditor = User::factory()->auditor()->create();
        $appearanceId = CtqType::query()->where('name', 'APPEARANCE')->value('id');
        $functionId = CtqType::query()->where('name', 'FUNCTION')->value('id');

        $this->actingAs($auditor)
            ->get('/dashboard?date_from=2026-11-02&date_to=2026-11-02&period=daily&ctq_type_id='.$appearanceId)
            ->assertInertia(fn ($page) => $page
                ->where('filters.ctq_type_id', $appearanceId)
                ->where('rqc.sample', 20)
                ->where('rqc.defect', 3)
                ->where('rqc.pass_rate', 0.85)
                ->where('tqc.defect', 110)
                ->where('tqc.sample', 960)
                ->where('tqc.pass_rate', fn ($value) => abs($value - (1 - 110 / 960)) < 0.0000001)
                ->where('totalPassRate', fn ($value) => abs($value - ((0.85 + (1 - 110 / 960)) / 2)) < 0.0000001)
                ->has('filterOptions.ctq_types', 2)
                ->where('filterOptions.ctq_types', fn ($types) => collect($types)->pluck('name')->all() === ['APPEARANCE', 'FUNCTION'])
            );

        $this->actingAs($auditor)
            ->get('/dashboard?date_from=2026-11-02&date_to=2026-11-02&period=daily&ctq_type_id='.$functionId)
            ->assertInertia(fn ($page) => $page
                ->where('rqc.sample', 20)
                ->where('rqc.defect', 2)
                ->where('rqc.pass_rate', 0.9)
                // TQC tidak punya dimensi tipe CTQ, jadi tetap utuh.
                ->where('tqc.defect', 110)
                ->where('tqc.sample', 960)
                ->where('totalPassRate', fn ($value) => abs($value - ((0.9 + (1 - 110 / 960)) / 2)) < 0.0000001)
                ->where('tqcAreas.0.top_defects.0.qty', 96)
            );
    }

    public function test_tqc_area_panel_limits_rows_and_aggregates_the_rest(): void
    {
        DashboardSetting::query()->firstOrFail()->update(['panel_row_limit' => 1]);

        $this->createTqcWithDefects('2026-11-02', [
            'A' => 1,
            'B' => 2,
            'C' => 3,
        ], 960);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?'.http_build_query([
                'date_from' => '2026-11-02',
                'date_to' => '2026-11-02',
                'period' => 'daily',
            ]))
            ->assertInertia(fn ($page) => $page
                ->has('tqcAreas.0.top_defects', 1)
                ->where('tqcAreas.0.top_defects.0.qty', 3)
                ->where('tqcAreas.0.other.qty', 3)
                ->where('tqcAreas.0.other.count', 2)
            );
    }

    public function test_tqc_ignores_the_ctq_type_filter_on_the_tqc_page(): void
    {
        $this->createTqcWithDefects('2026-11-02', [
            'APPEARANCE' => 96,
            'FUNCTION' => 14,
        ], 960);

        $appearanceId = CtqType::query()->where('name', 'APPEARANCE')->value('id');

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard/tqc?date_from=2026-11-02&date_to=2026-11-02&period=daily&ctq_type_id='.$appearanceId)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('tqc.defect', 110)
                ->where('tqc.sample', 960)
                ->where('tqc.pass_rate', fn ($value) => abs($value - (1 - 110 / 960)) < 0.0000001)
                ->has('defects', 2)
                ->where('defects.0.name', 'Defect APPEARANCE')
                ->where('defects.0.qty', 96)
                ->where('defects.0.rate', fn ($value) => abs($value - (96 / 960)) < 0.0000001)
                ->where('defects.1.name', 'Defect FUNCTION')
                ->where('defects.1.qty', 14)
            );
    }

    public function test_cell_filter_options_only_list_cells_used_by_the_model(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        // Cell dari sesi RQC model ini (F1-1).
        $this->createSession('2026-11-02', RqcInspection::MORNING, $roving);

        // Cell dari inspeksi TQC yang diimpor untuk model ini (F2-1).
        $tqcCell = Cell::query()->where('name', 'F2-1')->firstOrFail();
        $importId = DB::table('tqc_imports')->insertGetId([
            'user_id' => User::factory()->create()->id,
            'file_name' => 'tqc-2026-11-02.csv',
            'status' => 'completed',
            'rows_read' => 1,
            'imported_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tqc_inspections')->insert([
            'tqc_import_id' => $importId,
            'inspected_date' => '2026-11-02',
            'time_start' => '08:00:00',
            'cell_id' => $tqcCell->id,
            'purchase_order_id' => $this->purchaseOrder->id,
            'seq' => 1,
            'category' => 'Assembly',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Kalender produksi saja tidak dianggap relasi ke model (F2-2).
        $calendarCell = Cell::query()->where('name', 'F2-2')->firstOrFail();
        DB::table('tqc_daily_checks')->insert([
            'check_date' => '2026-11-02',
            'cell_id' => $calendarCell->id,
            'model_id' => $this->purchaseOrder->model_id,
            'target_per_hour' => 120,
            'hours' => 8,
            'qty_check' => 960,
            'origin' => 'manual',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?model_id='.$this->purchaseOrder->model_id)
            ->assertInertia(fn ($page) => $page
                ->where(
                    'filterOptions.cells',
                    fn ($cells) => collect($cells)->pluck('name')->all() === ['F1-1', 'F2-1'],
                )
            );
    }

    public function test_cell_filter_options_include_cells_from_article_mapped_tqc(): void
    {
        // Model dashboard: Galaxy. TQC diimpor di bawah PO Duramo, tetapi
        // artikelnya dipetakan ke Galaxy.
        $article = Article::query()->create(['code' => 'MAP-1']);
        ProductionModel::query()->findOrFail($this->purchaseOrder->model_id)
            ->articles()
            ->attach($article);

        $duramoOrder = PurchaseOrder::query()->where('po_number', 'MTF-0046039874')->firstOrFail();
        $tqcCell = Cell::query()->where('name', 'F2-2')->firstOrFail();

        $importId = DB::table('tqc_imports')->insertGetId([
            'user_id' => User::factory()->create()->id,
            'file_name' => 'tqc-map.csv',
            'status' => 'completed',
            'rows_read' => 1,
            'imported_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tqc_inspections')->insert([
            'tqc_import_id' => $importId,
            'inspected_date' => '2026-11-02',
            'time_start' => '08:00:00',
            'cell_id' => $tqcCell->id,
            'purchase_order_id' => $duramoOrder->id,
            'article_id' => $article->id,
            'seq' => 1,
            'category' => 'Assembly',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?model_id='.$this->purchaseOrder->model_id)
            ->assertInertia(fn ($page) => $page
                ->where(
                    'filterOptions.cells',
                    fn ($cells) => collect($cells)->pluck('name')->all() === ['F2-2'],
                )
            );
    }

    public function test_cell_filter_options_follow_model_cell_assignments(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        // F1-1 punya data RQC, tetapi penugasan model menentukan tampil/tidak.
        $this->createSession('2026-11-02', RqcInspection::MORNING, $roving);

        $f11 = Cell::query()->where('name', 'F1-1')->firstOrFail();
        $f12 = Cell::query()->where('name', 'F1-2')->firstOrFail();

        ModelCell::query()->create([
            'model_id' => $this->purchaseOrder->model_id,
            'cell_id' => $f11->id,
            'is_active' => false,
        ]);
        ModelCell::query()->create([
            'model_id' => $this->purchaseOrder->model_id,
            'cell_id' => $f12->id,
            'is_active' => true,
        ]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?model_id='.$this->purchaseOrder->model_id)
            ->assertInertia(fn ($page) => $page
                ->where(
                    'filterOptions.cells',
                    fn ($cells) => collect($cells)->pluck('name')->all() === ['F1-2'],
                )
            );
    }

    public function test_dashboard_totals_ignore_hidden_cells(): void
    {
        $modelId = $this->purchaseOrder->model_id;
        $f11 = Cell::query()->where('name', 'F1-1')->firstOrFail();
        $f12 = Cell::query()->where('name', 'F1-2')->firstOrFail();

        $this->createSession('2026-11-02', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 2,
        ]);
        $this->createSession(
            '2026-11-02',
            RqcInspection::MORNING,
            User::factory()->assignedToAllModels()->create(),
            [],
            $f12,
        );

        ModelCell::query()->create(['model_id' => $modelId, 'cell_id' => $f11->id, 'is_active' => true]);
        ModelCell::query()->create(['model_id' => $modelId, 'cell_id' => $f12->id, 'is_active' => false]);

        // TQC: F1-1 punya defect, F1-2 punya defect tapi cell-nya disembunyikan.
        $this->createTqcWithDefects('2026-11-02', ['APPEARANCE' => 96], 960);

        $importId = DB::table('tqc_imports')->insertGetId([
            'user_id' => User::factory()->create()->id,
            'file_name' => 'tqc-f12.csv',
            'status' => 'completed',
            'rows_read' => 1,
            'imported_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $inspectionId = DB::table('tqc_inspections')->insertGetId([
            'tqc_import_id' => $importId,
            'inspected_date' => '2026-11-02',
            'time_start' => '08:00:00',
            'cell_id' => $f12->id,
            'purchase_order_id' => $this->purchaseOrder->id,
            'seq' => 1,
            'category' => 'Assembly',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tqc_defects')->insert([
            'tqc_inspection_id' => $inspectionId,
            'defect_name' => 'Defect F1-2',
            'qty' => 7,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tqc_daily_checks')->insert([
            'check_date' => '2026-11-02',
            'cell_id' => $f12->id,
            'model_id' => $modelId,
            'target_per_hour' => 120,
            'hours' => 8,
            'qty_check' => 960,
            'origin' => 'manual',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $auditor = User::factory()->auditor()->create();
        $range = '&date_from=2026-11-02&date_to=2026-11-02&period=daily';

        $this->actingAs($auditor)
            ->get('/dashboard?model_id='.$modelId.$range)
            ->assertInertia(fn ($page) => $page
                ->where('rqc.sample', 20)
                ->where('rqc.defect', 2)
                ->where('tqc.sample', 960)
                ->where('tqc.defect', 96)
            );

        // Semua cell dinonaktifkan: dashboard tidak boleh menampilkan data.
        ModelCell::query()->where('model_id', $modelId)->update(['is_active' => false]);

        $this->actingAs($auditor)
            ->get('/dashboard?model_id='.$modelId.$range)
            ->assertInertia(fn ($page) => $page
                ->where('rqc.sample', 0)
                ->where('rqc.pass_rate', null)
                ->where('tqc.sample', 0)
                ->where('tqc.available', false)
            );
    }

    public function test_immediate_action_page_lists_findings_per_defect_with_photos(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $inspection = $this->createSession('2026-11-02', RqcInspection::MORNING, $roving, [
            'LINE UP' => 2,
            'HEEL HEIGHT' => 1,
        ]);

        $item = RqcItem::query()
            ->where('rqc_inspection_id', $inspection->id)
            ->firstOrFail();
        $lineUp = $item->defects()
            ->whereHas('processDefect', fn ($query) => $query->where('name', 'LINE UP'))
            ->firstOrFail();
        $lineUp->update([
            'photo' => 'rqc/defect.jpg',
            'action_plan' => 'Ganti komponen',
            'photo_action_plan' => 'rqc/action.jpg',
        ]);

        $auditor = User::factory()->auditor()->create();
        $range = '?date_from=2026-11-02&date_to=2026-11-02&period=daily&model_id='
            .$this->purchaseOrder->model_id.'&area_id='.$this->assembly->id;

        $this->actingAs($auditor)
            ->get('/dashboard/rqc/immediate-action'.$range)
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard/ImmediateAction')
                ->has('rows', 2)
                ->has('filterOptions.defects')
                ->where('rows', function ($rows) {
                    $row = collect($rows)->firstWhere('defect', 'LINE UP');

                    return $row !== null
                        && $row['process'] === 'Back height/ Quarter'
                        && $row['qty_check'] === 20
                        && $row['qty_defect'] === 2
                        && abs($row['defect_rate'] - 0.1) < 1e-9
                        && $row['action_plan'] === 'Ganti komponen'
                        && $row['root_cause'] === 'Mesin tidak stabil'
                        && $row['stop_line_duration'] === '10 menit'
                        && str_contains((string) $row['photo_url'], 'rqc/defect.jpg')
                        && str_contains((string) $row['photo_action_plan_url'], 'rqc/action.jpg');
                })
            );

        $heelHeight = ProcessDefect::query()->where('name', 'HEEL HEIGHT')->firstOrFail();

        $this->actingAs($auditor)
            ->get('/dashboard/rqc/immediate-action'.$range.'&defect_id='.$heelHeight->id)
            ->assertInertia(fn ($page) => $page
                ->has('rows', 1)
                ->where('rows.0.defect', 'HEEL HEIGHT')
                ->where('rows.0.qty_defect', 1)
            );
    }

    public function test_ctq_type_process_opens_rqc_inline_with_the_same_rate(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        // Proses kedua di area yang sama supaya fokus proses benar-benar
        // menyempitkan angka, bukan sekadar menyempitkan area.
        $second = ModelProcess::query()->create([
            'model_id' => $this->purchaseOrder->model_id,
            'area_id' => $this->assembly->id,
            'ctq_type_id' => $this->assemblyProcess->ctq_type_id,
            'name' => 'Heel height check',
            'qty_check_default' => 20,
            'sort_order' => 5,
            'is_active' => true,
        ]);
        $defect = $second->defects()->create([
            'name' => 'HEEL HEIGHT',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->createSession('2026-11-02', RqcInspection::MORNING, $roving, [
            'LINE UP' => 2,
        ]);

        app(RqcInspectionService::class)->create([
            'inspected_date' => '2026-11-02',
            'checking_time' => RqcInspection::AFTERNOON,
            'cell_id' => $this->cell->id,
            'area_ids' => [$this->assembly->id],
            'purchase_order_id' => $this->purchaseOrder->id,
            'items' => [
                [
                    'model_process_id' => $second->id,
                    'defects' => [
                        [
                            'process_defect_id' => $defect->id,
                            'qty' => 1,
                            'action_plan' => 'Ganti komponen',
                            'root_cause' => 'Mesin tidak stabil',
                            'stop_line_duration' => '10 menit',
                            'corrective' => 'Kalibrasi ulang',
                        ],
                    ],
                    'root_cause' => 'Mesin tidak stabil',
                    'action_plan' => 'Ganti komponen',
                    'stop_line_duration' => '10 menit',
                    'corrective' => 'Kalibrasi ulang',
                ],
            ],
        ], $roving);

        $auditor = User::factory()->auditor()->create();
        $range = '?date_from=2026-11-02&date_to=2026-11-02&period=daily&model_id='.$this->purchaseOrder->model_id;

        $this->actingAs($auditor)
            ->get('/dashboard/ctq/'.$this->assemblyProcess->ctq_type_id.$range)
            ->assertInertia(fn ($page) => $page
                ->where('ctqType.areas.0.name', 'Assembly')
                ->where('ctqType.areas.0.processes', function ($processes) use ($second) {
                    $row = collect($processes)->firstWhere('id', $second->id);

                    return abs($row['defect_rate'] - 0.025) < 1e-9
                        && abs($row['pass_rate'] - 0.975) < 1e-9;
                })
            );

        $this->actingAs($auditor)
            ->get('/dashboard/rqc'.$range.'&area_id='.$this->assembly->id.'&process_id='.$second->id)
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard/Rqc')
                ->where('processFocus.name', 'Heel height check')
                ->where('selectedAreaId', $this->assembly->id)
                ->where('filters.process_id', $second->id)
                // Angka fokus proses harus sama dengan rate di halaman tipe CTQ.
                ->where('consistency.sample', 40)
                ->where('consistency.defect', 1)
                ->where('consistency.pass_rate', fn ($value) => abs($value - 0.975) < 1e-9)
                ->where('consistency.defect_rate', fn ($value) => abs($value - 0.025) < 1e-9)
                // Chart proses tetap memuat semua proses area.
                ->has('processRates', 2)
                // Qty checking ikut ter-scope ke proses: hanya defect Sore.
                ->where('qtyChecking.0.sample', 20)
                ->where('qtyChecking.0.defect', 0)
                ->where('qtyChecking.1.sample', 20)
                ->where('qtyChecking.1.defect', 1)
            );

        $this->actingAs($auditor)
            ->get('/dashboard/rqc'.$range.'&process_id=999999')
            ->assertInertia(fn ($page) => $page
                ->where('processFocus', null)
                ->where('filters.process_id', null)
                ->where('consistency.sample', 80)
                ->where('consistency.defect', 3)
            );
    }

    public function test_ctq_type_page_lists_processes_per_area_with_rates(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $this->createSession('2026-11-02', RqcInspection::MORNING, $roving, [
            'LINE UP' => 3,
        ]);

        $this->createSession('2026-11-02', RqcInspection::AFTERNOON, $roving, [
            'Jahitan terputus/jahitan tidak di kunci' => 1,
        ], area: $this->stitching);

        ModelProcess::query()->create([
            'model_id' => $this->purchaseOrder->model_id,
            'area_id' => Area::query()->where('name', 'Cutting')->value('id'),
            'ctq_type_id' => CtqType::query()->where('name', 'FUNCTION')->value('id'),
            'name' => 'Function check',
            'qty_check_default' => 20,
            'sort_order' => 3,
            'is_active' => true,
        ]);

        $appearanceId = CtqType::query()->where('name', 'APPEARANCE')->value('id');

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard/ctq/'.$appearanceId.'?date_from=2026-11-02&date_to=2026-11-02&period=daily&model_id='.$this->purchaseOrder->model_id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard/CtqType')
                ->where('ctqType.name', 'APPEARANCE')
                ->where('ctqType.sample', 40)
                ->where('ctqType.defect', 4)
                ->where('ctqType.pass_rate', 0.9)
                ->where('ctqType.defect_rate', 0.1)
                ->has('ctqType.areas', 2)
                ->where('ctqType.areas.0.name', 'Assembly')
                ->where('ctqType.areas.0.processes.0.name', 'Back height/ Quarter')
                ->where('ctqType.areas.0.processes.0.sample', 20)
                ->where('ctqType.areas.0.processes.0.defect', 3)
                ->where('ctqType.areas.0.processes.0.pass_rate', 0.85)
                ->where('ctqType.areas.0.processes.0.defect_rate', 0.15)
                ->where('ctqType.areas.1.name', 'Stitching')
                ->where('ctqType.areas.1.processes.0.name', 'Stitching')
                ->where('ctqType.areas.1.processes.0.pass_rate', 0.95)
                ->where('ctqType.areas.1.processes.0.defect_rate', 0.05)
            );
    }

    public function test_all_dates_range_spans_the_earliest_data_until_today(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $this->createSession('2026-11-02', RqcInspection::MORNING, $roving, [
            'LINE UP' => 3,
        ]);
        $this->createSession('2026-11-03', RqcInspection::MORNING, $roving, [
            'LINE UP' => 1,
        ]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?range=all&period=daily&model_id='.$this->purchaseOrder->model_id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.range', 'all')
                ->where('filters.date_from', '2026-11-02')
                ->where('selection.range_label', 'Semua tanggal')
                ->where('rqc.sample', 40)
                ->where('rqc.defect', 4)
            );
    }

    public function test_ctq_type_page_all_dates_range_counts_every_session(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $appearanceId = CtqType::query()->where('name', 'APPEARANCE')->value('id');

        $this->createSession('2026-11-02', RqcInspection::MORNING, $roving, [
            'LINE UP' => 3,
        ]);
        $this->createSession('2026-11-03', RqcInspection::MORNING, $roving, [
            'LINE UP' => 1,
        ]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard/ctq/'.$appearanceId.'?range=all&model_id='.$this->purchaseOrder->model_id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard/CtqType')
                ->where('filters.range', 'all')
                ->where('ctqType.sample', 40)
                ->where('ctqType.defect', 4)
            );
    }

    public function test_ctq_type_page_respects_the_date_range_filter(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $appearanceId = CtqType::query()->where('name', 'APPEARANCE')->value('id');

        $this->createSession('2026-11-02', RqcInspection::MORNING, $roving, [
            'LINE UP' => 3,
        ]);
        $this->createSession('2026-11-03', RqcInspection::MORNING, $roving, [
            'LINE UP' => 1,
        ]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard/ctq/'.$appearanceId.'?date_from=2026-11-03&date_to=2026-11-03&period=daily&model_id='.$this->purchaseOrder->model_id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard/CtqType')
                ->where('filters.date_from', '2026-11-03')
                ->where('filters.date_to', '2026-11-03')
                ->where('ctqType.sample', 20)
                ->where('ctqType.defect', 1)
                ->where('ctqType.areas.0.processes.0.defect', 1)
            );
    }

    public function test_ctq_type_page_rejects_a_type_outside_the_model_setup(): void
    {
        $otherType = CtqType::query()->create(['name' => 'PACKAGING', 'is_active' => true]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard/ctq/'.$otherType->id.'?model_id='.$this->purchaseOrder->model_id)
            ->assertNotFound();
    }

    public function test_ctq_type_buttons_only_show_types_used_by_the_model(): void
    {
        $this->createSession('2026-11-02', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 3,
        ]);

        $functionId = CtqType::query()->where('name', 'FUNCTION')->value('id');

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?date_from=2026-11-02&date_to=2026-11-02&period=daily&ctq_type_id='.$functionId)
            ->assertInertia(fn ($page) => $page
                ->where('filters.ctq_type_id', null)
                ->has('filterOptions.ctq_types', 1)
                ->where('filterOptions.ctq_types.0.name', 'APPEARANCE')
                ->where('rqc.sample', 20)
            );
    }

    public function test_model_photo_path_is_exposed_as_image_url_on_picker_and_dashboard(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('model-images/galaxy.jpg', 'fake-image');

        $model = ProductionModel::query()->where('name', 'GALAXY 8 M')->firstOrFail();
        $model->update(['photo_path' => 'model-images/galaxy.jpg']);

        $auditor = User::factory()->auditor()->create();
        $expected = Storage::disk('public')->url('model-images/galaxy.jpg');

        $this->actingAs($auditor)
            ->get('/')
            ->assertInertia(fn ($page) => $page
                ->where('models', fn ($models) => str_starts_with(
                    collect($models)->firstWhere('id', $model->id)['image_url'],
                    $expected,
                ))
            );

        $this->actingAs($auditor)
            ->get('/dashboard?model_id='.$model->id)
            ->assertInertia(fn ($page) => $page
                ->where('model.image_url', fn ($url) => str_starts_with($url, $expected))
            );

        $this->actingAs($auditor)
            ->get('/dashboard/rqc?model_id='.$model->id)
            ->assertInertia(fn ($page) => $page
                ->where('model.image_url', fn ($url) => str_starts_with($url, $expected))
            );
    }

    public function test_empty_range_returns_null_rates_without_errors(): void
    {
        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?date_from=2026-11-02&date_to=2026-11-02&period=daily')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('rqc.sessions', 0)
                ->where('rqc.sample', 0)
                ->where('rqc.pass_rate', null)
                ->where('rqc.defect_rate', null)
                ->has('dailySeries', 1)
                ->where('dailySeries.0.combined_pass_rate', null)
                ->has('rqcAreas', 2)
            );

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard/rqc?date_from=2026-11-02&date_to=2026-11-02&period=daily')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('model.name', 'GALAXY 8 M')
                ->has('areas', 2)
                ->where('consistency.sample', 0)
            );
    }

    /**
     * @param  array<string, int>  $defects
     */
    private function createSession(
        string $date,
        string $checkingTime,
        User $roving,
        array $defects = [],
        ?Cell $cell = null,
        ?Area $area = null,
    ): RqcInspection {
        $area ??= $this->assembly;

        $process = ModelProcess::query()
            ->where('model_id', $this->purchaseOrder->model_id)
            ->where('area_id', $area->id)
            ->firstOrFail();

        $defectRows = collect($defects)
            ->map(function (int $qty, string $name) use ($process): array {
                $defect = $process->defects()->where('name', $name)->firstOrFail();

                return [
                    'process_defect_id' => $defect->id,
                    'qty' => $qty,
                    'action_plan' => 'Ganti komponen',
                    'root_cause' => 'Mesin tidak stabil',
                    'stop_line_duration' => '10 menit',
                    'corrective' => 'Kalibrasi ulang',
                ];
            })
            ->values()
            ->all();

        return app(RqcInspectionService::class)->create([
            'inspected_date' => $date,
            'checking_time' => $checkingTime,
            'cell_id' => ($cell ?? $this->cell)->id,
            'area_ids' => [$area->id],
            'purchase_order_id' => $this->purchaseOrder->id,
            'items' => [
                [
                    'model_process_id' => $process->id,
                    'defects' => $defectRows,
                    'root_cause' => 'Mesin tidak stabil',
                    'action_plan' => 'Ganti komponen',
                    'stop_line_duration' => '10 menit',
                    'corrective' => 'Kalibrasi ulang',
                ],
            ],
        ], $roving);
    }

    /**
     * @param  array<string, int>  $defects
     */
    private function createTqcWithDefects(string $date, array $defects, int $sample): void
    {
        $importId = DB::table('tqc_imports')->insertGetId([
            'user_id' => User::factory()->create()->id,
            'file_name' => 'tqc-'.$date.'.csv',
            'status' => 'completed',
            'rows_read' => count($defects),
            'imported_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $inspectionId = DB::table('tqc_inspections')->insertGetId([
            'tqc_import_id' => $importId,
            'inspected_date' => $date,
            'time_start' => '08:00:00',
            'cell_id' => $this->cell->id,
            'purchase_order_id' => $this->purchaseOrder->id,
            'seq' => 1,
            'category' => 'Assembly',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($defects as $type => $qty) {
            DB::table('tqc_defects')->insert([
                'tqc_inspection_id' => $inspectionId,
                'defect_name' => 'Defect '.$type,
                'qty' => $qty,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('tqc_daily_checks')->insert([
            'check_date' => $date,
            'cell_id' => $this->cell->id,
            'model_id' => $this->purchaseOrder->model_id,
            'target_per_hour' => 120,
            'hours' => 8,
            'qty_check' => $sample,
            'origin' => 'file',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createTqc(string $date, int $defect, int $sample): void
    {
        $importId = DB::table('tqc_imports')->insertGetId([
            'user_id' => User::factory()->create()->id,
            'file_name' => 'tqc-'.$date.'.csv',
            'status' => 'completed',
            'rows_read' => 1,
            'imported_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $inspectionId = DB::table('tqc_inspections')->insertGetId([
            'tqc_import_id' => $importId,
            'inspected_date' => $date,
            'time_start' => '08:00:00',
            'cell_id' => $this->cell->id,
            'purchase_order_id' => $this->purchaseOrder->id,
            'seq' => 1,
            'category' => 'Assembly',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tqc_defects')->insert([
            'tqc_inspection_id' => $inspectionId,
            'defect_name' => 'Kotor / noda lem',
            'qty' => $defect,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tqc_daily_checks')->insert([
            'check_date' => $date,
            'cell_id' => $this->cell->id,
            'model_id' => $this->purchaseOrder->model_id,
            'target_per_hour' => 120,
            'hours' => 8,
            'qty_check' => $sample,
            'origin' => 'file',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
