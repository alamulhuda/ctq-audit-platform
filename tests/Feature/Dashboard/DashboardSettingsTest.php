<?php

namespace Tests\Feature\Dashboard;

use App\Filament\Pages\ManageDashboardSettings;
use App\Models\Area;
use App\Models\Cell;
use App\Models\DashboardSetting;
use App\Models\ModelProcess;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\RqcInspectionService;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_dashboard_settings_page(): void
    {
        $this->seed(MasterSeeder::class);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/dashboard-settings')
            ->assertOk()
            ->assertSee('Pengaturan Dashboard');
    }

    public function test_auditor_can_not_open_dashboard_settings_page(): void
    {
        $this->seed(MasterSeeder::class);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/admin/dashboard-settings')
            ->assertForbidden();
    }

    public function test_dashboard_reads_settings_instead_of_legacy_keys(): void
    {
        $this->seed(MasterSeeder::class);
        $this->travelTo(Carbon::parse('2026-11-15 10:00:00'));

        DashboardSetting::query()->firstOrFail()->update([
            'default_range_days' => 7,
            'max_range_days' => 30,
            'default_period' => 'weekly',
            'daily_defect_threshold' => 35,
            'weekly_defect_threshold' => 3,
            'week_days' => [1, 2, 3, 4, 5, 6],
            'top_defect_limit' => 1,
            'findings_limit' => 1,
            'summary_widgets' => ['stats', 'trend'],
            'rqc_widgets' => ['findings', 'summary_stats'],
        ]);

        $this->createSession('2026-11-09', User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 3,
            'HEEL HEIGHT' => 2,
        ]);
        $this->createSession('2026-11-10', User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 4,
        ]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard')
            ->assertInertia(fn ($page) => $page
                ->where('filters.date_from', '2026-11-09')
                ->where('filters.date_to', '2026-11-15')
                ->where('filters.period', 'weekly')
                ->where('filters.resolved_period', 'weekly')
                ->where('rqc.threshold', 0.03)
                ->where('settings.max_range_days', 30)
                ->where('settings.summary_widgets', ['weekly_defect_rate', 'daily_pass_rate'])
                ->where('settings.rqc_widgets', ['immediate_action', 'consistency'])
                ->where('settings.top_defect_limit', 1)
                ->where('settings.findings_limit', 1)
            );

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard/rqc?date_from=2026-11-01&date_to=2026-11-30&period=weekly')
            ->assertInertia(fn ($page) => $page
                ->where('settings.rqc_widgets', ['immediate_action', 'consistency'])
            );
    }

    public function test_all_widgets_can_be_hidden(): void
    {
        $this->seed(MasterSeeder::class);

        DashboardSetting::query()->firstOrFail()->update([
            'summary_widgets' => [],
            'rqc_widgets' => [],
        ]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard')
            ->assertInertia(fn ($page) => $page
                ->where('settings.summary_widgets', [])
                ->where('settings.rqc_widgets', [])
            );
    }

    public function test_saving_the_page_updates_the_global_settings(): void
    {
        $this->seed(MasterSeeder::class);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin);

        $page = Livewire::test(ManageDashboardSettings::class)
            ->assertOk();

        $page->fillForm([
            'max_range_days' => 45,
            'default_period' => 'monthly',
            'daily_defect_threshold' => 18,
            'weekly_defect_threshold' => 4,
            'week_days' => [1, 2, 3, 4, 5],
            'top_defect_limit' => 5,
            'findings_limit' => 12,
            'summary_widgets' => [
                ['key' => 'daily_pass_rate', 'visible' => true],
                ['key' => 'weekly_defect_rate', 'visible' => false],
            ],
            'rqc_widgets' => [
                ['key' => 'immediate_action', 'visible' => true],
                ['key' => 'consistency', 'visible' => true],
            ],
        ])->call('save');

        $settings = DashboardSetting::query()->firstOrFail();

        $this->assertSame(45, $settings->max_range_days);
        $this->assertSame('monthly', $settings->default_period);
        $this->assertSame(18.0, $settings->daily_defect_threshold);
        $this->assertSame(['daily_pass_rate'], $settings->summary_widgets);
        $this->assertSame(['immediate_action', 'consistency'], $settings->rqc_widgets);
    }

    public function test_reset_defaults_action_fills_the_form_with_defaults(): void
    {
        $this->seed(MasterSeeder::class);

        DashboardSetting::query()->firstOrFail()->update([
            'max_range_days' => 90,
            'default_period' => 'weekly',
            'daily_defect_threshold' => 35,
            'weekly_defect_threshold' => 3,
            'week_days' => [1, 2, 3, 4, 5, 6],
            'top_defect_limit' => 1,
            'findings_limit' => 1,
            'summary_widgets' => ['weekly_defect_rate'],
            'rqc_widgets' => ['immediate_action'],
        ]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageDashboardSettings::class)
            ->mountAction('resetDefaults')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->call('save');

        $settings = DashboardSetting::query()->firstOrFail();

        $this->assertSame(30, $settings->default_range_days);
        $this->assertSame(0, $settings->max_range_days);
        $this->assertSame('auto', $settings->default_period);
        $this->assertSame(20.0, $settings->daily_defect_threshold);
        $this->assertSame(5.0, $settings->weekly_defect_threshold);
        $this->assertSame([1, 2, 3, 4, 5], $settings->week_days);
        $this->assertSame(10, $settings->top_defect_limit);
        $this->assertSame(20, $settings->findings_limit);
        $this->assertSame(DashboardSetting::defaults()['summary_widgets'], $settings->summary_widgets);
        $this->assertSame(DashboardSetting::defaults()['rqc_widgets'], $settings->rqc_widgets);
    }

    public function test_chart_range_limits_series_but_not_summary(): void
    {
        $this->seed(MasterSeeder::class);
        $this->travelTo(Carbon::parse('2026-11-15 10:00:00'));

        DashboardSetting::query()->firstOrFail()->update(['max_range_days' => 7]);

        $this->createSession('2026-10-01', User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 2,
        ]);
        $this->createSession('2026-11-09', User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 3,
        ]);

        $modelId = PurchaseOrder::query()->where('po_number', '902069753')->value('model_id');

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?'.http_build_query([
                'model_id' => $modelId,
                'date_from' => '2026-10-01',
                'date_to' => '2026-11-15',
                'period' => 'daily',
            ]))
            ->assertInertia(fn ($page) => $page
                // Ringkasan tetap memakai rentang penuh.
                ->where('rqc.sample', 40)
                ->where('rqc.defect', 5)
                // Chart dipotong ke 7 hari terakhir.
                ->where('chartRange.clamped', true)
                ->where('chartRange.max_days', 7)
                ->where('chartRange.date_from', '2026-11-09')
                ->where('chartRange.date_to', '2026-11-15')
                ->has('dailySeries', 7)
                ->where('dailySeries.0.sample', 20)
                ->where('dailySeries.0.defect', 3)
            );
    }

    public function test_findings_limit_limits_immediate_action_rows(): void
    {
        $this->seed(MasterSeeder::class);

        DashboardSetting::query()->firstOrFail()->update(['findings_limit' => 1]);

        $this->createSession('2026-11-09', User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 1,
        ]);
        $this->createSession('2026-11-10', User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 2,
        ]);

        $modelId = PurchaseOrder::query()->where('po_number', '902069753')->value('model_id');

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard/rqc/immediate-action?'.http_build_query([
                'model_id' => $modelId,
                'date_from' => '2026-11-09',
                'date_to' => '2026-11-10',
            ]))
            ->assertInertia(fn ($page) => $page
                ->where('findingsLimit', 1)
                ->has('rows', 1)
                ->where('rows.0.qty_defect', 2)
                ->where('rows.0.inspected_date', '2026-11-10')
            );
    }

    public function test_top_defect_limit_limits_rqc_panel_processes(): void
    {
        $this->seed(MasterSeeder::class);

        $this->createSession('2026-11-02', User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 2,
        ]);

        $purchaseOrder = PurchaseOrder::query()->where('po_number', '902069753')->firstOrFail();
        $assembly = Area::query()->where('name', 'Assembly')->firstOrFail();
        $secondProcess = ModelProcess::query()->create([
            'model_id' => $purchaseOrder->model_id,
            'area_id' => $assembly->id,
            'ctq_type_id' => ModelProcess::query()
                ->where('model_id', $purchaseOrder->model_id)
                ->where('area_id', $assembly->id)
                ->value('ctq_type_id'),
            'name' => 'Second process',
            'qty_check_default' => 20,
            'sort_order' => 9,
            'is_active' => true,
        ]);
        $secondProcess->defects()->create([
            'name' => 'SECOND DEFECT',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->createSession(
            '2026-11-02',
            User::factory()->assignedToAllModels()->create(),
            ['SECOND DEFECT' => 1],
            $secondProcess,
        );

        DashboardSetting::query()->firstOrFail()->update(['top_defect_limit' => 1]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?'.http_build_query([
                'model_id' => $purchaseOrder->model_id,
                'date_from' => '2026-11-02',
                'date_to' => '2026-11-02',
                'period' => 'daily',
            ]))
            ->assertInertia(fn ($page) => $page
                ->where('rqcAreas.0.name', 'Assembly')
                ->has('rqcAreas.0.top_processes', 1)
                ->where('rqcAreas.0.top_processes.0.name', $this->assemblyProcessName())
            );
    }

    public function test_saturday_is_still_excluded_when_week_days_include_it(): void
    {
        $this->seed(MasterSeeder::class);

        DashboardSetting::query()->firstOrFail()->update([
            'week_days' => [1, 2, 3, 4, 5, 6],
        ]);

        $this->createSession('2026-11-07', User::factory()->assignedToAllModels()->create(), [
            'LINE UP' => 1,
        ]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard?'.http_build_query([
                'date_from' => '2026-11-02',
                'date_to' => '2026-11-08',
                'period' => 'weekly',
            ]))
            ->assertInertia(fn ($page) => $page
                ->where('rqc.sessions', 0)
                ->where('rqc.sample', 0)
            );
    }

    private function assemblyProcessName(): string
    {
        $purchaseOrder = PurchaseOrder::query()->where('po_number', '902069753')->firstOrFail();
        $assembly = Area::query()->where('name', 'Assembly')->firstOrFail();

        return (string) ModelProcess::query()
            ->where('model_id', $purchaseOrder->model_id)
            ->where('area_id', $assembly->id)
            ->orderBy('sort_order')
            ->value('name');
    }

    /**
     * @param  array<string, int>  $defects
     */
    private function createSession(
        string $date,
        User $roving,
        array $defects,
        ?ModelProcess $process = null,
    ): void {
        $purchaseOrder = PurchaseOrder::query()->where('po_number', '902069753')->firstOrFail();
        $area = Area::query()->where('name', 'Assembly')->firstOrFail();
        $cell = Cell::query()->where('name', 'F1-1')->firstOrFail();
        $process ??= ModelProcess::query()
            ->where('model_id', $purchaseOrder->model_id)
            ->where('area_id', $area->id)
            ->firstOrFail();

        $rows = collect($defects)
            ->map(function (int $qty, string $name) use ($process): array {
                $defect = $process->defects()->where('name', $name)->firstOrFail();

                return [
                    'process_defect_id' => $defect->id,
                    'qty' => $qty,
                    'action_plan' => 'Ganti komponen',
                    'root_cause' => 'Mesin tidak stabil',
                ];
            })
            ->values()
            ->all();

        app(RqcInspectionService::class)->create([
            'inspected_date' => $date,
            'checking_time' => 'MORNING',
            'cell_id' => $cell->id,
            'area_ids' => [$area->id],
            'purchase_order_id' => $purchaseOrder->id,
            'items' => [
                [
                    'model_process_id' => $process->id,
                    'defects' => $rows,
                    'root_cause' => 'Mesin tidak stabil',
                ],
            ],
        ], $roving);
    }
}
