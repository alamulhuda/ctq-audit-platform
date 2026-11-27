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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RqcVueInputTest extends TestCase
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

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/rqc')->assertRedirect(route('login'));
    }

    public function test_model_picker_only_lists_models_with_active_setup(): void
    {
        $this->actingAs(User::factory()->assignedToAllModels()->create())
            ->get('/rqc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rqc/Index')
                ->has('models', 1)
                ->where('models.0.name', 'GALAXY 8 M')
                ->where('models.0.po_numbers', ['902069753'])
                ->where('defaultSamplePerProcess', 20)
            );
    }

    public function test_model_picker_summarizes_today_sessions(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $this->actingAs($roving)
            ->post(
                "/rqc/input/{$this->purchaseOrder->model_id}",
                $this->payload(['inspected_date' => today()->toDateString()]),
            )
            ->assertRedirect(route('rqc.history'));

        $this->actingAs($roving)
            ->get('/rqc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('todaySummary.sessions', 1)
                ->where('todaySummary.defect', 5)
                ->where('todaySummary.models', 1)
                ->where('todaySummary.pass_rate', 0.75)
                ->where('dailySessionTarget', 2)
            );
    }

    public function test_model_picker_summarizes_sample_from_all_processes(): void
    {
        $secondProcess = ModelProcess::query()->create([
            'model_id' => $this->purchaseOrder->model_id,
            'area_id' => $this->area->id,
            'name' => 'Index second process',
            'ctq_type_id' => $this->process->ctq_type_id,
            'qty_check_default' => 30,
            'sort_order' => 99,
            'is_active' => true,
        ]);

        $secondDefect = ProcessDefect::query()->create([
            'model_process_id' => $secondProcess->id,
            'name' => 'Index second defect',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $payload = $this->payload(['inspected_date' => today()->toDateString()]);
        $payload['items'][] = [
            'model_process_id' => $secondProcess->id,
            'defects' => [
                [
                    'process_defect_id' => $secondDefect->id,
                    'qty' => 1,
                    'action_plan' => 'Ganti komponen',
                    'root_cause' => 'Mesin tidak stabil',
                ],
            ],
        ];

        $roving = User::factory()->assignedToAllModels()->create();

        $this->actingAs($roving)
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $payload)
            ->assertRedirect(route('rqc.history'));

        $this->actingAs($roving)
            ->get('/rqc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('todaySummary.sessions', 1)
                ->where('todaySummary.defect', 6)
                ->where('todaySummary.pass_rate', 0.88)
            );
    }

    public function test_model_without_setup_returns_not_found(): void
    {
        $duramo = ProductionModel::query()->where('name', 'DURAMO SL2 M')->firstOrFail();

        $this->actingAs(User::factory()->assignedToAllModels()->create())
            ->get("/rqc/input/{$duramo->id}")
            ->assertNotFound();
    }

    public function test_model_picker_hides_inactive_models(): void
    {
        $this->purchaseOrder->model->update(['is_active' => false]);

        $this->actingAs(User::factory()->assignedToAllModels()->create())
            ->get('/rqc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rqc/Index')
                ->has('models', 0)
            );
    }

    public function test_inactive_model_can_not_be_opened_or_used(): void
    {
        $this->purchaseOrder->model->update(['is_active' => false]);
        $roving = User::factory()->assignedToAllModels()->create();

        $this->actingAs($roving)
            ->get("/rqc/input/{$this->purchaseOrder->model_id}")
            ->assertNotFound();

        $this->actingAs($roving)
            ->getJson("/rqc/input/{$this->purchaseOrder->model_id}/setup?area_ids[]={$this->area->id}")
            ->assertNotFound();

        $this->actingAs($roving)
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $this->payload())
            ->assertNotFound();
    }

    public function test_input_page_only_offers_areas_that_have_setup(): void
    {
        $this->actingAs(User::factory()->assignedToAllModels()->create())
            ->get("/rqc/input/{$this->purchaseOrder->model_id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rqc/Input')
                ->where('model.name', 'GALAXY 8 M')
                ->has('areas', 2)
                ->has('cells', 4)
                ->has('purchaseOrders', 1)
                ->where('purchaseOrders.0.qty_order', 1218)
                ->where('defaultSamplePerProcess', 20)
                ->where('dailyThreshold', 20)
            );
    }

    public function test_setup_endpoint_returns_processes_and_defects(): void
    {
        $this->actingAs(User::factory()->assignedToAllModels()->create())
            ->getJson("/rqc/input/{$this->purchaseOrder->model_id}/setup?area_ids[]={$this->area->id}")
            ->assertOk()
            ->assertJsonCount(1, 'processes')
            ->assertJsonPath('processes.0.id', $this->process->id)
            ->assertJsonPath('processes.0.is_usp', false)
            ->assertJsonCount(2, 'processes.0.defects');
    }

    public function test_setup_endpoint_flags_usp_process(): void
    {
        $this->process->update(['is_usp' => true]);

        $this->actingAs(User::factory()->assignedToAllModels()->create())
            ->getJson("/rqc/input/{$this->purchaseOrder->model_id}/setup?area_ids[]={$this->area->id}")
            ->assertOk()
            ->assertJsonPath('processes.0.is_usp', true);
    }

    public function test_session_check_detects_an_existing_session(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $this->actingAs($roving)
            ->getJson('/rqc/input/cek-sesi?'.http_build_query([
                'inspected_date' => '2026-11-02',
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $this->cell->id,
            ]))
            ->assertOk()
            ->assertJsonPath('exists', false);

        $this->post("/rqc/input/{$this->purchaseOrder->model_id}", $this->payload())->assertRedirect(route('rqc.history'));

        $this->actingAs($roving)
            ->getJson('/rqc/input/cek-sesi?'.http_build_query([
                'inspected_date' => '2026-11-02',
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $this->cell->id,
            ]))
            ->assertOk()
            ->assertJsonPath('exists', true);
    }

    public function test_session_check_allows_the_same_session_on_another_date(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $this->actingAs($roving)
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $this->payload())
            ->assertRedirect(route('rqc.history'));

        $this->actingAs($roving)
            ->getJson('/rqc/input/cek-sesi?'.http_build_query([
                'inspected_date' => '2026-11-03',
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $this->cell->id,
            ]))
            ->assertOk()
            ->assertJsonPath('exists', false);
    }

    public function test_input_page_session_hints_carry_the_session_date(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $this->actingAs($roving)
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $this->payload([
                'inspected_date' => today()->toDateString(),
            ]))
            ->assertRedirect(route('rqc.history'));

        $this->actingAs($roving)
            ->get("/rqc/input/{$this->purchaseOrder->model_id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rqc/Input')
                ->has('doneToday', 1)
                ->where('doneToday.0.inspected_date', today()->toDateString())
                ->where('doneToday.0.checking_time', RqcInspection::MORNING)
                ->where('doneToday.0.cell_id', $this->cell->id)
            );
    }

    public function test_roving_can_submit_a_session_from_the_vue_page(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $this->actingAs($roving)
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $this->payload())
            ->assertRedirect(route('rqc.history'))
            ->assertSessionHas('success');

        $inspection = RqcInspection::query()->with('items.defects')->firstOrFail();

        $this->assertSame($roving->id, $inspection->user_id);
        $this->assertSame($roving->id, $inspection->created_by);
        $this->assertSame($this->purchaseOrder->model_id, $inspection->model_id);
        $this->assertSame(
            [$this->area->id],
            $inspection->areas()->pluck('areas.id')->all(),
        );
        $this->assertSame(5, $inspection->total_defect);

        $item = $inspection->items->firstOrFail();
        $this->assertSame($this->process->id, $item->model_process_id);
        $this->assertSame(20, $item->qty_check);
    }

    public function test_session_sample_follows_the_number_of_processes(): void
    {
        $secondProcess = ModelProcess::query()->create([
            'model_id' => $this->purchaseOrder->model_id,
            'area_id' => $this->area->id,
            'name' => 'Second process',
            'ctq_type_id' => $this->process->ctq_type_id,
            'qty_check_default' => 30,
            'sort_order' => 99,
            'is_active' => true,
        ]);

        $secondDefect = ProcessDefect::query()->create([
            'model_process_id' => $secondProcess->id,
            'name' => 'Second defect',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $payload = $this->payload();
        $payload['items'][] = [
            'model_process_id' => $secondProcess->id,
            'ctq_type_id' => $secondProcess->ctq_type_id,
            'qty_check' => 30,
            'defects' => [
                [
                    'process_defect_id' => $secondDefect->id,
                    'qty' => 1,
                    'action_plan' => 'Ganti komponen',
                    'root_cause' => 'Mesin tidak stabil',
                ],
            ],
        ];

        $this->actingAs(User::factory()->assignedToAllModels()->create())
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $payload)
            ->assertRedirect(route('rqc.history'));

        $inspection = RqcInspection::query()->firstOrFail();

        $this->assertSame(50, $inspection->sample_size);
        $this->assertSame(
            30,
            $inspection->items()->where('model_process_id', $secondProcess->id)->value('qty_check'),
        );
    }

    public function test_roving_can_upload_an_action_plan_photo(): void
    {
        Storage::fake('public');

        $roving = User::factory()->assignedToAllModels()->create();
        $payload = $this->payload();
        $payload['items'][0]['defects'][0]['photo_action_plan'] = UploadedFile::fake()->image('action-plan.jpg');

        $this->actingAs($roving)
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $payload)
            ->assertRedirect(route('rqc.history'));

        $defect = RqcInspection::query()
            ->firstOrFail()
            ->items()
            ->firstOrFail()
            ->defects()
            ->where('process_defect_id', $this->lineUp->id)
            ->firstOrFail();

        $this->assertNotNull($defect->photo_action_plan);
        $this->assertStringStartsWith('rqc/action-plan-photos/', $defect->photo_action_plan);
        Storage::disk('public')->assertExists($defect->photo_action_plan);
    }

    public function test_double_submit_is_rejected(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $this->actingAs($roving)->post("/rqc/input/{$this->purchaseOrder->model_id}", $this->payload());

        $this->actingAs($roving)
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $this->payload())
            ->assertSessionHasErrors('inspected_date');

        $this->assertSame(1, RqcInspection::query()->count());
    }

    public function test_defect_can_not_exceed_qty_check(): void
    {
        $payload = $this->payload();
        $payload['items'][0]['defects'][0]['qty'] = 30;

        $this->actingAs(User::factory()->assignedToAllModels()->create())
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $payload)
            ->assertSessionHasErrors('items');

        $this->assertSame(0, RqcInspection::query()->count());
    }

    public function test_each_defect_stores_its_own_details(): void
    {
        $payload = $this->payload();
        $payload['items'][0]['defects'][0]['action_plan'] = 'Action LINE UP';
        $payload['items'][0]['defects'][0]['root_cause'] = 'Root LINE UP';
        $payload['items'][0]['defects'][1]['action_plan'] = 'Action HEEL HEIGHT';
        $payload['items'][0]['defects'][1]['root_cause'] = 'Root HEEL HEIGHT';

        $this->actingAs(User::factory()->assignedToAllModels()->create())
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $payload)
            ->assertRedirect(route('rqc.history'));

        $defects = RqcInspection::query()
            ->firstOrFail()
            ->items()
            ->firstOrFail()
            ->defects()
            ->get()
            ->keyBy('process_defect_id');

        $this->assertSame('Action LINE UP', $defects[$this->lineUp->id]->action_plan);
        $this->assertSame('Root LINE UP', $defects[$this->lineUp->id]->root_cause);
        $this->assertSame('Action HEEL HEIGHT', $defects[$this->heelHeight->id]->action_plan);
        $this->assertSame('Root HEEL HEIGHT', $defects[$this->heelHeight->id]->root_cause);
    }

    public function test_edit_and_show_payload_expose_per_defect_details(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $payload = $this->payload();
        $payload['items'][0]['defects'][0]['action_plan'] = 'Action LINE UP';
        $payload['items'][0]['defects'][0]['root_cause'] = 'Root LINE UP';

        $inspection = app(RqcInspectionService::class)->create($payload, $roving);

        $this->actingAs($roving)
            ->get("/rqc/riwayat/{$inspection->id}/edit")
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rqc/Edit')
                ->where('session.items.0.defects.0.action_plan', 'Action LINE UP')
                ->where('session.items.0.defects.0.root_cause', 'Root LINE UP')
            );

        $this->actingAs($roving)
            ->get("/rqc/riwayat/{$inspection->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rqc/Show')
                ->where('session.items.0.defects.0.action_plan', 'Action LINE UP')
                ->where('session.items.0.defects.0.root_cause', 'Root LINE UP')
            );
    }

    public function test_defect_detail_requires_action_plan_and_root_cause(): void
    {
        $payload = $this->payload();
        unset($payload['items'][0]['defects'][0]['action_plan']);

        $this->actingAs(User::factory()->assignedToAllModels()->create())
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $payload)
            ->assertSessionHasErrors('items');

        $this->assertSame(0, RqcInspection::query()->count());
    }

    public function test_roving_can_correct_each_defect_details(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), $roving);

        $this->actingAs($roving)
            ->put("/rqc/riwayat/{$inspection->id}", [
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $this->cell->id,
                'purchase_order_id' => $this->purchaseOrder->id,
                'area_ids' => [$this->area->id],
                'items' => [
                    [
                        'model_process_id' => $this->process->id,
                        'defects' => [
                            [
                                'process_defect_id' => $this->lineUp->id,
                                'qty' => 3,
                                'action_plan' => 'Koreksi LINE UP',
                                'root_cause' => 'Root LINE UP',
                            ],
                            [
                                'process_defect_id' => $this->heelHeight->id,
                                'qty' => 2,
                                'action_plan' => 'Koreksi HEEL HEIGHT',
                                'root_cause' => 'Root HEEL HEIGHT',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('rqc.history.show', $inspection));

        $item = $inspection->fresh()->items()->firstOrFail();
        $defects = $item->defects()->get()->keyBy('process_defect_id');

        $this->assertSame('Koreksi LINE UP', $defects[$this->lineUp->id]->action_plan);
        $this->assertSame('Koreksi HEEL HEIGHT', $defects[$this->heelHeight->id]->action_plan);
        $this->assertSame('Koreksi LINE UP', $item->fresh()->action_plan);
    }

    public function test_defect_from_another_process_is_rejected(): void
    {
        $otherProcess = ModelProcess::query()->create([
            'model_id' => $this->purchaseOrder->model_id,
            'area_id' => $this->area->id,
            'name' => 'Proses lain',
            'ctq_type_id' => $this->process->ctq_type_id,
            'qty_check_default' => 20,
            'sort_order' => 99,
            'is_active' => true,
        ]);

        $otherDefect = ProcessDefect::query()->create([
            'model_process_id' => $otherProcess->id,
            'name' => 'Defect proses lain',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $payload = $this->payload();
        $payload['items'][0]['defects'][] = [
            'process_defect_id' => $otherDefect->id,
            'qty' => 1,
        ];

        $this->actingAs(User::factory()->assignedToAllModels()->create())
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $payload)
            ->assertSessionHasErrors('items');

        $this->assertSame(0, RqcInspection::query()->count());
    }

    public function test_item_from_process_outside_the_selected_area_is_rejected(): void
    {
        $otherProcess = ModelProcess::query()
            ->where('model_id', $this->purchaseOrder->model_id)
            ->where('area_id', '!=', $this->area->id)
            ->firstOrFail();

        $payload = $this->payload();
        $payload['items'][] = [
            'model_process_id' => $otherProcess->id,
            'defects' => [],
        ];

        $this->actingAs(User::factory()->assignedToAllModels()->create())
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $payload)
            ->assertSessionHasErrors('items');

        $this->assertSame(0, RqcInspection::query()->count());
    }

    public function test_purchase_order_must_belong_to_the_model_in_the_url(): void
    {
        $duramoPo = PurchaseOrder::query()->where('po_number', 'MTF-0046039874')->firstOrFail();

        $payload = $this->payload();
        $payload['purchase_order_id'] = $duramoPo->id;

        $this->actingAs(User::factory()->assignedToAllModels()->create())
            ->post("/rqc/input/{$this->purchaseOrder->model_id}", $payload)
            ->assertSessionHasErrors('purchase_order_id');
    }

    public function test_roving_can_open_profile_page(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $this->actingAs($roving)
            ->get('/rqc/profil')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rqc/Profile')
                ->where('profile.name', $roving->name)
                ->where('profile.nik', $roving->nik)
                ->where('profile.email', $roving->email)
                ->where('profile.role', 'Roving')
                ->has('models')
            );
    }

    public function test_history_only_shows_own_sessions(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $otherRoving = User::factory()->assignedToAllModels()->create();

        $own = app(RqcInspectionService::class)->create($this->payload(), $roving);
        app(RqcInspectionService::class)->create($this->payload(), $otherRoving);

        $this->actingAs($roving)
            ->get('/rqc/riwayat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rqc/History')
                ->has('sessions.data', 1)
                ->where('sessions.data.0.id', $own->id)
            );
    }

    public function test_history_filters_sessions_by_period_and_date(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $today = app(RqcInspectionService::class)->create(
            $this->payload(['inspected_date' => today()->toDateString()]),
            $roving,
        );
        $old = app(RqcInspectionService::class)->create(
            $this->payload(['inspected_date' => '2024-01-15']),
            $roving,
        );

        $this->actingAs($roving)
            ->get('/rqc/riwayat?period=today')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rqc/History')
                ->where('filters.period', 'today')
                ->has('sessions.data', 1)
                ->where('sessions.data.0.id', $today->id)
            );

        $this->actingAs($roving)
            ->get('/rqc/riwayat?period=date&date=2024-01-15')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.period', 'date')
                ->where('filters.date', '2024-01-15')
                ->has('sessions.data', 1)
                ->where('sessions.data.0.id', $old->id)
            );

        $this->actingAs($roving)
            ->get('/rqc/riwayat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.period', 'all')
                ->has('sessions.data', 2)
            );
    }

    public function test_roving_can_open_own_session_detail_only(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $otherRoving = User::factory()->assignedToAllModels()->create();

        $this->process->update(['is_usp' => true]);

        $own = app(RqcInspectionService::class)->create($this->payload(), $roving);
        $other = app(RqcInspectionService::class)->create($this->payload(), $otherRoving);

        $this->actingAs($roving)
            ->get("/rqc/riwayat/{$own->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rqc/Show')
                ->where('session.id', $own->id)
                ->has('session.items', 1)
                ->where('session.items.0.qty_defect', 5)
                ->where('session.items.0.is_usp', true)
            );

        $this->actingAs($roving)
            ->get("/rqc/riwayat/{$other->id}")
            ->assertForbidden();
    }

    public function test_roving_can_edit_own_session_and_add_a_defect_to_a_passing_process(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();

        $payload = $this->payload([
            'inspected_date' => '2026-11-02',
            'items' => [
                [
                    'model_process_id' => $this->process->id,
                    'defects' => [
                        ['process_defect_id' => $this->lineUp->id, 'qty' => 0],
                        ['process_defect_id' => $this->heelHeight->id, 'qty' => 0],
                    ],
                ],
            ],
        ]);

        $this->process->update(['is_usp' => true]);

        $inspection = app(RqcInspectionService::class)->create($payload, $roving);

        $this->actingAs($roving)
            ->get("/rqc/riwayat/{$inspection->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rqc/Edit')
                ->where('session.id', $inspection->id)
                ->where('session.sample_size', 20)
                ->where('session.items.0.is_usp', true)
                ->has('session.items')
            );

        $this->actingAs($roving)
            ->put("/rqc/riwayat/{$inspection->id}", [
                'inspected_date' => '2030-01-01',
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $this->cell->id,
                'purchase_order_id' => $this->purchaseOrder->id,
                'area_ids' => [$this->area->id],
                'items' => [
                    [
                        'model_process_id' => $this->process->id,
                        'defects' => [
                            [
                                'process_defect_id' => $this->lineUp->id,
                                'qty' => 3,
                                'action_plan' => 'Koreksi catatan',
                                'root_cause' => 'Mesin tidak stabil',
                            ],
                            [
                                'process_defect_id' => $this->heelHeight->id,
                                'qty' => 2,
                                'action_plan' => 'Koreksi catatan',
                                'root_cause' => 'Mesin tidak stabil',
                            ],
                        ],
                        'action_plan' => 'Koreksi catatan',
                    ],
                ],
            ])
            ->assertRedirect(route('rqc.history.show', $inspection));

        $inspection->refresh();
        $item = $inspection->items()->where('model_process_id', $this->process->id)->firstOrFail();

        $this->assertSame('2026-11-02', $inspection->inspected_date->toDateString());
        $this->assertSame(5, $item->qty_defect);
        $this->assertSame(3, $item->defects()->where('process_defect_id', $this->lineUp->id)->value('qty'));
        $this->assertSame(2, $item->defects()->where('process_defect_id', $this->heelHeight->id)->value('qty'));
        $this->assertSame('Koreksi catatan', $item->action_plan);
    }

    public function test_roving_can_correct_time_cell_po_and_area_but_not_date_model(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), $roving);

        $otherArea = Area::query()->where('name', 'Stitching')->firstOrFail();
        $otherProcess = ModelProcess::query()
            ->where('model_id', $this->purchaseOrder->model_id)
            ->where('area_id', $otherArea->id)
            ->firstOrFail();
        $otherCell = Cell::query()->where('name', 'F1-2')->firstOrFail();
        $otherPo = PurchaseOrder::query()->create([
            'po_number' => 'TEST-PO-002',
            'model_id' => $this->purchaseOrder->model_id,
            'article' => 'TEST-ART',
        ]);
        $originalDate = $inspection->inspected_date->toDateString();

        $this->actingAs($roving)
            ->put("/rqc/riwayat/{$inspection->id}", [
                'inspected_date' => '2030-01-01',
                'model_id' => 999999,
                'area_ids' => [$otherArea->id],
                'checking_time' => RqcInspection::AFTERNOON,
                'cell_id' => $otherCell->id,
                'purchase_order_id' => $otherPo->id,
                'items' => [
                    [
                        'model_process_id' => $otherProcess->id,
                        'defects' => [],
                    ],
                ],
            ])
            ->assertRedirect(route('rqc.history.show', $inspection));

        $inspection->refresh();

        $this->assertSame($originalDate, $inspection->inspected_date->toDateString());
        $this->assertSame(RqcInspection::AFTERNOON, $inspection->checking_time);
        $this->assertSame($otherCell->id, $inspection->cell_id);
        $this->assertSame($otherPo->id, $inspection->purchase_order_id);
        $this->assertSame($this->purchaseOrder->model_id, $inspection->model_id);
        $this->assertSame(
            [$otherArea->id],
            $inspection->areas()->pluck('areas.id')->all(),
        );
    }

    public function test_roving_cannot_move_a_session_into_a_duplicate_time_and_cell(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $service = app(RqcInspectionService::class);

        $service->create($this->payload(), $roving);
        $afternoon = $service->create(
            $this->payload(['checking_time' => RqcInspection::AFTERNOON]),
            $roving,
        );

        $this->actingAs($roving)
            ->put("/rqc/riwayat/{$afternoon->id}", [
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $this->cell->id,
                'purchase_order_id' => $this->purchaseOrder->id,
                'area_ids' => [$this->area->id],
                'items' => $this->payload()['items'],
            ])
            ->assertSessionHasErrors('checking_time');

        $this->assertSame(RqcInspection::AFTERNOON, $afternoon->fresh()->checking_time);
    }

    public function test_roving_can_mark_a_defect_process_as_passing_again(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), $roving);

        $this->actingAs($roving)
            ->put("/rqc/riwayat/{$inspection->id}", [
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $this->cell->id,
                'purchase_order_id' => $this->purchaseOrder->id,
                'area_ids' => [$this->area->id],
                'items' => [
                    [
                        'model_process_id' => $this->process->id,
                        'defects' => [
                            ['process_defect_id' => $this->lineUp->id, 'qty' => 0],
                            ['process_defect_id' => $this->heelHeight->id, 'qty' => 0],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('rqc.history.show', $inspection));

        $item = $inspection->fresh()->items()->where('model_process_id', $this->process->id)->firstOrFail();

        $this->assertSame(0, $item->qty_defect);
        $this->assertSame(0, $item->defects()->count());
    }

    public function test_roving_cannot_edit_or_update_another_roving_session(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $otherRoving = User::factory()->assignedToAllModels()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), $otherRoving);

        $this->actingAs($roving)
            ->get("/rqc/riwayat/{$inspection->id}/edit")
            ->assertForbidden();

        $this->actingAs($roving)
            ->put("/rqc/riwayat/{$inspection->id}", [
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $this->cell->id,
                'purchase_order_id' => $this->purchaseOrder->id,
                'area_ids' => [$this->area->id],
                'items' => [
                    [
                        'model_process_id' => $this->process->id,
                        'defects' => [
                            ['process_defect_id' => $this->lineUp->id, 'qty' => 0],
                        ],
                    ],
                ],
            ])
            ->assertForbidden();
    }

    public function test_roving_cannot_exceed_qty_check_when_editing(): void
    {
        $roving = User::factory()->assignedToAllModels()->create();
        $inspection = app(RqcInspectionService::class)->create($this->payload(), $roving);

        $this->actingAs($roving)
            ->put("/rqc/riwayat/{$inspection->id}", [
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $this->cell->id,
                'purchase_order_id' => $this->purchaseOrder->id,
                'area_ids' => [$this->area->id],
                'items' => [
                    [
                        'model_process_id' => $this->process->id,
                        'defects' => [
                            ['process_defect_id' => $this->lineUp->id, 'qty' => 25],
                        ],
                    ],
                ],
            ])
            ->assertSessionHasErrors('items');

        $this->assertSame(5, $inspection->fresh()->total_defect);
    }

    public function test_admin_is_redirected_to_the_dashboard(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/rqc')
            ->assertRedirect(route('dashboard'));
    }

    public function test_auditor_is_redirected_to_the_dashboard(): void
    {
        $this->actingAs(User::factory()->auditor()->create())
            ->get('/rqc')
            ->assertRedirect(route('dashboard', absolute: false));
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
            'note' => 'Catatan sesi',
            'items' => [
                [
                    'model_process_id' => $this->process->id,
                    'defects' => [
                        [
                            'process_defect_id' => $this->lineUp->id,
                            'qty' => 3,
                            'action_plan' => 'Ganti komponen',
                            'stop_line_duration' => '10 menit',
                            'root_cause' => 'Mesin tidak stabil',
                            'corrective' => 'Kalibrasi ulang',
                        ],
                        [
                            'process_defect_id' => $this->heelHeight->id,
                            'qty' => 2,
                            'action_plan' => 'Ganti komponen',
                            'stop_line_duration' => '10 menit',
                            'root_cause' => 'Mesin tidak stabil',
                            'corrective' => 'Kalibrasi ulang',
                        ],
                    ],
                    'action_plan' => 'Ganti komponen',
                    'stop_line_duration' => '10 menit',
                    'root_cause' => 'Mesin tidak stabil',
                    'corrective' => 'Kalibrasi ulang',
                ],
            ],
        ], $overrides);
    }
}
