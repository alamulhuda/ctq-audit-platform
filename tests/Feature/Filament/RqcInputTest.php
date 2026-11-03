<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\RqcInspections\Pages\CreateRqcInspection;
use App\Filament\Resources\RqcInspections\Pages\ListRqcInspections;
use App\Models\Area;
use App\Models\Cell;
use App\Models\CtqType;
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
use Livewire\Livewire;
use Tests\TestCase;

class RqcInputTest extends TestCase
{
    use RefreshDatabase;

    protected PurchaseOrder $purchaseOrder;

    protected Area $area;

    protected Cell $cell;

    protected ModelProcess $process;

    protected ProcessDefect $lineUp;

    protected ProcessDefect $heelHeight;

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
        $this->heelHeight = $this->process->defects()->where('name', 'HEEL HEIGHT')->firstOrFail();
    }

    public function test_form_builds_process_rows_from_setup_when_po_and_area_are_selected(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateRqcInspection::class)
            ->set('data.model_id', $this->purchaseOrder->model_id)
            ->set('data.purchase_order_id', $this->purchaseOrder->id)
            ->set('data.area_id', $this->area->id)
            ->assertFormSet(function (array $state): void {
                $this->assertCount(1, $state['items']);
                $this->assertContains($this->process->id, array_column($state['items'], 'model_process_id'));

                $item = collect($state['items'])->firstWhere('model_process_id', $this->process->id);

                $this->assertCount(2, $item['defects']);
                $this->assertContains($this->lineUp->id, array_column($item['defects'], 'process_defect_id'));
            });
    }

    public function test_purchase_order_is_disabled_until_a_model_is_selected(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateRqcInspection::class)
            ->assertFormFieldDisabled('purchase_order_id')
            ->set('data.model_id', $this->purchaseOrder->model_id)
            ->assertFormFieldEnabled('purchase_order_id');
    }

    public function test_po_search_only_returns_pos_for_the_selected_model(): void
    {
        $otherPo = PurchaseOrder::query()
            ->whereKeyNot($this->purchaseOrder->id)
            ->firstOrFail();

        $this->actingAs(User::factory()->admin()->create());

        $component = Livewire::test(CreateRqcInspection::class)
            ->set('data.model_id', $this->purchaseOrder->model_id);

        $poField = $component->instance()
            ->getSchema('form')
            ->getFlatFields()['purchase_order_id'];

        $options = $poField->getOptions();
        $results = $poField->getSearchResults('');

        $this->assertArrayHasKey($this->purchaseOrder->id, $options);
        $this->assertArrayNotHasKey($otherPo->id, $options);
        $this->assertArrayHasKey($this->purchaseOrder->id, $results);
        $this->assertArrayNotHasKey($otherPo->id, $results);
    }

    public function test_changing_the_model_clears_the_po_and_items(): void
    {
        $otherModelId = ProductionModel::query()
            ->whereKeyNot($this->purchaseOrder->model_id)
            ->value('id');

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateRqcInspection::class)
            ->set('data.model_id', $this->purchaseOrder->model_id)
            ->set('data.purchase_order_id', $this->purchaseOrder->id)
            ->set('data.area_id', $this->area->id)
            ->assertNotSet('data.items', [])
            ->set('data.model_id', $otherModelId)
            ->assertSet('data.purchase_order_id', null)
            ->assertSet('data.items', []);
    }

    public function test_po_must_belong_to_the_selected_model(): void
    {
        $otherModelId = ProductionModel::query()
            ->whereKeyNot($this->purchaseOrder->model_id)
            ->value('id');

        $roving = User::factory()->create();
        $payload = $this->payload(['model_id' => $otherModelId]);

        $this->expectException(ValidationException::class);

        app(RqcInspectionService::class)->create($payload, $roving);
    }

    public function test_admin_can_submit_an_rqc_session_on_behalf_of_a_roving(): void
    {
        $roving = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin);

        Livewire::test(CreateRqcInspection::class)
            ->fillForm($this->payload(['user_id' => $roving->id]))
            ->call('create')
            ->assertHasNoFormErrors();

        $inspection = RqcInspection::query()->with('items.defects')->firstOrFail();

        $this->assertSame($roving->id, $inspection->user_id);
        $this->assertSame($admin->id, $inspection->created_by);
        $this->assertSame($this->purchaseOrder->model_id, $inspection->model_id);
        $this->assertSame($this->area->id, $inspection->area_id);
        $this->assertSame($this->cell->id, $inspection->cell_id);
        $this->assertSame('2026-11-02', $inspection->inspected_date->toDateString());
        $this->assertSame(RqcInspection::MORNING, $inspection->checking_time);

        $item = $inspection->items->firstOrFail();

        $this->assertSame($this->process->id, $item->model_process_id);
        $this->assertSame($this->process->ctq_type_id, $item->ctq_type_id);
        $this->assertSame(20, $item->qty_check);
        $this->assertSame(5, $item->qty_defect);
        $this->assertCount(2, $item->defects);
        $this->assertSame(5, $inspection->total_defect);
        $this->assertSame(0.25, $inspection->defect_rate);
        $this->assertSame(0.75, $inspection->pass_rate);
    }

    public function test_rqc_item_stores_a_snapshot_of_ctq_type_and_qty_check(): void
    {
        $roving = User::factory()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), $roving);
        $item = $inspection->items()->firstOrFail();
        $originalTypeId = $item->ctq_type_id;

        $newType = CtqType::query()->where('name', 'FUNCTION')->firstOrFail();
        $this->process->update(['ctq_type_id' => $newType->id, 'qty_check_default' => 30]);

        $item->refresh();

        $this->assertSame($originalTypeId, $item->ctq_type_id);
        $this->assertSame(20, $item->qty_check);
    }

    public function test_qty_defect_recalculates_when_a_defect_is_changed_or_deleted(): void
    {
        $roving = User::factory()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), $roving);
        $item = $inspection->items()->firstOrFail();
        $lineUp = $item->defects()->where('process_defect_id', $this->lineUp->id)->firstOrFail();

        $lineUp->update(['qty' => 8]);
        $this->assertSame(10, $item->fresh()->qty_defect);

        $lineUp->delete();
        $this->assertSame(2, $item->fresh()->qty_defect);
    }

    public function test_defect_total_can_not_exceed_qty_check(): void
    {
        $roving = User::factory()->create();
        $payload = $this->payload();
        $payload['items'][0]['defects'][0]['qty'] = 21;

        $this->expectException(ValidationException::class);

        app(RqcInspectionService::class)->create($payload, $roving);
    }

    public function test_same_session_can_not_be_submitted_twice(): void
    {
        $roving = User::factory()->create();
        $service = app(RqcInspectionService::class);
        $service->create($this->payload(), $roving);

        $this->expectException(ValidationException::class);

        $service->create($this->payload(), $roving);
    }

    public function test_admin_sees_every_rqc_session(): void
    {
        $roving = User::factory()->create();
        $otherRoving = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $own = app(RqcInspectionService::class)->create($this->payload(), $roving);
        $other = app(RqcInspectionService::class)->create($this->payload(), $otherRoving);

        $this->actingAs($admin);
        Livewire::test(ListRqcInspections::class)
            ->assertCanSeeTableRecords([$own, $other]);
    }

    public function test_auditor_can_not_open_rqc_input(): void
    {
        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)->get('/admin/rqc-inspections')->assertForbidden();
        $this->actingAs($auditor)->get('/admin/rqc-inspections/create')->assertForbidden();
    }

    public function test_admin_can_open_rqc_pages(): void
    {
        $admin = User::factory()->admin()->create();
        $roving = User::factory()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), $roving);

        $this->actingAs($admin)->get('/admin/rqc-inspections')->assertOk();
        $this->actingAs($admin)->get('/admin/rqc-inspections/create')->assertOk();
        $this->actingAs($admin)->get("/admin/rqc-inspections/{$inspection->id}")->assertOk();
    }

    public function test_roving_can_not_open_the_panel_at_all(): void
    {
        $roving = User::factory()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), $roving);

        $this->actingAs($roving)->get('/admin/rqc-inspections')->assertForbidden();
        $this->actingAs($roving)->get("/admin/rqc-inspections/{$inspection->id}")->assertForbidden();
    }

    public function test_admin_must_pick_the_roving_being_inspected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(ValidationException::class);

        app(RqcInspectionService::class)->create($this->payload(), $admin);
    }

    public function test_admin_can_not_pick_a_non_roving_user(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();

        $this->expectException(ValidationException::class);

        app(RqcInspectionService::class)->create(
            $this->payload(['user_id' => $otherAdmin->id]),
            $admin,
        );
    }

    public function test_roving_can_not_submit_on_behalf_of_someone_else(): void
    {
        $roving = User::factory()->create();
        $otherRoving = User::factory()->create();

        $this->expectException(ValidationException::class);

        app(RqcInspectionService::class)->create(
            $this->payload(['user_id' => $otherRoving->id]),
            $roving,
        );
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
            'model_id' => $this->purchaseOrder->model_id,
            'purchase_order_id' => $this->purchaseOrder->id,
            'area_id' => $this->area->id,
            'note' => 'Catatan sesi',
            'items' => [
                [
                    'model_process_id' => $this->process->id,
                    'ctq_type_id' => $this->process->ctq_type_id,
                    'qty_check' => $this->process->qty_check_default,
                    'defects' => [
                        ['process_defect_id' => $this->lineUp->id, 'qty' => 3],
                        ['process_defect_id' => $this->heelHeight->id, 'qty' => 2],
                    ],
                    'photo' => null,
                    'action_plan' => 'Ganti komponen',
                    'photo_action_plan' => null,
                    'stop_line_duration' => '10 menit',
                    'root_cause' => 'Mesin tidak stabil',
                    'corrective' => 'Kalibrasi ulang',
                ],
            ],
        ], $overrides);
    }
}
