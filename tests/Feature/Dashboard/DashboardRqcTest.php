<?php

namespace Tests\Feature\Dashboard;

use App\Models\Area;
use App\Models\Cell;
use App\Models\ModelProcess;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\User;
use App\Services\RqcInspectionService;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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

    public function test_auditor_sees_the_rqc_dashboard(): void
    {
        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('filters.resolved_period', 'daily')
                ->where('tqc.available', false)
                ->has('filterOptions.models')
                ->has('series')
                ->has('areas')
                ->has('topDefects')
            );
    }

    public function test_default_range_uses_the_setting_and_today(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 10:00:00'));

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard')
            ->assertInertia(fn ($page) => $page
                ->where('filters.date_from', '2026-10-17')
                ->where('filters.date_to', '2026-11-15')
                ->where('filters.period', 'auto')
                ->where('filters.resolved_period', 'daily')
            );
    }

    public function test_invalid_filters_fall_back_to_defaults(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 10:00:00'));

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?date_from=2026-13-01&date_to=abc&period=yearly&model_id=x&cell_id=-2')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.date_from', '2026-10-17')
                ->where('filters.date_to', '2026-11-15')
                ->where('filters.period', 'auto')
                ->where('filters.model_id', null)
                ->where('filters.cell_id', null)
            );
    }

    public function test_summary_uses_defect_sum_over_sample_sum(): void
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
                ->where('summary.sessions', 2)
                ->where('summary.sample', 40)
                ->where('summary.defect', 5)
                ->where('summary.defect_rate', 0.125)
                ->where('summary.pass_rate', 0.875)
                ->where('summary.threshold', 0.2)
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
                    ->where('summary.sessions', 4)
                    ->where('summary.sample', 80)
                    ->where('summary.defect', 30)
                    ->where('summary.pass_rate', 0.625)
                    ->has('series', 2)
                    ->where('series.0.pass_rate', 1)
                    ->where('series.1.pass_rate', 0.5);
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
                ->where('summary.sessions', 1)
                ->where('summary.defect', 2)
                ->where('summary.threshold', 0.05)
                ->has('series', 1)
                ->where('series.0.key', '2026-11-02')
                ->where('series.0.label', 'Minggu 02 Nov')
                ->where('series.0.sessions', 1)
                ->where('series.0.defect', 2)
                ->where('series.0.sample', 20)
            );
    }

    public function test_monthly_mode_groups_by_month(): void
    {
        $this->createSession('2026-10-05', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create());
        $this->createSession('2026-11-10', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create());

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?date_from=2026-10-01&date_to=2026-11-30&period=monthly')
            ->assertInertia(fn ($page) => $page
                ->has('series', 2)
                ->where('series.0.key', '2026-10-01')
                ->where('series.0.label', 'Okt 2026')
                ->where('series.1.key', '2026-11-01')
                ->where('series.1.label', 'Nov 2026')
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

    public function test_model_cell_area_and_po_filters_are_applied(): void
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
            'area_id' => $this->assembly->id,
            'purchase_order_id' => $this->purchaseOrder->id,
        ]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?'.$query)
            ->assertInertia(fn ($page) => $page
                ->where('filters.cell_id', $otherCell->id)
                ->where('filters.area_id', $this->assembly->id)
                ->where('summary.sessions', 1)
                ->where('summary.defect', 6)
                ->has('areas', 1)
                ->where('areas.0.name', 'Assembly')
            );
    }

    public function test_rqc_page_lists_processes_from_setup_including_zero_defects(): void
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
                ->has('processAreas', 2)
                ->where('processAreas.0.name', 'Assembly')
                ->where('processAreas.0.defect', 5)
                ->where('processAreas.0.sample', 20)
                ->where('processAreas.0.processes.0.name', 'Back height/ Quarter')
                ->where('processAreas.0.processes.0.defect', 5)
                ->where('processAreas.0.processes.0.qty_check', 20)
                ->where('processAreas.1.name', 'Stitching')
                ->where('processAreas.1.sessions', 0)
                ->where('processAreas.1.processes.0.defect', 0)
                ->where('processAreas.1.processes.0.defect_rate', null)
                ->has('topDefects', 2)
                ->where('topDefects.0.name', 'LINE UP')
                ->where('topDefects.0.qty', 3)
                ->has('findings', 1)
                ->where('findings.0.root_cause', 'Mesin tidak stabil')
                ->where('findings.0.action_plan', 'Ganti komponen')
                ->where('findings.0.stop_line_duration', '10 menit')
                ->where('findings.0.defects.0.name', 'LINE UP')
            );
    }

    public function test_defect_and_process_focus_narrow_top_defects_and_findings(): void
    {
        $this->createSession('2026-11-02', RqcInspection::MORNING, User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 3,
            'HEEL HEIGHT' => 2,
        ]);

        $lineUp = $this->assemblyProcess->defects()->where('name', 'LINE UP')->firstOrFail();
        $stitchingProcess = ModelProcess::query()
            ->where('model_id', $this->purchaseOrder->model_id)
            ->where('area_id', $this->stitching->id)
            ->firstOrFail();

        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get('/dashboard/rqc?date_from=2026-11-02&date_to=2026-11-02&period=daily&defect_id='.$lineUp->id)
            ->assertInertia(fn ($page) => $page
                ->where('focus.defect.name', 'LINE UP')
                ->has('topDefects', 1)
                ->where('topDefects.0.qty', 3)
                ->has('findings', 1)
            );

        $this->actingAs($auditor)
            ->get('/dashboard/rqc?date_from=2026-11-02&date_to=2026-11-02&period=daily&process_id='.$stitchingProcess->id)
            ->assertInertia(fn ($page) => $page
                ->where('focus.process.name', 'Stitching')
                ->has('topDefects', 0)
                ->has('findings', 0)
                ->has('processAreas', 2)
            );
    }

    public function test_empty_range_returns_null_rates_without_errors(): void
    {
        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?date_from=2026-11-02&date_to=2026-11-02&period=daily')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.sessions', 0)
                ->where('summary.sample', 0)
                ->where('summary.pass_rate', null)
                ->where('summary.defect_rate', null)
                ->has('series', 1)
                ->where('series.0.pass_rate', null)
                ->has('areas', 0)
                ->has('topDefects', 0)
            );

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard/rqc?date_from=2026-11-02&date_to=2026-11-02&period=daily')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('model.name', 'GALAXY 8 M')
                ->has('processAreas', 2)
                ->has('findings', 0)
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

                return ['process_defect_id' => $defect->id, 'qty' => $qty];
            })
            ->values()
            ->all();

        return app(RqcInspectionService::class)->create([
            'inspected_date' => $date,
            'checking_time' => $checkingTime,
            'cell_id' => ($cell ?? $this->cell)->id,
            'area_id' => $area->id,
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
}
