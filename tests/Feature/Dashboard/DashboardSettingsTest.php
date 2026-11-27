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
                ->where('summary.threshold', 0.03)
                ->where('settings.summary_widgets', ['stats', 'trend'])
                ->where('settings.rqc_widgets', ['findings', 'summary_stats'])
                ->where('settings.top_defect_limit', 1)
                ->where('settings.findings_limit', 1)
                ->has('topDefects', 1)
            );

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard/rqc?date_from=2026-11-01&date_to=2026-11-30&period=weekly')
            ->assertInertia(fn ($page) => $page
                ->where('settings.rqc_widgets', ['findings', 'summary_stats'])
                ->has('findings', 1)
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
            'default_range_days' => 14,
            'default_period' => 'monthly',
            'daily_defect_threshold' => 18,
            'weekly_defect_threshold' => 4,
            'week_days' => [1, 2, 3, 4, 5],
            'top_defect_limit' => 5,
            'findings_limit' => 12,
            'summary_widgets' => [
                ['key' => 'trend', 'visible' => true],
                ['key' => 'stats', 'visible' => false],
            ],
            'rqc_widgets' => [
                ['key' => 'findings', 'visible' => true],
                ['key' => 'summary_stats', 'visible' => true],
            ],
        ])->call('save');

        $settings = DashboardSetting::query()->firstOrFail();

        $this->assertSame(14, $settings->default_range_days);
        $this->assertSame('monthly', $settings->default_period);
        $this->assertSame(18.0, $settings->daily_defect_threshold);
        $this->assertSame(['trend'], $settings->summary_widgets);
        $this->assertSame(['findings', 'summary_stats'], $settings->rqc_widgets);
    }

    public function test_reset_defaults_action_fills_the_form_with_defaults(): void
    {
        $this->seed(MasterSeeder::class);

        DashboardSetting::query()->firstOrFail()->update([
            'default_range_days' => 7,
            'default_period' => 'weekly',
            'daily_defect_threshold' => 35,
            'weekly_defect_threshold' => 3,
            'week_days' => [1, 2, 3, 4, 5, 6],
            'top_defect_limit' => 1,
            'findings_limit' => 1,
            'summary_widgets' => ['stats'],
            'rqc_widgets' => ['findings'],
        ]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageDashboardSettings::class)
            ->mountAction('resetDefaults')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->call('save');

        $settings = DashboardSetting::query()->firstOrFail();

        $this->assertSame(30, $settings->default_range_days);
        $this->assertSame('auto', $settings->default_period);
        $this->assertSame(20.0, $settings->daily_defect_threshold);
        $this->assertSame(5.0, $settings->weekly_defect_threshold);
        $this->assertSame([1, 2, 3, 4, 5], $settings->week_days);
        $this->assertSame(10, $settings->top_defect_limit);
        $this->assertSame(20, $settings->findings_limit);
        $this->assertSame(DashboardSetting::defaults()['summary_widgets'], $settings->summary_widgets);
        $this->assertSame(DashboardSetting::defaults()['rqc_widgets'], $settings->rqc_widgets);
    }

    /**
     * @param  array<string, int>  $defects
     */
    private function createSession(string $date, User $roving, array $defects): void
    {
        $purchaseOrder = PurchaseOrder::query()->where('po_number', '902069753')->firstOrFail();
        $area = Area::query()->where('name', 'Assembly')->firstOrFail();
        $cell = Cell::query()->where('name', 'F1-1')->firstOrFail();
        $process = ModelProcess::query()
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
