<?php

namespace Tests\Feature\Rqc;

use App\Models\Area;
use App\Models\Cell;
use App\Models\ModelProcess;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\User;
use App\Services\RqcInspectionService;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RqcMultiAreaTest extends TestCase
{
    use RefreshDatabase;

    protected PurchaseOrder $purchaseOrder;

    protected Area $assembly;

    protected Area $stitching;

    protected Cell $cell;

    protected ModelProcess $assemblyProcess;

    protected ModelProcess $stitchingProcess;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);

        $this->purchaseOrder = PurchaseOrder::query()->where('po_number', '902069753')->firstOrFail();
        $this->cell = Cell::query()->where('name', 'F1-1')->firstOrFail();
        $this->assembly = Area::query()->where('name', 'Assembly')->firstOrFail();
        $this->stitching = Area::query()->where('name', 'Stitching')->firstOrFail();
        $this->assemblyProcess = ModelProcess::query()
            ->where('model_id', $this->purchaseOrder->model_id)
            ->where('area_id', $this->assembly->id)
            ->firstOrFail();
        $this->stitchingProcess = ModelProcess::query()
            ->where('model_id', $this->purchaseOrder->model_id)
            ->where('area_id', $this->stitching->id)
            ->firstOrFail();
    }

    public function test_session_can_cover_multiple_areas(): void
    {
        $inspection = $this->createSession([$this->assembly->id, $this->stitching->id]);

        $this->assertSame(
            [$this->assembly->id, $this->stitching->id],
            $inspection->areas()->orderBy('areas.id')->pluck('areas.id')->all(),
        );
        $this->assertSame(40, $inspection->sample_size);
        $this->assertCount(2, $inspection->items);
        $this->assertSame(
            [$this->assemblyProcess->id, $this->stitchingProcess->id],
            $inspection->items()->orderBy('model_process_id')->pluck('model_process_id')->all(),
        );
    }

    public function test_same_slot_is_rejected_even_with_a_different_area(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $this->createSession([$this->assembly->id], $roving);

        $this->expectException(ValidationException::class);

        app(RqcInspectionService::class)->create([
            'inspected_date' => '2026-11-02',
            'checking_time' => RqcInspection::MORNING,
            'cell_id' => $this->cell->id,
            'area_ids' => [$this->stitching->id],
            'purchase_order_id' => $this->purchaseOrder->id,
            'items' => [
                ['model_process_id' => $this->stitchingProcess->id, 'defects' => []],
            ],
        ], $roving);
    }

    public function test_another_roving_can_use_the_same_slot(): void
    {
        $first = User::factory()->assignedToAllModels()->create();
        $second = User::factory()->assignedToAllModels()->create();

        $this->createSession([$this->assembly->id], $first);
        $this->createSession([$this->stitching->id], $second);

        $this->assertSame(2, RqcInspection::query()->count());
    }

    public function test_area_can_be_added_on_correction_and_sample_is_recalculated(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $inspection = $this->createSession([$this->assembly->id], $roving);

        $this->actingAs($roving)
            ->put("/rqc/riwayat/{$inspection->id}", [
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $this->cell->id,
                'purchase_order_id' => $this->purchaseOrder->id,
                'area_ids' => [$this->assembly->id, $this->stitching->id],
                'items' => [
                    ['model_process_id' => $this->assemblyProcess->id, 'defects' => []],
                ],
            ])
            ->assertRedirect(route('rqc.history.show', $inspection));

        $inspection->refresh();

        $this->assertSame(
            [$this->assembly->id, $this->stitching->id],
            $inspection->areas()->orderBy('areas.id')->pluck('areas.id')->all(),
        );
        $this->assertSame(40, $inspection->sample_size);
        $this->assertTrue(
            $inspection->items()->where('model_process_id', $this->stitchingProcess->id)->exists(),
        );
    }

    public function test_removing_an_area_deletes_its_items_and_defects(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $assemblyDefect = $this->assemblyProcess->defects()->firstOrFail();
        $inspection = $this->createSession(
            [$this->assembly->id, $this->stitching->id],
            $roving,
            [
                [
                    'model_process_id' => $this->assemblyProcess->id,
                    'defects' => [
                        [
                            'process_defect_id' => $assemblyDefect->id,
                            'qty' => 1,
                            'action_plan' => 'Ganti komponen',
                            'root_cause' => 'Mesin tidak stabil',
                        ],
                    ],
                ],
                ['model_process_id' => $this->stitchingProcess->id, 'defects' => []],
            ],
        );

        $this->assertTrue(
            $inspection->items()->where('model_process_id', $this->assemblyProcess->id)->exists(),
        );

        $this->actingAs($roving)
            ->put("/rqc/riwayat/{$inspection->id}", [
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $this->cell->id,
                'purchase_order_id' => $this->purchaseOrder->id,
                'area_ids' => [$this->stitching->id],
                'items' => [
                    ['model_process_id' => $this->stitchingProcess->id, 'defects' => []],
                ],
            ])
            ->assertRedirect(route('rqc.history.show', $inspection));

        $inspection->refresh();

        $this->assertSame(
            [$this->stitching->id],
            $inspection->areas()->pluck('areas.id')->all(),
        );
        $this->assertFalse(
            $inspection->items()->where('model_process_id', $this->assemblyProcess->id)->exists(),
        );
        $this->assertSame(20, $inspection->sample_size);
        $this->assertSame(0, $inspection->total_defect);
    }

    public function test_last_area_can_not_be_removed(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $inspection = $this->createSession([$this->assembly->id], $roving);

        $this->actingAs($roving)
            ->put("/rqc/riwayat/{$inspection->id}", [
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $this->cell->id,
                'purchase_order_id' => $this->purchaseOrder->id,
                'area_ids' => [],
                'items' => [
                    ['model_process_id' => $this->assemblyProcess->id, 'defects' => []],
                ],
            ])
            ->assertSessionHasErrors('area_ids');
    }

    public function test_show_and_edit_payload_expose_multiple_areas(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $inspection = $this->createSession(
            [$this->assembly->id, $this->stitching->id],
            $roving,
        );

        $this->actingAs($roving)
            ->get("/rqc/riwayat/{$inspection->id}")
            ->assertInertia(fn ($page) => $page
                ->component('Rqc/Show')
                ->where('session.areas.0.name', 'Assembly')
                ->where('session.areas.1.name', 'Stitching')
            );

        $this->actingAs($roving)
            ->get("/rqc/riwayat/{$inspection->id}/edit")
            ->assertInertia(fn ($page) => $page
                ->component('Rqc/Edit')
                ->where('session.area_ids', [$this->assembly->id, $this->stitching->id])
                ->has('session.available_areas', 2)
                ->has('session.items', 2)
            );
    }

    public function test_check_session_ignores_area_and_returns_existing_session(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $inspection = $this->createSession(
            [$this->assembly->id, $this->stitching->id],
            $roving,
        );

        $this->actingAs($roving)
            ->getJson('/rqc/input/cek-sesi?'.http_build_query([
                'inspected_date' => '2026-11-02',
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $this->cell->id,
            ]))
            ->assertOk()
            ->assertJsonPath('exists', true)
            ->assertJsonPath('inspection_id', $inspection->id)
            ->assertJsonCount(2, 'areas');
    }

    /**
     * @param  array<int>  $areaIds
     * @param  array<int, array<string, mixed>>|null  $items
     */
    private function createSession(
        array $areaIds,
        ?User $roving = null,
        ?array $items = null,
    ): RqcInspection {
        $roving ??= User::factory()->assignedToAllModels()->create();

        $items ??= collect($areaIds)
            ->map(function (int $areaId): array {
                $process = ModelProcess::query()
                    ->where('model_id', $this->purchaseOrder->model_id)
                    ->where('area_id', $areaId)
                    ->firstOrFail();

                return ['model_process_id' => $process->id, 'defects' => []];
            })
            ->all();

        return app(RqcInspectionService::class)->create([
            'inspected_date' => '2026-11-02',
            'checking_time' => RqcInspection::MORNING,
            'cell_id' => $this->cell->id,
            'area_ids' => $areaIds,
            'purchase_order_id' => $this->purchaseOrder->id,
            'items' => $items,
        ], $roving);
    }
}
