<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Area;
use App\Models\Cell;
use App\Models\CtqType;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminPhaseThreeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $roving;

    private Cell $cell;

    private Area $area;

    private ProductionModel $model;

    private PurchaseOrder $po;

    private ModelProcess $process;

    private ProcessDefect $defect;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->roving = User::factory()->create(['name' => 'Roving A', 'nik' => 'ROV01', 'role' => UserRole::Roving, 'is_active' => true]);
        $this->cell = Cell::query()->create(['name' => 'F1-13', 'factory' => 'Factory 1']);
        $this->area = Area::query()->create(['name' => 'Assembly']);
        $ctqType = CtqType::query()->create(['name' => 'Appearance']);
        $this->model = ProductionModel::query()->create(['name' => 'DURAMO SL2 M', 'is_active' => true]);
        $this->roving->models()->attach($this->model->getKey());

        $this->po = PurchaseOrder::query()->create([
            'po_number' => '0903397258',
            'model_id' => $this->model->getKey(),
        ]);

        $this->process = ModelProcess::query()->create([
            'model_id' => $this->model->getKey(),
            'area_id' => $this->area->getKey(),
            'ctq_type_id' => $ctqType->getKey(),
            'name' => 'Cementing',
            'qty_check_default' => 20,
            'is_active' => true,
        ]);

        $this->defect = ProcessDefect::query()->create([
            'model_process_id' => $this->process->getKey(),
            'name' => 'Over cementing',
            'is_active' => true,
        ]);
    }

    public function test_admin_can_create_view_edit_export_and_delete_rqc_session(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin-v2/rqc-inspections/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Rqc/Create'));

        $this->actingAs($this->admin)
            ->getJson("/admin-v2/rqc-inspections/model-setup/{$this->model->getKey()}")
            ->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonCount(1, 'areas')
            ->assertJsonCount(1, 'processes');

        // Store session
        $this->actingAs($this->admin)
            ->post('/admin-v2/rqc-inspections', [
                'user_id' => $this->roving->getKey(),
                'inspected_date' => '2026-12-01',
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $this->cell->getKey(),
                'model_id' => $this->model->getKey(),
                'purchase_order_id' => $this->po->getKey(),
                'area_ids' => [$this->area->getKey()],
                'note' => 'Input admin v2',
                'items' => [
                    [
                        'model_process_id' => $this->process->getKey(),
                        'defects' => [
                            [
                                'process_defect_id' => $this->defect->getKey(),
                                'qty' => 2,
                                'root_cause' => 'Lem terlalu tebal',
                                'action_plan' => 'Setel ulang nozzle',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect();

        $inspection = RqcInspection::query()->firstOrFail();
        $this->assertSame($this->admin->getKey(), $inspection->created_by);
        $this->assertSame(2, $inspection->total_defect);

        // Index & Show & Edit
        $this->actingAs($this->admin)
            ->get('/admin-v2/rqc-inspections')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Rqc/Index'));

        $this->actingAs($this->admin)
            ->get("/admin-v2/rqc-inspections/{$inspection->getKey()}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Rqc/Show'));

        $this->actingAs($this->admin)
            ->get("/admin-v2/rqc-inspections/{$inspection->getKey()}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Rqc/Edit'));

        // Update session
        $this->actingAs($this->admin)
            ->put("/admin-v2/rqc-inspections/{$inspection->getKey()}", [
                'user_id' => $this->roving->getKey(),
                'inspected_date' => '2026-12-01',
                'checking_time' => RqcInspection::AFTERNOON,
                'cell_id' => $this->cell->getKey(),
                'model_id' => $this->model->getKey(),
                'purchase_order_id' => $this->po->getKey(),
                'area_ids' => [$this->area->getKey()],
                'note' => 'Koreksi sore',
                'items' => [
                    [
                        'model_process_id' => $this->process->getKey(),
                        'defects' => [],
                    ],
                ],
            ])
            ->assertRedirect();

        $inspection->refresh();
        $this->assertSame(RqcInspection::AFTERNOON, $inspection->checking_time);
        $this->assertSame(0, $inspection->total_defect);

        // Export XLSX
        $this->actingAs($this->admin)
            ->get('/admin-v2/rqc-inspections/export-xlsx')
            ->assertOk()
            ->assertDownload();

        // Delete
        $this->actingAs($this->admin)
            ->delete("/admin-v2/rqc-inspections/{$inspection->getKey()}")
            ->assertRedirect('/admin-v2/rqc-inspections');

        $this->assertDatabaseCount('rqc_inspections', 0);
    }

    public function test_admin_can_open_rqc_import_and_download_template(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin-v2/rqc-import')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Rqc/Import'));

        $this->actingAs($this->admin)
            ->get('/admin-v2/rqc-import/template')
            ->assertOk()
            ->assertDownload('template-impor-rqc.xlsx');
    }
}
