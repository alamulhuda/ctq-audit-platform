<?php

namespace Tests\Feature\Filament;

use App\Filament\Widgets\AccessOverview;
use App\Filament\Widgets\RecentActivity;
use App\Filament\Widgets\RecentTqcImports;
use App\Filament\Widgets\RqcDefectTrendChart;
use App\Filament\Widgets\TodayCellStatus;
use App\Filament\Widgets\TodayOverview;
use App\Filament\Widgets\TqcDefectTrendChart;
use App\Filament\Widgets\UsersOverview;
use App\Models\Area;
use App\Models\Cell;
use App\Models\Model;
use App\Models\ModelProcess;
use App\Models\PurchaseOrder;
use App\Models\TqcImport;
use App\Models\User;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class DashboardWidgetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);
    }

    public function test_admin_dashboard_shows_operational_widgets(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin')->assertOk();

        Livewire::test(TodayOverview::class)
            ->assertSee('Sesi RQC')
            ->assertSee('Cakupan kalender TQC');
        Livewire::test(RqcDefectTrendChart::class)->assertSee('Tren defect rate RQC');
        Livewire::test(TqcDefectTrendChart::class)->assertSee('Tren defect rate TQC');
        Livewire::test(TodayCellStatus::class)->assertSee('Status input RQC hari ini');
        Livewire::test(RecentTqcImports::class)->assertSee('Riwayat unggah TQC');
        Livewire::test(AccessOverview::class)->assertSee('Akses & pengguna');
        Livewire::test(UsersOverview::class)->assertSee('Pengguna');
        Livewire::test(RecentActivity::class)->assertSee('Aktivitas terakhir');
    }

    public function test_access_overview_counts_users_by_role(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->count(2)->create();
        User::factory()->inactive()->create();
        User::factory()->auditor()->create();

        $this->actingAs($admin);

        Livewire::test(AccessOverview::class)
            ->assertSee('Akses & pengguna')
            ->assertSee('1 dari 5 akun nonaktif')
            ->assertSee('Roving aktif')
            ->assertSee('Admin aktif')
            ->assertSee('Auditor aktif');
    }

    public function test_users_overview_lists_users_with_role_and_status(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Satu']);
        User::factory()->create(['name' => 'Roving Satu']);
        User::factory()->inactive()->create(['name' => 'Roving Nonaktif']);

        $this->actingAs($admin);

        Livewire::test(UsersOverview::class)
            ->assertOk()
            ->assertSee('2 / 3 aktif')
            ->assertSee('Admin Satu')
            ->assertSee('Roving Satu')
            ->assertSee('Roving Nonaktif')
            ->assertSee('Admin')
            ->assertSee('Roving');
    }

    public function test_recent_activity_shows_master_changes(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $model = Model::query()->firstOrFail();

        Activity::query()->create([
            'log_name' => 'default',
            'description' => 'updated',
            'event' => 'updated',
            'subject_type' => Model::class,
            'subject_id' => $model->getKey(),
            'causer_type' => User::class,
            'causer_id' => $admin->getKey(),
            'properties' => [
                'attributes' => ['name' => 'NAMA BARU'],
                'old' => ['name' => $model->name],
            ],
        ]);

        Livewire::test(RecentActivity::class)
            ->assertOk()
            ->assertSee('hari ini')
            ->assertSee('Diubah')
            ->assertSee($admin->name)
            ->assertSee('Model · '.$model->name)
            ->assertSee('name');
    }

    public function test_admin_dashboard_shows_greeter_widget(): void
    {
        $admin = User::factory()->admin()->create();

        $this->travelTo(Carbon::parse('2026-11-11 08:00:00'));

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee('Selamat pagi')
            ->assertSee($admin->name)
            ->assertSee('Aplikasi untuk memantau dan mengontrol data dashboard CTQ Audit RQC & TQC');
    }

    public function test_cell_status_lists_every_cell_even_without_input(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $cells = Cell::query()->limit(3)->get();

        $this->assertNotEmpty($cells);

        Livewire::test(TodayCellStatus::class)
            ->assertCanSeeTableRecords($cells)
            ->assertSee('cell belum input');
    }

    public function test_widgets_render_with_rqc_today(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->insertInspection();

        Livewire::test(TodayOverview::class)->assertOk();
        Livewire::test(RqcDefectTrendChart::class)->assertOk();
        Livewire::test(TqcDefectTrendChart::class)->assertOk();
        Livewire::test(TodayCellStatus::class)->assertOk();
    }

    public function test_chart_renders_without_any_data(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(RqcDefectTrendChart::class)
            ->assertOk()
            ->assertSee('Tren defect rate RQC');

        Livewire::test(TqcDefectTrendChart::class)
            ->assertOk()
            ->assertSee('Tren defect rate TQC');
    }

    public function test_tqc_uses_calendar_denominator_in_stats_and_chart(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->insertTqc();

        Livewire::test(TodayOverview::class)
            ->assertSee('96 defect / 960 cek');

        Livewire::test(RqcDefectTrendChart::class)->assertOk();
        Livewire::test(TqcDefectTrendChart::class)->assertOk();
    }

    public function test_stats_follow_model_filter(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->insertInspection();

        $other = Model::query()->where('name', 'DURAMO SL2 M')->firstOrFail();

        Livewire::test(TodayOverview::class, [
            'pageFilters' => ['model_id' => (string) $other->id],
        ])->assertSee('0 defect / 0 sampel');
    }

    public function test_dashboard_page_has_shared_filters(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin')
            ->assertOk()
            ->assertSee('Filter')
            ->assertSee('Semua model')
            ->assertSee('Semua cell')
            ->assertDontSee('Semua area')
            ->assertDontSee('Semua PO');
    }

    public function test_recent_tqc_imports_lists_latest_uploads(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $import = $this->insertImport('tqc-11-nov.csv');

        Livewire::test(RecentTqcImports::class)
            ->assertCanSeeTableRecords([$import])
            ->assertSee('tqc-11-nov.csv')
            ->assertSee('Tidak ada kegagalan');
    }

    private function insertImport(string $fileName = 'demo.csv'): TqcImport
    {
        $id = DB::table('tqc_imports')->insertGetId([
            'user_id' => User::factory()->create()->id,
            'file_name' => $fileName,
            'status' => TqcImport::STATUS_COMPLETED,
            'rows_read' => 1,
            'imported_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return TqcImport::query()->findOrFail($id);
    }

    private function insertTqc(): void
    {
        $cellId = Cell::query()->value('id');
        $modelId = Model::query()->value('id');
        $import = $this->insertImport();

        $inspectionId = DB::table('tqc_inspections')->insertGetId([
            'tqc_import_id' => $import->id,
            'inspected_date' => now()->toDateString(),
            'time_start' => '08:00:00',
            'cell_id' => $cellId,
            'purchase_order_id' => PurchaseOrder::query()->value('id'),
            'seq' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tqc_defects')->insert([
            'tqc_inspection_id' => $inspectionId,
            'type' => 'Appearance',
            'defect_name' => 'Benang',
            'qty' => 96,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tqc_daily_checks')->insert([
            'check_date' => now()->toDateString(),
            'cell_id' => $cellId,
            'model_id' => $modelId,
            'target_per_hour' => 120,
            'hours' => 8,
            'qty_check' => 960,
            'origin' => 'file',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertInspection(): void
    {
        $process = ModelProcess::query()->firstOrFail();

        $inspectionId = DB::table('rqc_inspections')->insertGetId([
            'user_id' => User::factory()->create()->id,
            'inspected_date' => now()->toDateString(),
            'checking_time' => 'MORNING',
            'cell_id' => Cell::query()->value('id'),
            'model_id' => Model::query()->value('id'),
            'purchase_order_id' => PurchaseOrder::query()->value('id'),
            'area_id' => Area::query()->value('id'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('rqc_items')->insert([
            'rqc_inspection_id' => $inspectionId,
            'model_process_id' => $process->id,
            'ctq_type_id' => $process->ctq_type_id,
            'qty_check' => 20,
            'qty_defect' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
