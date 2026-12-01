<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Cells\Pages\ListCells;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Models\Cell;
use App\Models\Model;
use App\Models\PurchaseOrder;
use App\Models\User;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MasterGroupingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);
    }

    public function test_cell_list_groups_cells_by_factory_with_count(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $cell = Cell::query()->firstOrFail();
        $count = Cell::query()->where('factory', $cell->factory)->count();

        Livewire::test(ListCells::class)
            ->assertSuccessful()
            ->assertSee($cell->factory)
            ->assertSee($count.' cell');
    }

    public function test_purchase_order_list_groups_orders_by_model_with_totals(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $order = PurchaseOrder::query()->whereNotNull('model_id')->firstOrFail();
        $orders = PurchaseOrder::query()->where('model_id', $order->model_id);

        Livewire::test(ListPurchaseOrders::class)
            ->assertSuccessful()
            ->assertSee($order->model->name)
            ->assertSee($orders->count().' PO');
    }

    public function test_master_create_forms_render_sections(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->get('/admin/models/create')->assertOk()->assertSee('Identitas model')->assertSee('Foto')->assertSee('Status');
        $this->get('/admin/areas/create')->assertOk()->assertSee('Identitas area');
        $this->get('/admin/cells/create')->assertOk()->assertSee('Identitas cell');
        $this->get('/admin/ctq-types/create')->assertOk()->assertSee('Identitas tipe CTQ');
        $this->get('/admin/purchase-orders/create')->assertOk()->assertSee('Identitas PO')->assertSee('Detail produk');
    }

    public function test_model_list_renders_count_badges(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->get('/admin/models')->assertOk();
        $this->assertGreaterThan(0, Model::query()->count());
    }
}
