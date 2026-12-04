<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\RqcInspections\Pages\CreateRqcInspection;
use App\Filament\Resources\RqcInspections\Pages\EditRqcInspection;
use App\Filament\Resources\RqcInspections\Pages\ListRqcInspections;
use App\Filament\Resources\RqcInspections\RqcInspectionResource;
use App\Models\Area;
use App\Models\Cell;
use App\Models\CtqType;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\RqcItemDefect;
use App\Models\User;
use App\Services\RqcInspectionService;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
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
            ->set('data.area_ids', [$this->area->id])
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
            ->set('data.area_ids', [$this->area->id])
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

        $roving = User::factory()->assignedToAllModels()->create();
        $payload = $this->payload(['model_id' => $otherModelId]);

        $this->expectException(ValidationException::class);

        app(RqcInspectionService::class)->create($payload, $roving);
    }

    public function test_admin_can_submit_an_rqc_session_on_behalf_of_a_roving(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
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
        $this->assertSame(
            [$this->area->id],
            $inspection->areas()->pluck('areas.id')->all(),
        );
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
        $roving = User::factory()->assignedToAllModels()->create();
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
        $roving = User::factory()->assignedToAllModels()->create();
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
        $roving = User::factory()->assignedToAllModels()->create();
        $payload = $this->payload();
        $payload['items'][$this->process->id]['defects'][$this->lineUp->id]['qty'] = 21;

        $this->expectException(ValidationException::class);

        app(RqcInspectionService::class)->create($payload, $roving);
    }

    public function test_session_sample_is_the_sum_of_process_qty_check(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $payload = $this->payload();

        for ($index = 1; $index <= 4; $index++) {
            [$process, $defect] = $this->createProcess("Extra process {$index}", 30);

            $payload['items'][] = [
                'model_process_id' => $process->id,
                'ctq_type_id' => $process->ctq_type_id,
                'qty_check' => 30,
                'defects' => [
                    [
                        'process_defect_id' => $defect->id,
                        'qty' => 1,
                        'action_plan' => 'Ganti komponen',
                        'root_cause' => 'Mesin tidak stabil',
                    ],
                ],
            ];
        }

        $inspection = app(RqcInspectionService::class)->create($payload, $roving);

        $this->assertCount(5, $inspection->items);
        $this->assertSame(140, $inspection->sample_size);
        $this->assertSame(20, $inspection->items()->where('model_process_id', $this->process->id)->value('qty_check'));
        $this->assertSame(30, $inspection->items()->where('model_process_id', $process->id)->value('qty_check'));
    }

    public function test_defect_per_process_is_limited_to_its_qty_check(): void
    {
        $this->process->update(['qty_check_default' => 10]);

        $payload = $this->payload();
        $payload['items'][$this->process->id]['defects'][$this->lineUp->id]['qty'] = 11;

        $this->expectException(ValidationException::class);

        app(RqcInspectionService::class)->create(
            $payload,
            User::factory()->assignedToAllModels()->create(),
        );
    }

    public function test_same_session_can_not_be_submitted_twice(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $service = app(RqcInspectionService::class);
        $service->create($this->payload(), $roving);

        $this->expectException(ValidationException::class);

        $service->create($this->payload(), $roving);
    }

    public function test_third_session_for_the_same_cell_warns_but_is_saved(): void
    {
        $service = app(RqcInspectionService::class);

        $first = $service->create($this->payload(), User::factory()->assignedToAllModels()->create());
        $second = $service->create(
            $this->payload(['checking_time' => RqcInspection::AFTERNOON]),
            User::factory()->assignedToAllModels()->create(),
        );

        $this->assertNull($service->overflowWarning($first));
        $this->assertNull($service->overflowWarning($second));

        $third = $service->create($this->payload(), User::factory()->assignedToAllModels()->create());

        $this->assertSame(3, RqcInspection::query()
            ->whereDate('inspected_date', '2026-11-02')
            ->where('cell_id', $this->cell->id)
            ->count());

        $warning = (string) $service->overflowWarning($third);

        $this->assertStringContainsString('melewati target 2 sesi', $warning);
        $this->assertStringContainsString('total sampel cell menjadi 60 pcs', $warning);
    }

    public function test_admin_sees_every_rqc_session(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $otherRoving = User::factory()->assignedToAllModels()->create();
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
        $roving = User::factory()->assignedToAllModels()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), $roving);

        $this->actingAs($admin)->get('/admin/rqc-inspections')->assertOk();
        $this->actingAs($admin)->get('/admin/rqc-inspections/create')->assertOk();
        $this->actingAs($admin)->get("/admin/rqc-inspections/{$inspection->id}")->assertOk();
        $this->actingAs($admin)->get("/admin/rqc-inspections/{$inspection->id}/edit")->assertOk();
    }

    public function test_rqc_can_not_be_created_for_an_inactive_model(): void
    {
        $this->purchaseOrder->model->update(['is_active' => false]);

        $this->expectException(ValidationException::class);

        app(RqcInspectionService::class)->create($this->payload(), User::factory()->assignedToAllModels()->create());
    }

    public function test_inactive_models_are_not_offered_in_the_admin_form(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->purchaseOrder->model->update(['is_active' => false]);

        $field = Livewire::test(CreateRqcInspection::class)
            ->instance()
            ->getSchema('form')
            ->getFlatFields()['model_id'];

        $this->assertArrayNotHasKey($this->purchaseOrder->model_id, $field->getOptions());
    }

    public function test_inactive_model_tab_is_hidden_but_sessions_stay_visible(): void
    {
        $admin = User::factory()->admin()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), User::factory()->assignedToAllModels()->create());

        $this->purchaseOrder->model->update(['is_active' => false]);

        $this->actingAs($admin);

        $component = Livewire::test(ListRqcInspections::class);

        $this->assertArrayNotHasKey('model_'.$this->purchaseOrder->model_id, $component->instance()->getTabs());

        $component->assertCanSeeTableRecords([$inspection]);
    }

    public function test_session_of_an_inactive_model_can_still_be_corrected(): void
    {
        $admin = User::factory()->admin()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), User::factory()->assignedToAllModels()->create());

        $this->purchaseOrder->model->update(['is_active' => false]);

        $this->actingAs($admin)
            ->get("/admin/rqc-inspections/{$inspection->id}/edit")
            ->assertOk();

        $component = Livewire::test(EditRqcInspection::class, ['record' => $inspection->getKey()]);
        $state = $component->get('data');
        $itemKey = array_key_first($state['items']);
        $defectKey = array_key_first($state['items'][$itemKey]['defects']);
        $defectId = $state['items'][$itemKey]['defects'][$defectKey]['process_defect_id'];

        $component
            ->set("data.items.{$itemKey}.defects.{$defectKey}.root_cause", 'Diperbaiki setelah model nonaktif')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(
            'Diperbaiki setelah model nonaktif',
            $inspection->fresh()->items()->firstOrFail()->defects()
                ->where('process_defect_id', $defectId)
                ->value('root_cause'),
        );
    }

    public function test_correction_opens_the_edit_page_instead_of_a_modal(): void
    {
        $admin = User::factory()->admin()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), User::factory()->assignedToAllModels()->create());

        $this->actingAs($admin);

        Livewire::test(ListRqcInspections::class)
            ->assertTableActionHasUrl(
                'edit',
                RqcInspectionResource::getUrl('edit', ['record' => $inspection]),
                $inspection,
            );
    }

    public function test_admin_can_delete_an_rqc_session_from_the_table(): void
    {
        $admin = User::factory()->admin()->create();
        $inspection = app(RqcInspectionService::class)->create(
            $this->payload(),
            User::factory()->assignedToAllModels()->create(),
        );
        $itemIds = $inspection->items()->pluck('id')->all();

        $this->actingAs($admin);

        $this->assertTrue(RqcInspectionResource::canDelete($inspection));

        Livewire::test(ListRqcInspections::class)
            ->callTableAction('delete', $inspection)
            ->assertHasNoTableActionErrors();

        $this->assertModelMissing($inspection);
        $this->assertDatabaseMissing('rqc_items', [
            'rqc_inspection_id' => $inspection->id,
        ]);
        $this->assertSame(
            0,
            RqcItemDefect::query()->whereIn('rqc_item_id', $itemIds)->count(),
        );
        $this->assertDatabaseMissing('rqc_inspection_areas', [
            'rqc_inspection_id' => $inspection->id,
        ]);
        $this->assertDatabaseHas('activity_log', [
            'event' => 'deleted',
            'subject_type' => RqcInspection::class,
            'subject_id' => $inspection->id,
        ]);
    }

    public function test_admin_can_bulk_delete_rqc_sessions(): void
    {
        $admin = User::factory()->admin()->create();
        $roving = User::factory()->assignedToAllModels()->create();
        $first = app(RqcInspectionService::class)->create($this->payload(), $roving);
        $second = app(RqcInspectionService::class)->create(
            $this->payload(['inspected_date' => '2026-11-03']),
            $roving,
        );

        $this->actingAs($admin);

        Livewire::test(ListRqcInspections::class)
            ->callTableBulkAction('delete', [$first, $second])
            ->assertHasNoTableBulkActionErrors();

        $this->assertModelMissing($first);
        $this->assertModelMissing($second);
        $this->assertDatabaseMissing('rqc_items', ['rqc_inspection_id' => $first->id]);
        $this->assertDatabaseMissing('rqc_items', ['rqc_inspection_id' => $second->id]);
        $this->assertDatabaseMissing('rqc_inspection_areas', ['rqc_inspection_id' => $first->id]);
        $this->assertDatabaseMissing('rqc_inspection_areas', ['rqc_inspection_id' => $second->id]);
    }

    public function test_admin_can_delete_an_rqc_session_from_the_correction_page(): void
    {
        $admin = User::factory()->admin()->create();
        $inspection = app(RqcInspectionService::class)->create(
            $this->payload(),
            User::factory()->assignedToAllModels()->create(),
        );

        $this->actingAs($admin);

        Livewire::test(EditRqcInspection::class, ['record' => $inspection->getKey()])
            ->callAction('delete')
            ->assertRedirect(RqcInspectionResource::getUrl('index'));

        $this->assertModelMissing($inspection);
    }

    public function test_roving_and_auditor_can_not_delete_an_rqc_session(): void
    {
        $inspection = app(RqcInspectionService::class)->create(
            $this->payload(),
            User::factory()->assignedToAllModels()->create(),
        );

        $this->actingAs(User::factory()->create());
        $this->assertFalse(RqcInspectionResource::canDelete($inspection));

        $this->actingAs(User::factory()->auditor()->create());
        $this->assertFalse(RqcInspectionResource::canDelete($inspection));
    }

    public function test_admin_correction_updates_quantities_without_changing_the_snapshot(): void
    {
        $admin = User::factory()->admin()->create();
        $roving = User::factory()->assignedToAllModels()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), $roving);
        $snapshotTypeId = $inspection->items()->firstOrFail()->ctq_type_id;

        $newType = CtqType::query()->where('name', 'FUNCTION')->firstOrFail();
        $this->process->update(['ctq_type_id' => $newType->id, 'qty_check_default' => 30]);

        $this->actingAs($admin);

        $component = Livewire::test(EditRqcInspection::class, ['record' => $inspection->getKey()])
            ->assertFormFieldDisabled('model_id');

        $state = $component->get('data');
        $itemKey = array_key_first($state['items']);
        $defectKey = array_key_first($state['items'][$itemKey]['defects']);
        $defectId = $state['items'][$itemKey]['defects'][$defectKey]['process_defect_id'];

        $component
            ->set("data.items.{$itemKey}.defects.{$defectKey}.qty", 9)
            ->set("data.items.{$itemKey}.defects.{$defectKey}.root_cause", 'Bearing aus')
            ->call('save')
            ->assertHasNoFormErrors();

        $item = $inspection->fresh()->items()->firstOrFail();
        $defect = $item->defects()->where('process_defect_id', $defectId)->firstOrFail();

        $this->assertSame(9, $defect->qty);
        $this->assertSame('Bearing aus', $defect->root_cause);
        $this->assertSame(11, $item->qty_defect);
        $this->assertSame('Bearing aus', $item->root_cause);
        $this->assertSame($snapshotTypeId, $item->ctq_type_id);
        $this->assertSame(20, $item->qty_check);
    }

    public function test_qty_check_stays_locked_to_the_setup_snapshot_on_correction(): void
    {
        $admin = User::factory()->admin()->create();
        $inspection = app(RqcInspectionService::class)->create(
            $this->payload(),
            User::factory()->assignedToAllModels()->create(),
        );

        $this->actingAs($admin);

        $component = Livewire::test(EditRqcInspection::class, ['record' => $inspection->getKey()]);
        $itemKey = array_key_first($component->get('data.items'));

        $component
            ->set("data.items.{$itemKey}.qty_check", 30)
            ->call('save')
            ->assertHasNoFormErrors();

        $item = $inspection->fresh()->items()->firstOrFail();

        $this->assertSame(20, $item->qty_check);
        $this->assertSame(20, $inspection->fresh()->sample_size);
    }

    public function test_admin_can_swap_the_process_of_a_row_on_correction(): void
    {
        $admin = User::factory()->admin()->create();
        $inspection = app(RqcInspectionService::class)->create(
            $this->payload(),
            User::factory()->assignedToAllModels()->create(),
        );
        [$replacement, $replacementDefect] = $this->createProcess('Replacement process', 25);

        $this->actingAs($admin);

        $component = Livewire::test(EditRqcInspection::class, ['record' => $inspection->getKey()]);
        $itemKey = array_key_first($component->get('data.items'));

        $component
            ->set("data.items.{$itemKey}.model_process_id", $replacement->id)
            ->set("data.items.{$itemKey}.defects", [
                $replacementDefect->id => [
                    'process_defect_id' => $replacementDefect->id,
                    'qty' => 1,
                    'action_plan' => 'Ganti komponen',
                    'root_cause' => 'Mesin tidak stabil',
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $inspection->refresh();

        $this->assertFalse(
            $inspection->items()->where('model_process_id', $this->process->id)->exists(),
        );

        $item = $inspection->items()->where('model_process_id', $replacement->id)->firstOrFail();

        $this->assertSame($replacement->ctq_type_id, $item->ctq_type_id);
        $this->assertSame(25, $item->qty_check);
        $this->assertSame(1, $item->qty_defect);
        $this->assertTrue(
            $item->defects()->where('process_defect_id', $replacementDefect->id)->exists(),
        );
    }

    public function test_admin_can_add_a_process_row_on_correction(): void
    {
        $admin = User::factory()->admin()->create();
        $inspection = app(RqcInspectionService::class)->create(
            $this->payload(),
            User::factory()->assignedToAllModels()->create(),
        );
        [$added, $addedDefect] = $this->createProcess('Added process', 25);

        $this->actingAs($admin);

        $component = Livewire::test(EditRqcInspection::class, ['record' => $inspection->getKey()]);
        $items = $component->get('data.items');

        $items['added-process'] = [
            'model_process_id' => $added->id,
            'ctq_type_id' => $added->ctq_type_id,
            'qty_check' => 25,
            'defects' => [
                $addedDefect->id => [
                    'process_defect_id' => $addedDefect->id,
                    'qty' => 1,
                    'action_plan' => 'Ganti komponen',
                    'root_cause' => 'Mesin tidak stabil',
                ],
            ],
        ];

        $component
            ->set('data.items', $items)
            ->call('save')
            ->assertHasNoFormErrors();

        $inspection->refresh();

        $this->assertSame(45, $inspection->sample_size);
        $this->assertSame(
            1,
            $inspection->items()->where('model_process_id', $added->id)->value('qty_defect'),
        );
    }

    public function test_admin_can_remove_a_process_row_on_correction(): void
    {
        $admin = User::factory()->admin()->create();
        [$extra] = $this->createProcess('Removable process', 25);

        $payload = $this->payload();
        $payload['items'][$extra->id] = [
            'model_process_id' => $extra->id,
            'ctq_type_id' => $extra->ctq_type_id,
            'qty_check' => 25,
            'defects' => [],
        ];
        $inspection = app(RqcInspectionService::class)->create(
            $payload,
            User::factory()->assignedToAllModels()->create(),
        );

        $this->assertSame(45, $inspection->sample_size);

        $this->actingAs($admin);

        $component = Livewire::test(EditRqcInspection::class, ['record' => $inspection->getKey()]);
        $items = collect($component->get('data.items'))
            ->reject(fn (array $item): bool => (int) $item['model_process_id'] === $extra->id)
            ->all();

        $component
            ->set('data.items', $items)
            ->call('save')
            ->assertHasNoFormErrors();

        $inspection->refresh();

        $this->assertFalse(
            $inspection->items()->where('model_process_id', $extra->id)->exists(),
        );
        $this->assertSame(20, $inspection->sample_size);
    }

    public function test_correction_keeps_the_setup_qty_check_when_the_payload_tries_to_change_it(): void
    {
        $admin = User::factory()->admin()->create();
        $inspection = app(RqcInspectionService::class)->create(
            $this->payload(),
            User::factory()->assignedToAllModels()->create(),
        );

        $payload = $this->payload(['user_id' => $inspection->user_id]);
        $payload['items'][$this->process->id]['qty_check'] = 4;

        app(RqcInspectionService::class)->update($inspection, $payload, $admin);

        $item = $inspection->fresh()->items()->firstOrFail();

        $this->assertSame(20, $item->qty_check);
        $this->assertSame(5, $item->qty_defect);
    }

    public function test_creation_uses_the_setup_qty_check_even_when_the_form_sends_another_value(): void
    {
        $admin = User::factory()->admin()->create();
        $roving = User::factory()->assignedToAllModels()->create();
        $payload = $this->payload(['user_id' => $roving->id]);
        $payload['items'][$this->process->id]['qty_check'] = 30;

        $this->actingAs($admin);

        Livewire::test(CreateRqcInspection::class)
            ->fillForm($payload)
            ->call('create')
            ->assertHasNoFormErrors();

        $inspection = RqcInspection::query()->firstOrFail();

        $this->assertSame(20, $inspection->sample_size);
        $this->assertSame(20, $inspection->items()->firstOrFail()->qty_check);
    }

    public function test_correction_rejects_a_duplicate_session(): void
    {
        $admin = User::factory()->admin()->create();
        $roving = User::factory()->assignedToAllModels()->create();
        $service = app(RqcInspectionService::class);
        $service->create($this->payload(), $roving);
        $afternoon = $service->create($this->payload(['checking_time' => RqcInspection::AFTERNOON]), $roving);

        $this->expectException(ValidationException::class);

        $service->update($afternoon, $this->payload(), $admin);
    }

    public function test_correction_rejects_changing_the_model(): void
    {
        $admin = User::factory()->admin()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), User::factory()->assignedToAllModels()->create());
        $otherModelId = ProductionModel::query()
            ->whereKeyNot($this->purchaseOrder->model_id)
            ->value('id');

        $this->expectException(ValidationException::class);

        app(RqcInspectionService::class)->update(
            $inspection,
            $this->payload(['model_id' => $otherModelId]),
            $admin,
        );
    }

    public function test_roving_can_correct_own_session_but_not_another_roving_session(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $otherRoving = User::factory()->assignedToAllModels()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), $roving);

        app(RqcInspectionService::class)->update($inspection, $this->payload(), $roving);

        $this->assertSame(5, $inspection->fresh()->total_defect);

        $this->expectException(ValidationException::class);

        app(RqcInspectionService::class)->update($inspection, $this->payload(), $otherRoving);
    }

    public function test_roving_filter_narrows_the_table(): void
    {
        $admin = User::factory()->admin()->create();
        $roving = User::factory()->assignedToAllModels()->create();
        $otherRoving = User::factory()->assignedToAllModels()->create();

        $own = app(RqcInspectionService::class)->create($this->payload(), $roving);
        $other = app(RqcInspectionService::class)->create($this->payload(), $otherRoving);

        $this->actingAs($admin);

        Livewire::test(ListRqcInspections::class)
            ->filterTable('user_id', $roving->id)
            ->assertCanSeeTableRecords([$own])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_model_tabs_split_sessions_by_model(): void
    {
        $admin = User::factory()->admin()->create();
        $roving = User::factory()->assignedToAllModels()->create();

        $galaxyInspection = app(RqcInspectionService::class)->create($this->payload(), $roving);
        [$duramoPayload, $duramoModelId] = $this->duramoPayload();
        $duramoInspection = app(RqcInspectionService::class)->create($duramoPayload, $roving);

        $this->actingAs($admin);

        Livewire::test(ListRqcInspections::class)
            ->assertCanSeeTableRecords([$galaxyInspection, $duramoInspection])
            ->set('activeTab', 'model_'.$this->purchaseOrder->model_id)
            ->assertCanSeeTableRecords([$galaxyInspection])
            ->assertCanNotSeeTableRecords([$duramoInspection])
            ->set('activeTab', 'model_'.$duramoModelId)
            ->assertCanSeeTableRecords([$duramoInspection])
            ->assertCanNotSeeTableRecords([$galaxyInspection]);
    }

    public function test_form_builds_rows_from_multiple_areas(): void
    {
        $stitching = Area::query()->where('name', 'Stitching')->firstOrFail();
        $stitchingProcess = ModelProcess::query()
            ->where('model_id', $this->purchaseOrder->model_id)
            ->where('area_id', $stitching->id)
            ->firstOrFail();

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateRqcInspection::class)
            ->set('data.model_id', $this->purchaseOrder->model_id)
            ->set('data.purchase_order_id', $this->purchaseOrder->id)
            ->set('data.area_ids', [$this->area->id, $stitching->id])
            ->assertFormSet(function (array $state) use ($stitchingProcess): void {
                $this->assertCount(2, $state['items']);
                $this->assertContains(
                    $stitchingProcess->id,
                    array_column($state['items'], 'model_process_id'),
                );
            });
    }

    public function test_admin_can_submit_a_multi_area_session(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $stitching = Area::query()->where('name', 'Stitching')->firstOrFail();
        $stitchingProcess = ModelProcess::query()
            ->where('model_id', $this->purchaseOrder->model_id)
            ->where('area_id', $stitching->id)
            ->firstOrFail();
        $payload = $this->payload([
            'user_id' => $roving->id,
            'area_ids' => [$this->area->id, $stitching->id],
        ]);
        $payload['items'][$stitchingProcess->id] = [
            'model_process_id' => $stitchingProcess->id,
            'ctq_type_id' => $stitchingProcess->ctq_type_id,
            'qty_check' => $stitchingProcess->qty_check_default,
            'defects' => [],
        ];

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateRqcInspection::class)
            ->fillForm($payload)
            ->call('create')
            ->assertHasNoFormErrors();

        $inspection = RqcInspection::query()->firstOrFail();

        $this->assertSame(
            [$this->area->id, $stitching->id],
            $inspection->areas()->orderBy('areas.id')->pluck('areas.id')->all(),
        );
        $this->assertSame(40, $inspection->sample_size);
        $this->assertCount(2, $inspection->items);
    }

    public function test_admin_can_add_an_area_on_correction(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $stitching = Area::query()->where('name', 'Stitching')->firstOrFail();
        $stitchingProcess = ModelProcess::query()
            ->where('model_id', $this->purchaseOrder->model_id)
            ->where('area_id', $stitching->id)
            ->firstOrFail();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), $roving);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(EditRqcInspection::class, ['record' => $inspection->getKey()])
            ->set('data.area_ids', [$this->area->id, $stitching->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $inspection->refresh();

        $this->assertSame(
            [$this->area->id, $stitching->id],
            $inspection->areas()->orderBy('areas.id')->pluck('areas.id')->all(),
        );
        $this->assertSame(40, $inspection->sample_size);
        $this->assertTrue(
            $inspection->items()->where('model_process_id', $stitchingProcess->id)->exists(),
        );
    }

    public function test_view_and_export_show_all_areas(): void
    {
        $admin = User::factory()->admin()->create();
        $stitching = Area::query()->where('name', 'Stitching')->firstOrFail();
        $stitchingProcess = ModelProcess::query()
            ->where('model_id', $this->purchaseOrder->model_id)
            ->where('area_id', $stitching->id)
            ->firstOrFail();
        $payload = $this->payload([
            'area_ids' => [$this->area->id, $stitching->id],
        ]);
        $payload['items'][$stitchingProcess->id] = [
            'model_process_id' => $stitchingProcess->id,
            'ctq_type_id' => $stitchingProcess->ctq_type_id,
            'qty_check' => $stitchingProcess->qty_check_default,
            'defects' => [],
        ];
        $inspection = app(RqcInspectionService::class)->create(
            $payload,
            User::factory()->assignedToAllModels()->create(),
        );

        $this->actingAs($admin);

        $this->get("/admin/rqc-inspections/{$inspection->id}")
            ->assertOk()
            ->assertSee('Assembly')
            ->assertSee('Stitching');

        $component = Livewire::test(ListRqcInspections::class)
            ->callAction('exportXlsx')
            ->assertFileDownloaded();

        $text = $this->readDownloadedXlsxText(
            base64_decode(data_get($component->effects, 'download.content')),
        );

        $this->assertStringContainsString('Assembly, Stitching', $text);
    }

    public function test_area_filter_matches_sessions_containing_that_area(): void
    {
        $admin = User::factory()->admin()->create();
        $roving = User::factory()->assignedToAllModels()->create();
        $stitching = Area::query()->where('name', 'Stitching')->firstOrFail();
        $stitchingProcess = ModelProcess::query()
            ->where('model_id', $this->purchaseOrder->model_id)
            ->where('area_id', $stitching->id)
            ->firstOrFail();
        $assemblyOnly = app(RqcInspectionService::class)->create(
            $this->payload(['inspected_date' => '2026-11-02']),
            $roving,
        );
        $multiPayload = $this->payload([
            'inspected_date' => '2026-11-03',
            'area_ids' => [$this->area->id, $stitching->id],
        ]);
        $multiPayload['items'][$stitchingProcess->id] = [
            'model_process_id' => $stitchingProcess->id,
            'ctq_type_id' => $stitchingProcess->ctq_type_id,
            'qty_check' => $stitchingProcess->qty_check_default,
            'defects' => [],
        ];
        $multi = app(RqcInspectionService::class)->create($multiPayload, $roving);

        $this->actingAs($admin);

        Livewire::test(ListRqcInspections::class)
            ->filterTable('area_ids', [$stitching->id])
            ->assertCanSeeTableRecords([$multi])
            ->assertCanNotSeeTableRecords([$assemblyOnly]);
    }

    public function test_export_action_downloads_the_filtered_sessions_as_xlsx(): void
    {
        $admin = User::factory()->admin()->create();
        app(RqcInspectionService::class)->create($this->payload(), User::factory()->assignedToAllModels()->create());

        $this->actingAs($admin);

        $component = Livewire::test(ListRqcInspections::class)
            ->callAction('exportXlsx')
            ->assertFileDownloaded();

        $text = $this->readDownloadedXlsxText(
            base64_decode(data_get($component->effects, 'download.content')),
        );

        $this->assertStringContainsString('Tanggal', $text);
        $this->assertStringContainsString('902069753', $text);
        $this->assertStringContainsString('LINE UP', $text);
        $this->assertStringContainsString('Back height/ Quarter', $text);
        $this->assertStringContainsString('Assembly', $text);
    }

    private function readDownloadedXlsxText(string $binary): string
    {
        $temp = tempnam(sys_get_temp_dir(), 'rqc-xlsx-');
        file_put_contents($temp, $binary);

        try {
            $spreadsheet = IOFactory::load($temp);
            $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
            $spreadsheet->disconnectWorksheets();
        } finally {
            @unlink($temp);
        }

        return collect($rows)
            ->flatten()
            ->filter(fn ($value): bool => $value !== null && $value !== '')
            ->implode(' | ');
    }

    /**
     * Setup minimal untuk model kedua supaya tab per model bisa diuji.
     *
     * @return array{0: array<string, mixed>, 1: int}
     */
    protected function duramoPayload(): array
    {
        $purchaseOrder = PurchaseOrder::query()->where('po_number', 'MTF-0046039874')->firstOrFail();

        $process = ModelProcess::query()->create([
            'model_id' => $purchaseOrder->model_id,
            'area_id' => $this->area->id,
            'name' => 'Cutting',
            'ctq_type_id' => $this->process->ctq_type_id,
            'qty_check_default' => 20,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $defect = ProcessDefect::query()->create([
            'model_process_id' => $process->id,
            'name' => 'Garis miring',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [[
            'inspected_date' => '2026-11-03',
            'checking_time' => RqcInspection::MORNING,
            'cell_id' => $this->cell->id,
            'model_id' => $purchaseOrder->model_id,
            'purchase_order_id' => $purchaseOrder->id,
            'area_ids' => [$this->area->id],
            'note' => null,
            'items' => [
                $process->id => [
                    'model_process_id' => $process->id,
                    'ctq_type_id' => $process->ctq_type_id,
                    'qty_check' => $process->qty_check_default,
                    'defects' => [
                        $defect->id => [
                            'process_defect_id' => $defect->id,
                            'qty' => 1,
                            'action_plan' => 'Ganti komponen',
                            'root_cause' => 'Mesin tidak stabil',
                        ],
                    ],
                ],
            ],
        ], $purchaseOrder->model_id];
    }

    public function test_roving_can_not_open_the_panel_at_all(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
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
        $roving = User::factory()->assignedToAllModels()->create();
        $otherRoving = User::factory()->assignedToAllModels()->create();

        $this->expectException(ValidationException::class);

        app(RqcInspectionService::class)->create(
            $this->payload(['user_id' => $otherRoving->id]),
            $roving,
        );
    }

    /**
     * @return array{0: ModelProcess, 1: ProcessDefect}
     */
    protected function createProcess(string $name, int $qtyCheck = 20): array
    {
        $process = ModelProcess::query()->create([
            'model_id' => $this->purchaseOrder->model_id,
            'area_id' => $this->area->id,
            'name' => $name,
            'ctq_type_id' => $this->process->ctq_type_id,
            'qty_check_default' => $qtyCheck,
            'sort_order' => 99,
            'is_active' => true,
        ]);

        $defect = ProcessDefect::query()->create([
            'model_process_id' => $process->id,
            'name' => "Defect {$name}",
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [$process, $defect];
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
            'area_ids' => [$this->area->id],
            'note' => 'Catatan sesi',
            'items' => [
                $this->process->id => [
                    'model_process_id' => $this->process->id,
                    'ctq_type_id' => $this->process->ctq_type_id,
                    'qty_check' => $this->process->qty_check_default,
                    'defects' => [
                        $this->lineUp->id => [
                            'process_defect_id' => $this->lineUp->id,
                            'qty' => 3,
                            'action_plan' => 'Ganti komponen',
                            'stop_line_duration' => '10 menit',
                            'root_cause' => 'Mesin tidak stabil',
                            'corrective' => 'Kalibrasi ulang',
                        ],
                        $this->heelHeight->id => [
                            'process_defect_id' => $this->heelHeight->id,
                            'qty' => 2,
                            'action_plan' => 'Ganti komponen',
                            'stop_line_duration' => '10 menit',
                            'root_cause' => 'Mesin tidak stabil',
                            'corrective' => 'Kalibrasi ulang',
                        ],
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
