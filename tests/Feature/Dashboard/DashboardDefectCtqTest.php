<?php

namespace Tests\Feature\Dashboard;

use App\Models\Area;
use App\Models\Cell;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\User;
use App\Models\UspGroup;
use App\Models\UspGroupTqcDefect;
use App\Services\RqcInspectionService;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardDefectCtqTest extends TestCase
{
    use RefreshDatabase;

    protected ProductionModel $model;

    protected PurchaseOrder $purchaseOrder;

    protected Cell $cell;

    protected ModelProcess $process;

    protected Area $assembly;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);

        $this->purchaseOrder = PurchaseOrder::query()->where('po_number', '902069753')->firstOrFail();
        $this->model = $this->purchaseOrder->model;
        $this->cell = Cell::query()->where('name', 'F1-1')->firstOrFail();
        $this->assembly = Area::query()->where('name', 'Assembly')->firstOrFail();
        $this->process = ModelProcess::query()
            ->where('model_id', $this->model->id)
            ->where('area_id', $this->assembly->id)
            ->firstOrFail();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard/defect-ctq')->assertRedirect(route('login'));
    }

    public function test_page_shows_rqc_and_mapped_tqc_per_usp_group(): void
    {
        $group = $this->createGroup('Shoes Weight', [$this->process], ['LINE UP']);

        $this->createSession('2026-11-02', ['LINE UP' => 2]);
        $this->createTqc('2026-11-02', ['LINE UP' => 4, 'HEEL HEIGHT' => 6], 960);

        $this->actingAs(User::factory()->auditor()->create())
            ->get($this->pageUrl($group))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard/DefectCtq')
                ->where('selectedGroup.id', $group->id)
                ->where('selectedGroup.name', 'Shoes Weight')
                ->has('uspGroups', 1)
                ->where('rqc.sample', 20)
                ->where('rqc.defect', 2)
                ->where('tqc.sample', 960)
                ->where('tqc.defect', 4)
                ->where('tqc.mapped', true)
                ->where('rqcProcesses.0.name', $this->process->name)
                ->where('rqcProcesses.0.defect', 2)
                ->where('tqcDefects.0.name', 'LINE UP')
                ->where('tqcDefects.0.qty', 4)
                ->where('rqcDefects', fn ($rows): bool => collect($rows)
                    ->contains(fn (array $row): bool => $row['name'] === 'NO DEFECT' && $row['qty'] === 0))
            );
    }

    public function test_each_tab_uses_its_own_processes_and_tqc_mapping(): void
    {
        $first = $this->createGroup('Shoes Weight', [$this->process], ['LINE UP']);

        $stitching = ModelProcess::query()
            ->where('model_id', $this->model->id)
            ->where('area_id', Area::query()->where('name', 'Stitching')->value('id'))
            ->firstOrFail();
        $second = $this->createGroup('Gauge Marking', [$stitching], ['HEEL HEIGHT']);

        $this->createSession('2026-11-02', ['LINE UP' => 2]);
        $this->createTqc('2026-11-02', ['LINE UP' => 4, 'HEEL HEIGHT' => 6], 960);

        $this->actingAs(User::factory()->auditor()->create())
            ->get($this->pageUrl($second))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('selectedGroup.id', $second->id)
                ->where('rqc.sample', 0)
                ->where('tqc.defect', 6)
                ->where('tqcDefects.0.name', 'HEEL HEIGHT')
            );

        $this->assertNotSame($first->id, $second->id);
    }

    public function test_no_defect_row_is_shown_when_rqc_has_no_defect(): void
    {
        $group = $this->createGroup('Shoes Weight', [$this->process], []);

        $this->createSession('2026-11-02', []);

        $this->actingAs(User::factory()->auditor()->create())
            ->get($this->pageUrl($group))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('rqc.defect', 0)
                ->where('tqc.mapped', false)
                ->where('tqc.pass_rate', null)
                ->where('rqcDefects', fn ($rows): bool => collect($rows)->count() === 1
                    && $rows[0]['name'] === 'NO DEFECT'
                    && $rows[0]['qty'] === 0)
            );
    }

    public function test_page_without_groups_renders_empty_state(): void
    {
        $this->actingAs(User::factory()->auditor()->create())
            ->get('/dashboard/defect-ctq?model_id='.$this->model->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard/DefectCtq')
                ->has('uspGroups', 0)
                ->where('selectedGroup', null)
            );
    }

    /**
     * @param  array<int, ModelProcess>  $processes
     * @param  array<int, string>  $tqcNames
     */
    private function createGroup(string $name, array $processes, array $tqcNames): UspGroup
    {
        $group = UspGroup::query()->create([
            'model_id' => $this->model->id,
            'name' => $name,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        foreach ($processes as $process) {
            $process->update(['usp_group_id' => $group->id]);
        }

        foreach ($tqcNames as $tqcName) {
            UspGroupTqcDefect::query()->create([
                'usp_group_id' => $group->id,
                'defect_name' => $tqcName,
            ]);
        }

        return $group;
    }

    private function pageUrl(UspGroup $group): string
    {
        return '/dashboard/defect-ctq?'.http_build_query([
            'model_id' => $this->model->id,
            'usp_group' => $group->id,
            'date_from' => '2026-11-02',
            'date_to' => '2026-11-02',
            'period' => 'daily',
        ]);
    }

    /**
     * @param  array<string, int>  $defects
     */
    private function createSession(string $date, array $defects): RqcInspection
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $defectRows = collect($defects)
            ->map(function (int $qty, string $name): array {
                /** @var ProcessDefect $defect */
                $defect = $this->process->defects()->where('name', $name)->firstOrFail();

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
            'checking_time' => RqcInspection::MORNING,
            'cell_id' => $this->cell->id,
            'area_ids' => [$this->assembly->id],
            'purchase_order_id' => $this->purchaseOrder->id,
            'items' => [
                [
                    'model_process_id' => $this->process->id,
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
    private function createTqc(string $date, array $defects, int $sample): void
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

        foreach ($defects as $name => $qty) {
            DB::table('tqc_defects')->insert([
                'tqc_inspection_id' => $inspectionId,
                'defect_name' => $name,
                'defect_code' => null,
                'qty' => $qty,
                'origin' => 'import',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('tqc_daily_checks')->insert([
            'check_date' => $date,
            'cell_id' => $this->cell->id,
            'model_id' => $this->model->id,
            'target_per_hour' => 120,
            'hours' => 8,
            'qty_check' => $sample,
            'origin' => 'file',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
