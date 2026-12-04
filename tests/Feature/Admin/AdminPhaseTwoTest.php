<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Area;
use App\Models\Article;
use App\Models\Cell;
use App\Models\CtqType;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\User;
use App\Models\UspGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminPhaseTwoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => UserRole::Admin,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_crud_areas_cells_and_ctq_types(): void
    {
        $this->actingAs($this->admin)->post('/admin-v2/areas', ['name' => 'Assembly'])->assertRedirect();
        $area = Area::query()->where('name', 'Assembly')->firstOrFail();

        $this->actingAs($this->admin)->get('/admin-v2/areas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Master/Areas'));

        $this->actingAs($this->admin)->post('/admin-v2/cells', ['name' => 'F1-13', 'factory' => 'Factory 1'])->assertRedirect();
        $this->assertDatabaseHas('cells', ['name' => 'F1-13']);

        $this->actingAs($this->admin)->post('/admin-v2/ctq-types', ['name' => 'Appearance'])->assertRedirect();
        $ctqType = CtqType::query()->where('name', 'Appearance')->firstOrFail();

        $this->actingAs($this->admin)->delete("/admin-v2/areas/{$area->getKey()}")->assertRedirect();
        $this->assertDatabaseMissing('areas', ['id' => $area->getKey()]);

        $this->actingAs($this->admin)->delete("/admin-v2/ctq-types/{$ctqType->getKey()}")->assertRedirect();
        $this->assertDatabaseMissing('ctq_types', ['id' => $ctqType->getKey()]);
    }

    public function test_admin_can_manage_articles_purchase_orders_and_usp_groups(): void
    {
        $model = ProductionModel::query()->create(['name' => 'DURAMO SL2 M', 'is_active' => true]);

        $this->actingAs($this->admin)->post('/admin-v2/articles', [
            'code' => 'ih8218',
            'name' => 'Duramo Black',
            'model_id' => $model->getKey(),
            'is_active' => true,
        ])->assertRedirect();

        $article = Article::query()->where('code', 'IH8218')->firstOrFail();
        $this->assertSame($model->getKey(), $article->models()->first()?->getKey());

        $this->actingAs($this->admin)->post('/admin-v2/purchase-orders', [
            'po_number' => 'MTF-0046039874',
            'model_id' => $model->getKey(),
            'article_id' => $article->getKey(),
            'qty_order' => 500,
        ])->assertRedirect();

        $this->assertDatabaseHas('purchase_orders', ['po_number' => 'MTF-0046039874', 'model_id' => $model->getKey()]);

        $this->actingAs($this->admin)->post('/admin-v2/usp-groups', [
            'model_id' => $model->getKey(),
            'name' => 'Shoes Weight',
            'is_active' => true,
            'tqc_defects' => [
                ['defect_name' => 'Over weight', 'defect_code' => 'W01'],
            ],
        ])->assertRedirect();

        $group = UspGroup::query()->where('name', 'Shoes Weight')->firstOrFail();
        $this->assertSame(1, $group->tqcDefects()->count());
    }

    public function test_model_setup_hub_manages_processes_defects_cells_and_duplication(): void
    {
        $area = Area::query()->create(['name' => 'Assembly']);
        $ctqType = CtqType::query()->create(['name' => 'Appearance']);
        $cell = Cell::query()->create(['name' => 'F1-13', 'factory' => 'Factory 1']);

        $source = ProductionModel::query()->create(['name' => 'MODEL A', 'is_active' => true]);
        $target = ProductionModel::query()->create(['name' => 'MODEL B', 'is_active' => true]);

        // Add process & defect to source
        $this->actingAs($this->admin)->post('/admin-v2/model-processes', [
            'model_id' => $source->getKey(),
            'area_id' => $area->getKey(),
            'ctq_type_id' => $ctqType->getKey(),
            'name' => 'Cementing',
            'qty_check_default' => 20,
            'is_active' => true,
        ])->assertRedirect();

        $process = ModelProcess::query()->where('model_id', $source->getKey())->firstOrFail();

        $this->actingAs($this->admin)->post("/admin-v2/model-processes/{$process->getKey()}/defects", [
            'name' => 'Over cementing',
            'is_active' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('process_defects', [
            'model_process_id' => $process->getKey(),
            'name' => 'Over cementing',
        ]);

        // Duplicate setup from source to target
        $this->actingAs($this->admin)->post("/admin-v2/models/{$target->getKey()}/duplicate", [
            'source_model_id' => $source->getKey(),
        ])->assertRedirect();

        $copiedProcess = ModelProcess::query()->where('model_id', $target->getKey())->first();
        $this->assertNotNull($copiedProcess);
        $this->assertSame('Cementing', $copiedProcess->name);
        $this->assertSame(1, ProcessDefect::query()->where('model_process_id', $copiedProcess->getKey())->count());

        // Toggle area status & sync cells
        $this->actingAs($this->admin)->post("/admin-v2/models/{$target->getKey()}/toggle-area", [
            'area_id' => $area->getKey(),
            'is_active' => false,
        ])->assertRedirect();

        $this->assertFalse($copiedProcess->fresh()->is_active);

        $this->actingAs($this->admin)->post("/admin-v2/models/{$target->getKey()}/sync-cells", [
            'cells' => [
                ['cell_id' => $cell->getKey(), 'is_active' => true],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('model_cell', [
            'model_id' => $target->getKey(),
            'cell_id' => $cell->getKey(),
            'is_active' => true,
        ]);

        // Open Model Setup Hub & Cross-model Process Directory
        $this->actingAs($this->admin)->get("/admin-v2/models/{$target->getKey()}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Models/Edit'));

        $this->actingAs($this->admin)->get('/admin-v2/model-processes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Setup/Processes'));
    }
}
