<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Models\Pages\EditModel;
use App\Filament\Resources\Models\RelationManagers\UspGroupsRelationManager;
use App\Filament\Resources\UspGroups\Pages\CreateUspGroup;
use App\Filament\Resources\UspGroups\Schemas\UspGroupForm;
use App\Models\Area;
use App\Models\Cell;
use App\Models\Model;
use App\Models\ModelProcess;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\UspGroup;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class UspGroupSetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);
    }

    public function test_model_edit_page_shows_usp_relation_manager(): void
    {
        $admin = User::factory()->admin()->create();
        $model = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();

        $this->actingAs($admin)
            ->get("/admin/models/{$model->id}/edit")
            ->assertOk()
            ->assertSee('USP');
    }

    public function test_usp_group_resource_page_lists_groups(): void
    {
        $admin = User::factory()->admin()->create();
        $model = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();

        UspGroup::query()->create([
            'model_id' => $model->id,
            'name' => 'Shoes Weight',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get('/admin/usp-groups')
            ->assertOk()
            ->assertSee('Shoes Weight');
    }

    public function test_usp_group_can_be_created_with_processes_and_tqc_defects(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $model = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();
        $process = ModelProcess::query()
            ->where('model_id', $model->id)
            ->where('area_id', Area::query()->where('name', 'Assembly')->value('id'))
            ->firstOrFail();

        Livewire::test(UspGroupsRelationManager::class, [
            'ownerRecord' => $model,
            'pageClass' => EditModel::class,
        ])
            ->callTableAction('create', data: [
                'name' => 'Shoes Weight',
                'sort_order' => 1,
                'is_active' => true,
                'processes' => [$process->id],
                'tqcDefects' => [
                    ['defect_name' => 'LINE UP', 'defect_code' => 'D001'],
                ],
            ])
            ->assertHasNoActionErrors();

        $group = $model->uspGroups()->where('name', 'Shoes Weight')->firstOrFail();

        $this->assertSame($group->id, $process->fresh()->usp_group_id);
        $this->assertDatabaseHas('usp_group_tqc_defects', [
            'usp_group_id' => $group->id,
            'defect_name' => 'LINE UP',
            'defect_code' => 'D001',
        ]);
    }

    public function test_usp_group_can_replace_its_processes(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $model = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();
        $assembly = ModelProcess::query()
            ->where('model_id', $model->id)
            ->where('area_id', Area::query()->where('name', 'Assembly')->value('id'))
            ->firstOrFail();
        $stitching = ModelProcess::query()
            ->where('model_id', $model->id)
            ->where('area_id', Area::query()->where('name', 'Stitching')->value('id'))
            ->firstOrFail();

        $group = UspGroup::query()->create([
            'model_id' => $model->id,
            'name' => 'Shoes Weight',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $assembly->update(['usp_group_id' => $group->id]);

        Livewire::test(UspGroupsRelationManager::class, [
            'ownerRecord' => $model,
            'pageClass' => EditModel::class,
        ])
            ->callTableAction('edit', $group, data: [
                'name' => 'Shoes Weight',
                'sort_order' => 2,
                'is_active' => true,
                'processes' => [$stitching->id],
                'tqcDefects' => [],
            ])
            ->assertHasNoActionErrors();

        $this->assertNull($assembly->fresh()->usp_group_id);
        $this->assertSame($group->id, $stitching->fresh()->usp_group_id);
    }

    public function test_tqc_dropdown_options_only_include_the_selected_model(): void
    {
        $galaxy = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();
        $duramo = Model::query()->where('name', 'DURAMO SL2 M')->firstOrFail();

        $this->createTqcDefect($galaxy, 'LINE UP', 'D001');
        $this->createTqcDefect($duramo, 'OFF CENTER', 'D009');

        $this->assertSame(
            ['LINE UP' => 'LINE UP (D001)'],
            UspGroupForm::tqcDefectOptions($galaxy->id),
        );
        $this->assertSame('D001', UspGroupForm::tqcDefectCode($galaxy->id, 'line up'));
        $this->assertArrayNotHasKey('OFF CENTER', UspGroupForm::tqcDefectOptions($galaxy->id));
    }

    public function test_usp_group_can_be_created_from_sidebar_resource(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $model = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();
        $process = ModelProcess::query()
            ->where('model_id', $model->id)
            ->where('area_id', Area::query()->where('name', 'Assembly')->value('id'))
            ->firstOrFail();

        $this->createTqcDefect($model, 'LINE UP', 'D001');

        Livewire::test(CreateUspGroup::class)
            ->fillForm([
                'model_id' => $model->id,
                'name' => 'Gauge Marking',
                'sort_order' => 1,
                'is_active' => true,
                'processes' => [$process->id],
                'tqcDefects' => [
                    ['defect_name' => 'LINE UP'],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $group = UspGroup::query()->where('name', 'Gauge Marking')->firstOrFail();

        $this->assertSame($group->id, $process->fresh()->usp_group_id);
        $this->assertDatabaseHas('usp_group_tqc_defects', [
            'usp_group_id' => $group->id,
            'defect_name' => 'LINE UP',
            'defect_code' => 'D001',
        ]);
    }

    private function createTqcDefect(Model $model, string $name, ?string $code = null): void
    {
        $purchaseOrder = PurchaseOrder::query()->where('model_id', $model->id)->firstOrFail();
        $cell = Cell::query()->firstOrFail();

        $importId = DB::table('tqc_imports')->insertGetId([
            'user_id' => User::factory()->create()->id,
            'file_name' => 'tqc-usp.csv',
            'status' => 'completed',
            'rows_read' => 1,
            'imported_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $inspectionId = DB::table('tqc_inspections')->insertGetId([
            'tqc_import_id' => $importId,
            'inspected_date' => '2026-11-02',
            'time_start' => '08:00:00',
            'cell_id' => $cell->id,
            'purchase_order_id' => $purchaseOrder->id,
            'seq' => 1,
            'category' => 'Assembly',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tqc_defects')->insert([
            'tqc_inspection_id' => $inspectionId,
            'defect_name' => $name,
            'defect_code' => $code,
            'qty' => 1,
            'origin' => 'import',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
