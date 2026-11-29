<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\ModelProcesses\Pages\EditModelProcess;
use App\Filament\Resources\ModelProcesses\RelationManagers\DefectsRelationManager;
use App\Filament\Resources\Models\Pages\CreateModel;
use App\Filament\Resources\Models\Pages\EditModel;
use App\Filament\Resources\Models\Pages\ListModels;
use App\Filament\Resources\Models\RelationManagers\CellsRelationManager;
use App\Filament\Resources\Models\RelationManagers\ProcessesRelationManager;
use App\Models\Area;
use App\Models\Cell;
use App\Models\Model;
use App\Models\ModelCell;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\MasterSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MasterResourcesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function resourceSlugs(): array
    {
        return [
            'models' => ['models'],
            'areas' => ['areas'],
            'cells' => ['cells'],
            'ctq types' => ['ctq-types'],
            'purchase orders' => ['purchase-orders'],
            'model processes' => ['model-processes'],
        ];
    }

    /**
     * @dataProvider resourceSlugs
     */
    public function test_admin_can_open_master_resources(string $slug): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get("/admin/{$slug}")->assertOk();
        $this->actingAs($admin)->get("/admin/{$slug}/create")->assertOk();
    }

    /**
     * @dataProvider resourceSlugs
     */
    public function test_auditor_can_not_open_master_resources(string $slug): void
    {
        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)->get("/admin/{$slug}")->assertForbidden();
        $this->actingAs($auditor)->get("/admin/{$slug}/create")->assertForbidden();
    }

    public function test_auditor_can_not_open_settings(): void
    {
        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)->get('/admin/settings')->assertForbidden();
    }

    public function test_admin_can_open_settings(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/settings')->assertOk();
        $this->actingAs($admin)->get('/admin/settings/rqc_sample_size/edit')->assertOk();
    }

    public function test_model_table_shows_number_of_processes(): void
    {
        $admin = User::factory()->admin()->create();
        $model = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();

        $this->actingAs($admin);

        Livewire::test(ListModels::class)
            ->assertTableColumnStateSet('processes_count', 2, $model)
            ->assertTableColumnStateSet('purchase_orders_count', 1, $model);
    }

    public function test_admin_can_upload_model_photo(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin);

        Livewire::test(CreateModel::class)
            ->fillForm([
                'name' => 'MODEL FOTO',
                'photo_path' => UploadedFile::fake()->image('shoe.jpg', 320, 320),
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $model = Model::query()->where('name', 'MODEL FOTO')->firstOrFail();

        $this->assertNotNull($model->photo_path);
        Storage::disk('public')->assertExists($model->photo_path);
    }

    public function test_model_process_edit_page_renders_defects_relation_manager(): void
    {
        $admin = User::factory()->admin()->create();
        $process = ModelProcess::query()->firstOrFail();

        $this->actingAs($admin)
            ->get("/admin/model-processes/{$process->id}/edit")
            ->assertOk()
            ->assertSee('Defect');
    }

    public function test_admin_can_assign_cells_to_a_model(): void
    {
        $admin = User::factory()->admin()->create();
        $model = Model::query()->firstOrFail();
        $cell = Cell::query()->where('name', 'F2-2')->firstOrFail();

        $this->actingAs($admin);

        Livewire::test(CellsRelationManager::class, [
            'ownerRecord' => $model,
            'pageClass' => EditModel::class,
        ])
            ->callTableAction('create', data: [
                'cell_id' => $cell->id,
                'is_active' => true,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('model_cell', [
            'model_id' => $model->id,
            'cell_id' => $cell->id,
            'is_active' => true,
        ]);

        Livewire::test(CellsRelationManager::class, [
            'ownerRecord' => $model,
            'pageClass' => EditModel::class,
        ])
            ->callTableAction('visibility', ModelCell::query()->where('cell_id', $cell->id)->firstOrFail());

        $this->assertDatabaseHas('model_cell', [
            'model_id' => $model->id,
            'cell_id' => $cell->id,
            'is_active' => false,
        ]);
    }

    public function test_admin_can_toggle_every_process_of_an_area_at_once(): void
    {
        $admin = User::factory()->admin()->create();
        $process = ModelProcess::query()->firstOrFail();
        $model = Model::query()->findOrFail($process->model_id);

        $this->actingAs($admin);

        Livewire::test(ProcessesRelationManager::class, [
            'ownerRecord' => $model,
            'pageClass' => EditModel::class,
        ])
            ->callTableAction('areaStatus', data: [
                'area_id' => $process->area_id,
                'is_active' => 0,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(
            0,
            ModelProcess::query()
                ->where('model_id', $model->id)
                ->where('area_id', $process->area_id)
                ->where('is_active', true)
                ->count(),
        );
    }

    public function test_process_defect_name_is_unique_per_process(): void
    {
        $admin = User::factory()->admin()->create();
        $process = ModelProcess::query()->firstOrFail();
        $defect = $process->defects()->firstOrFail();

        $this->actingAs($admin);

        Livewire::test(DefectsRelationManager::class, [
            'ownerRecord' => $process,
            'pageClass' => EditModelProcess::class,
        ])
            ->callTableAction('create', data: [
                'name' => $defect->name,
                'sort_order' => 9,
                'is_active' => true,
            ])
            ->assertHasTableActionErrors(['name']);
    }

    public function test_cell_name_is_unique_per_factory(): void
    {
        Cell::query()->create(['name' => 'F9-1', 'factory' => 'Factory 9']);
        Cell::query()->create(['name' => 'F9-1', 'factory' => 'Factory 10']);

        $this->expectException(QueryException::class);

        Cell::query()->create(['name' => 'F9-1', 'factory' => 'Factory 9']);
    }

    public function test_model_process_name_is_unique_per_model_and_area(): void
    {
        $process = ModelProcess::query()->firstOrFail();

        $this->expectException(QueryException::class);

        ModelProcess::query()->create([
            'model_id' => $process->model_id,
            'area_id' => $process->area_id,
            'ctq_type_id' => $process->ctq_type_id,
            'name' => $process->name,
        ]);
    }

    public function test_po_numbers_are_stored_as_alphanumeric_strings(): void
    {
        $po = PurchaseOrder::query()->where('po_number', 'MTF-0046039874')->firstOrFail();

        $this->assertSame('MTF-0046039874', $po->po_number);
        $this->assertSame('DURAMO SL2 M', $po->model->name);
    }

    public function test_process_defects_are_ordered_and_can_be_inactive(): void
    {
        $process = ModelProcess::query()->where('name', 'Back height/ Quarter')->firstOrFail();

        $defects = $process->defects()->active()->pluck('name')->all();

        $this->assertSame(['LINE UP', 'HEEL HEIGHT'], $defects);

        ProcessDefect::query()->create([
            'model_process_id' => $process->id,
            'name' => 'Defect nonaktif',
            'sort_order' => 3,
            'is_active' => false,
        ]);

        $this->assertCount(2, $process->defects()->active()->get());
    }

    public function test_settings_helper_reads_and_writes_json_values(): void
    {
        Setting::set('contoh', ['a' => 1]);

        $this->assertSame(['a' => 1], Setting::get('contoh'));
        $this->assertSame(20, Setting::get('rqc_sample_size'));
        $this->assertSame(8, Setting::get('tqc_hours'));
        $this->assertSame('default', Setting::get('tidak-ada', 'default'));
    }

    public function test_master_changes_are_written_to_the_activity_log(): void
    {
        $area = Area::query()->create(['name' => 'Area Log']);

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => Area::class,
            'subject_id' => $area->id,
            'event' => 'created',
        ]);

        $area->update(['name' => 'Area Log Baru']);

        $this->assertDatabaseHas('activity_log', [
            'subject_type' => Area::class,
            'subject_id' => $area->id,
            'event' => 'updated',
        ]);
    }

    public function test_model_has_processes_and_purchase_orders(): void
    {
        $model = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();

        $this->assertCount(2, $model->processes);
        $this->assertCount(1, $model->purchaseOrders);
    }
}
