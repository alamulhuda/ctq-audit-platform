<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Cell;
use App\Models\Model as ProductionModel;
use App\Models\PurchaseOrder;
use App\Models\TqcDailyCheck;
use App\Models\TqcDefect;
use App\Models\TqcImport;
use App\Models\TqcInspection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminPhaseFourTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Cell $cell;

    private ProductionModel $model;

    private Article $article;

    private PurchaseOrder $po;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->cell = Cell::query()->create(['name' => 'F1-13', 'factory' => 'Factory 1']);
        $this->model = ProductionModel::query()->create(['name' => 'DURAMO SL2 M', 'is_active' => true]);
        $this->article = Article::query()->create(['code' => 'IH8218', 'is_active' => true]);
        $this->article->models()->attach($this->model->getKey());
        $this->po = PurchaseOrder::query()->create([
            'po_number' => '0903397258',
            'model_id' => $this->model->getKey(),
            'article_id' => $this->article->getKey(),
        ]);
    }

    public function test_admin_can_open_tqc_import_and_download_template(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin-v2/tqc-import')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Tqc/Import'));

        $this->actingAs($this->admin)
            ->get('/admin-v2/tqc-import/template')
            ->assertOk()
            ->assertDownload('template-impor-tqc.xlsx');
    }

    public function test_admin_can_view_and_delete_tqc_import_history(): void
    {
        $import = TqcImport::query()->create([
            'user_id' => $this->admin->getKey(),
            'file_name' => 'erp-tqc.xlsx',
            'status' => TqcImport::STATUS_COMPLETED,
            'rows_read' => 5,
            'rows_imported' => 5,
            'rows_created' => 2,
            'rows_skipped' => 0,
            'rows_failed' => 0,
            'defect_qty' => 8,
        ]);

        $this->actingAs($this->admin)
            ->get('/admin-v2/tqc-imports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Tqc/ImportsIndex'));

        $this->actingAs($this->admin)
            ->get("/admin-v2/tqc-imports/{$import->getKey()}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Tqc/ImportsShow'));

        $this->actingAs($this->admin)
            ->delete("/admin-v2/tqc-imports/{$import->getKey()}")
            ->assertRedirect('/admin-v2/tqc-imports');

        $this->assertDatabaseMissing('tqc_imports', ['id' => $import->getKey()]);
    }

    public function test_admin_can_crud_manual_tqc_defects_and_sync_calendar(): void
    {
        // Add manual defect
        $this->actingAs($this->admin)
            ->post('/admin-v2/tqc-inspections', [
                'inspected_date' => '2026-12-01',
                'time_start' => 'A008',
                'cell_id' => $this->cell->getKey(),
                'purchase_order_id' => $this->po->getKey(),
                'seq' => 1,
                'category' => 'Assembly',
                'defect_name' => 'Over cementing',
                'defect_code' => 'D01',
                'qty' => 3,
            ])
            ->assertRedirect();

        $defect = TqcDefect::query()->firstOrFail();
        $this->assertSame(TqcDefect::ORIGIN_MANUAL, $defect->origin);
        $this->assertSame(3, $defect->qty);

        // Update defect & header
        $this->actingAs($this->admin)
            ->put("/admin-v2/tqc-defects/{$defect->getKey()}", [
                'defect_name' => 'Over cementing updated',
                'defect_code' => 'D02',
                'qty' => 5,
            ])
            ->assertRedirect();

        $this->assertSame(5, $defect->fresh()->qty);

        $inspection = TqcInspection::query()->firstOrFail();
        $this->actingAs($this->admin)
            ->put("/admin-v2/tqc-inspections/{$inspection->getKey()}/header", [
                'inspected_date' => '2026-12-01',
                'time_start' => 'A009',
                'cell_id' => $this->cell->getKey(),
                'purchase_order_id' => $this->po->getKey(),
                'seq' => 1,
                'category' => 'Stitching',
            ])
            ->assertRedirect();

        $this->assertSame('A009', $inspection->fresh()->time_start);

        // Sync calendar
        $this->actingAs($this->admin)
            ->post('/admin-v2/tqc-daily-checks/sync')
            ->assertRedirect();

        $check = TqcDailyCheck::query()->firstOrFail();
        $this->assertSame(960, $check->qty_check);

        // Open calendar index & detail & update target
        $this->actingAs($this->admin)
            ->get('/admin-v2/tqc-daily-checks')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Tqc/CalendarIndex'));

        $this->actingAs($this->admin)
            ->get("/admin-v2/tqc-daily-checks/{$check->getKey()}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Tqc/CalendarShow'));

        $this->actingAs($this->admin)
            ->put("/admin-v2/tqc-daily-checks/{$check->getKey()}", [
                'target_per_hour' => 100,
                'hours' => 7,
            ])
            ->assertRedirect();

        $check->refresh();
        $this->assertSame(700, $check->qty_check);
        $this->assertSame(TqcDailyCheck::ORIGIN_MANUAL, $check->origin);

        // Delete defect (also cleans up empty inspection)
        $this->actingAs($this->admin)
            ->delete("/admin-v2/tqc-defects/{$defect->getKey()}")
            ->assertRedirect();

        $this->assertDatabaseCount('tqc_defects', 0);
        $this->assertDatabaseCount('tqc_inspections', 0);
    }
}
