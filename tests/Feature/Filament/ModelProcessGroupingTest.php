<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\ModelProcesses\Pages\ListModelProcesses;
use App\Filament\Resources\Models\Pages\EditModel;
use App\Filament\Resources\Models\RelationManagers\ProcessesRelationManager;
use App\Models\Area;
use App\Models\CtqType;
use App\Models\Model;
use App\Models\ModelProcess;
use App\Models\User;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ModelProcessGroupingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);
    }

    public function test_process_tab_groups_rows_by_area_with_summary(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $model = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();
        $area = $model->processes()->with('area')->firstOrFail()->area;

        Livewire::test(ProcessesRelationManager::class, [
            'ownerRecord' => $model,
            'pageClass' => EditModel::class,
        ])
            ->assertSuccessful()
            ->assertSee($area->name)
            ->assertSee($model->processes()->where('area_id', $area->getKey())->count().' proses');
    }

    public function test_process_tab_creates_process_from_sectioned_form(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $model = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();
        $area = Area::query()->firstOrFail();
        $ctqType = CtqType::query()->firstOrFail();

        Livewire::test(ProcessesRelationManager::class, [
            'ownerRecord' => $model,
            'pageClass' => EditModel::class,
        ])
            ->callTableAction('create', data: [
                'area_id' => $area->getKey(),
                'name' => 'Proses uji section',
                'ctq_type_id' => $ctqType->getKey(),
                'qty_check_default' => 20,
                'sort_order' => 99,
                'is_usp' => false,
                'is_active' => true,
            ])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('model_processes', [
            'model_id' => $model->getKey(),
            'area_id' => $area->getKey(),
            'name' => 'Proses uji section',
            'sort_order' => 99,
        ]);
    }

    public function test_model_process_list_groups_rows_by_model(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $model = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();

        Livewire::test(ListModelProcesses::class)
            ->assertSuccessful()
            ->assertSee($model->name)
            ->assertSee($model->processes()->count().' proses');

        $this->assertGreaterThan(0, ModelProcess::query()->where('model_id', $model->getKey())->count());
    }

    public function test_model_process_edit_page_renders_sections(): void
    {
        $admin = User::factory()->admin()->create();
        $process = ModelProcess::query()->firstOrFail();

        $this->actingAs($admin)
            ->get("/admin/model-processes/{$process->getKey()}/edit")
            ->assertOk()
            ->assertSee('Model dan lokasi')
            ->assertSee('Parameter RQC')
            ->assertSee('Status');
    }
}
