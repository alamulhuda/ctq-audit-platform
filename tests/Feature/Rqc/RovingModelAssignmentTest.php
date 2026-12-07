<?php

namespace Tests\Feature\Rqc;

use App\Models\Area;
use App\Models\Cell;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\User;
use App\Services\RqcInspectionService;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RovingModelAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected PurchaseOrder $purchaseOrder;

    protected Area $area;

    protected Cell $cell;

    protected ModelProcess $process;

    protected ProcessDefect $lineUp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);

        $this->purchaseOrder = PurchaseOrder::query()->where('po_number', '902069753')->firstOrFail();
        $this->area = Area::query()->where('name', 'Assembly')->firstOrFail();
        $this->cell = Cell::query()->where('name', 'F1-1')->firstOrFail();
        $this->process = ModelProcess::query()
            ->where('model_id', $this->purchaseOrder->model_id)
            ->where('area_id', $this->area->id)
            ->where('name', 'Back height/ Quarter')
            ->firstOrFail();
        $this->lineUp = $this->process->defects()->where('name', 'LINE UP')->firstOrFail();
    }

    public function test_roving_without_assignment_sees_no_model_and_can_not_open_one(): void
    {
        $roving = User::factory()->create();
        $modelId = $this->purchaseOrder->model_id;

        $this->assertFalse($roving->hasModel($modelId));

        $this->actingAs($roving)
            ->get('/rqc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rqc/Index')
                ->has('models', 0)
                ->where('hasAssignments', false)
            );

        $this->actingAs($roving)
            ->get("/rqc/input/{$modelId}")
            ->assertForbidden();

        $this->actingAs($roving)
            ->getJson("/rqc/input/{$modelId}/setup?area_ids[]={$this->area->id}")
            ->assertForbidden();

        $this->actingAs($roving)
            ->post("/rqc/input/{$modelId}", $this->payload())
            ->assertForbidden();

        $this->assertSame(0, RqcInspection::query()->count());
    }

    public function test_roving_only_sees_and_opens_assigned_models(): void
    {
        $roving = User::factory()->create();
        $roving->models()->attach($this->purchaseOrder->model_id);

        $this->actingAs($roving)
            ->get('/rqc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rqc/Index')
                ->has('models', 1)
                ->where('models.0.id', $this->purchaseOrder->model_id)
                ->where('hasAssignments', true)
            );

        $this->actingAs($roving)
            ->get("/rqc/input/{$this->purchaseOrder->model_id}")
            ->assertOk();

        $otherModel = ProductionModel::query()->where('name', 'DURAMO SL2 M')->firstOrFail();

        $this->actingAs($roving)
            ->get("/rqc/input/{$otherModel->id}")
            ->assertForbidden();
    }

    public function test_roving_can_submit_a_session_for_an_assigned_model(): void
    {
        $roving = User::factory()->create();
        $roving->models()->attach($this->purchaseOrder->model_id);

        $this->actingAs($roving)
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $this->payload())
            ->assertRedirect();

        $this->assertSame(1, RqcInspection::query()->where('user_id', $roving->id)->count());
    }

    public function test_service_rejects_an_unassigned_model_for_admin_input(): void
    {
        $admin = User::factory()->admin()->create();
        $roving = User::factory()->create();

        $this->expectException(ValidationException::class);

        try {
            app(RqcInspectionService::class)->create($this->payload(['user_id' => $roving->id]), $admin);
        } finally {
            $this->assertSame(0, RqcInspection::query()->count());
        }
    }

    public function test_admin_can_assign_multiple_models_from_the_user_form(): void
    {
        $admin = User::factory()->admin()->create();
        $roving = User::factory()->create();
        $duramo = ProductionModel::query()->where('name', 'DURAMO SL2 M')->firstOrFail();

        $this->actingAs($admin)
            ->put("/admin/users/{$roving->getKey()}", [
                'name' => $roving->name,
                'nik' => $roving->nik,
                'email' => $roving->email,
                'role' => 'roving',
                'is_active' => true,
                'model_ids' => [$this->purchaseOrder->model_id, $duramo->id],
            ])
            ->assertRedirect();

        $this->assertSame(
            [$this->purchaseOrder->model_id, $duramo->id],
            $roving->refresh()->models()->orderBy('models.id')->pluck('models.id')->all(),
        );
    }

    public function test_admin_model_options_follow_the_selected_roving(): void
    {
        $admin = User::factory()->admin()->create();
        $roving = User::factory()->create();
        $roving->models()->attach($this->purchaseOrder->model_id);
        $duramo = ProductionModel::query()->where('name', 'DURAMO SL2 M')->firstOrFail();

        $this->actingAs($admin)
            ->get('/admin/rqc-inspections/create')
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($roving, $duramo) {
                $page->component('Admin/Rqc/Create')
                    ->where('rovings', function ($rovings) use ($roving, $duramo) {
                        $row = collect($rovings)->firstWhere('id', $roving->id);
                        $modelIds = collect($row['models'] ?? [])->pluck('id')->all();

                        return in_array($this->purchaseOrder->model_id, $modelIds, true)
                            && ! in_array($duramo->id, $modelIds, true);
                    });
            });
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'inspected_date' => '2026-11-02',
            'checking_time' => RqcInspection::MORNING,
            'cell_id' => $this->cell->id,
            'area_ids' => [$this->area->id],
            'purchase_order_id' => $this->purchaseOrder->id,
            'items' => [
                [
                    'model_process_id' => $this->process->id,
                    'defects' => [
                        [
                            'process_defect_id' => $this->lineUp->id,
                            'qty' => 1,
                            'action_plan' => 'Ganti komponen',
                            'root_cause' => 'Mesin tidak stabil',
                        ],
                    ],
                ],
            ],
        ], $overrides);
    }
}
