<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Areas\AreaResource;
use App\Filament\Resources\ModelProcesses\ModelProcessResource;
use App\Filament\Resources\ModelProcesses\Pages\EditModelProcess;
use App\Filament\Resources\ModelProcesses\Pages\ListModelProcesses;
use App\Filament\Resources\ModelProcesses\RelationManagers\DefectsRelationManager;
use App\Filament\Resources\Models\ModelResource;
use App\Filament\Resources\Models\Pages\ListModels;
use App\Models\Area;
use App\Models\Cell;
use App\Models\Model;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\RqcInspection;
use App\Models\User;
use App\Services\ModelSetupService;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ModelSetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);
    }

    public function test_model_edit_page_shows_processes_relation_manager(): void
    {
        $admin = User::factory()->admin()->create();
        $model = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();

        $this->actingAs($admin)
            ->get("/admin/models/{$model->id}/edit")
            ->assertOk()
            ->assertSee('Proses');
    }

    public function test_duplicate_setup_copies_processes_and_defects_and_skips_existing(): void
    {
        $source = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();
        $target = Model::query()->create(['name' => 'MODEL TUJUAN']);

        $sourceProcesses = $source->processes()->count();
        $sourceDefects = ProcessDefect::query()
            ->whereIn('model_process_id', $source->processes()->pluck('id'))
            ->count();

        $this->assertGreaterThan(0, $sourceProcesses);
        $this->assertGreaterThan(0, $sourceDefects);

        $service = app(ModelSetupService::class);
        $first = $service->duplicate($source, $target);

        $this->assertSame($sourceProcesses, $first['processes_created']);
        $this->assertSame($sourceDefects, $first['defects_created']);
        $this->assertSame(0, $first['processes_skipped']);
        $this->assertSame(0, $first['defects_skipped']);

        $this->assertSame($sourceProcesses, $target->processes()->count());
        $this->assertSame($sourceDefects, ProcessDefect::query()
            ->whereIn('model_process_id', $target->processes()->pluck('id'))
            ->count());

        $second = $service->duplicate($source, $target);

        $this->assertSame(0, $second['processes_created']);
        $this->assertSame(0, $second['defects_created']);
        $this->assertSame($sourceProcesses, $second['processes_skipped']);
        $this->assertSame($sourceDefects, $second['defects_skipped']);
    }

    public function test_duplicate_setup_action_copies_setup_from_table(): void
    {
        $admin = User::factory()->admin()->create();
        $source = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();
        $target = Model::query()->create(['name' => 'MODEL AKSI']);

        $this->actingAs($admin);

        Livewire::test(ListModels::class)
            ->callTableAction('duplicateSetup', $source, data: [
                'target_model_id' => $target->id,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(
            $source->processes()->count(),
            $target->processes()->count(),
        );
    }

    public function test_master_with_relations_can_not_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $model = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();
        $area = Area::query()->whereHas('processes')->firstOrFail();

        $this->assertFalse(ModelResource::canDelete($model));
        $this->assertNotNull(ModelResource::deleteBlockReason($model));
        $this->assertFalse(AreaResource::canDelete($area));

        $fresh = Model::query()->create(['name' => 'MODEL BARU']);

        $this->assertTrue(ModelResource::canDelete($fresh));
        $this->assertNull(ModelResource::deleteBlockReason($fresh));

        Livewire::test(ListModels::class)
            ->assertTableActionDisabled('delete', $model)
            ->assertTableActionEnabled('delete', $fresh);
    }

    public function test_process_qty_check_is_configurable(): void
    {
        $process = ModelProcess::query()->firstOrFail();

        $process->update(['qty_check_default' => 25]);

        $this->assertSame(25, $process->fresh()->qty_check_default);
    }

    public function test_process_can_not_be_deleted_when_used_by_rqc(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $process = ModelProcess::query()->firstOrFail();
        $this->createUsedRqcItem($process);

        $this->assertFalse(ModelProcessResource::canDelete($process));
    }

    public function test_used_process_can_not_be_bulk_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $process = ModelProcess::query()->firstOrFail();
        $this->createUsedRqcItem($process);

        Livewire::test(ListModelProcesses::class)
            ->callTableBulkAction('delete', [$process]);

        $this->assertDatabaseHas('model_processes', ['id' => $process->id]);
    }

    public function test_used_process_can_still_be_bulk_deactivated(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $process = ModelProcess::query()->firstOrFail();
        $this->createUsedRqcItem($process);

        Livewire::test(ListModelProcesses::class)
            ->callTableBulkAction('deactivate', [$process]);

        $this->assertFalse($process->fresh()->is_active);
    }

    public function test_used_defect_can_not_be_bulk_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $process = ModelProcess::query()->firstOrFail();
        $defect = $process->defects()->firstOrFail();
        $itemId = $this->createUsedRqcItem($process);

        DB::table('rqc_item_defects')->insert([
            'rqc_item_id' => $itemId,
            'process_defect_id' => $defect->id,
            'qty' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Livewire::test(DefectsRelationManager::class, [
            'ownerRecord' => $process,
            'pageClass' => EditModelProcess::class,
        ])->callTableBulkAction('delete', [$defect]);

        $this->assertDatabaseHas('process_defects', ['id' => $defect->id]);
    }

    private function createUsedRqcItem(ModelProcess $process): int
    {
        $model = $process->model;
        $inspection = RqcInspection::query()->create([
            'user_id' => User::factory()->create()->id,
            'inspected_date' => '2026-11-02',
            'checking_time' => 'pagi',
            'cell_id' => Cell::query()->firstOrFail()->id,
            'model_id' => $model->id,
            'purchase_order_id' => $model->purchaseOrders()->firstOrFail()->id,
            'area_id' => $process->area_id,
        ]);

        return DB::table('rqc_items')->insertGetId([
            'rqc_inspection_id' => $inspection->id,
            'model_process_id' => $process->id,
            'ctq_type_id' => $process->ctq_type_id,
            'qty_check' => 20,
            'qty_defect' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_model_table_can_activate_and_deactivate_selected_models(): void
    {
        $admin = User::factory()->admin()->create();
        $model = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();

        $this->actingAs($admin);

        Livewire::test(ListModels::class)
            ->callTableBulkAction('deactivate', [$model]);

        $this->assertFalse($model->fresh()->is_active);

        Livewire::test(ListModels::class)
            ->callTableBulkAction('activate', [$model]);

        $this->assertTrue($model->fresh()->is_active);
    }
}
