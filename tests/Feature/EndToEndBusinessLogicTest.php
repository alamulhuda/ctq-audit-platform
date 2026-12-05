<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Article;
use App\Models\Cell;
use App\Models\CtqType;
use App\Models\Model as ProductionModel;
use App\Models\ModelCell;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\TqcDailyCheck;
use App\Models\User;
use App\Services\RqcInspectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Pengujian menyeluruh (end-to-end) alur logika bisnis CTQ Audit Dashboard:
 * Setup Master Admin Vue -> Penugasan Roving & Cell -> Input RQC Roving ->
 * Notifikasi Lonceng Admin -> Koreksi & Target Harian -> Data TQC & Kalender ->
 * Visualisasi & Kalkulasi Akurat di Dashboard Auditor Vue & Dashboard Admin Vue.
 */
class EndToEndBusinessLogicTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $roving;

    private User $otherRoving;

    private User $auditor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Admin Utama']);
        $this->roving = User::factory()->create(['name' => 'Roving Satu', 'nik' => 'RV001']);
        $this->otherRoving = User::factory()->create(['name' => 'Roving Dua', 'nik' => 'RV002']);
        $this->auditor = User::factory()->auditor()->create(['name' => 'Auditor QA']);
    }

    /**
     * Helper membuat skenario lengkap: 1 Model, 2 Area (Assembly 20 pcs, Stitching 30 pcs),
     * 2 Cell (F1-1 terlihat, F1-2 disembunyikan), 2 Tipe CTQ, 1 Artikel, 1 PO alfanumerik.
     *
     * @return array<string, mixed>
     */
    private function seedScenario(): array
    {
        $assembly = Area::create(['name' => 'Assembly', 'sort_order' => 1, 'is_active' => true]);
        $stitching = Area::create(['name' => 'Stitching', 'sort_order' => 2, 'is_active' => true]);

        $cellVisible = Cell::create(['name' => 'F1-1', 'factory' => 'Factory 1', 'is_active' => true]);
        $cellHidden = Cell::create(['name' => 'F1-2', 'factory' => 'Factory 1', 'is_active' => true]);

        $appearance = CtqType::create(['name' => 'Appearance', 'is_active' => true]);
        $function = CtqType::create(['name' => 'Function', 'is_active' => true]);

        $model = ProductionModel::create(['name' => 'RUNNER PRO', 'is_active' => true]);

        $article = Article::create([
            'code' => 'ART-RP-01',
            'is_active' => true,
        ]);
        $article->models()->sync([$model->id]);

        $po = PurchaseOrder::create([
            'po_number' => 'MTF-PO-2026-01',
            'model_id' => $model->id,
            'article_id' => $article->id,
            'is_active' => true,
        ]);

        $procAssembly = ModelProcess::create([
            'model_id' => $model->id,
            'area_id' => $assembly->id,
            'name' => 'Back Height',
            'ctq_type_id' => $appearance->id,
            'qty_check_default' => 20,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $procStitching = ModelProcess::create([
            'model_id' => $model->id,
            'area_id' => $stitching->id,
            'name' => 'Upper Stitch',
            'ctq_type_id' => $function->id,
            'qty_check_default' => 30,
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $defectLineUp = ProcessDefect::create([
            'model_process_id' => $procAssembly->id,
            'name' => 'LINE UP',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $defectSkipStitch = ProcessDefect::create([
            'model_process_id' => $procStitching->id,
            'name' => 'SKIP STITCH',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        // Tugaskan model ke roving utama saja
        $this->roving->models()->sync([$model->id]);

        // Visibilitas cell: F1-1 aktif, F1-2 nonaktif (disembunyikan dari dashboard auditor)
        ModelCell::create(['model_id' => $model->id, 'cell_id' => $cellVisible->id, 'is_active' => true]);
        ModelCell::create(['model_id' => $model->id, 'cell_id' => $cellHidden->id, 'is_active' => false]);

        return compact(
            'assembly',
            'stitching',
            'cellVisible',
            'cellHidden',
            'appearance',
            'function',
            'model',
            'article',
            'po',
            'procAssembly',
            'procStitching',
            'defectLineUp',
            'defectSkipStitch',
        );
    }

    public function test_01_admin_setup_master_and_roving_assignment_via_vue_admin(): void
    {
        // Admin membuat Area, Cell, Tipe CTQ, Model, Artikel, PO, Proses & Defect via endpoint Admin Vue
        $this->actingAs($this->admin)
            ->post('/admin-v2/areas', ['name' => 'Assembly', 'sort_order' => 1, 'is_active' => true])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post('/admin-v2/cells', ['name' => 'F1-1', 'factory' => 'Factory 1', 'is_active' => true])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post('/admin-v2/ctq-types', ['name' => 'Appearance', 'is_active' => true])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post('/admin-v2/models', ['name' => 'SPEED MAX', 'is_active' => true])
            ->assertRedirect();

        $area = Area::where('name', 'Assembly')->firstOrFail();
        $cell = Cell::where('name', 'F1-1')->firstOrFail();
        $ctqType = CtqType::where('name', 'Appearance')->firstOrFail();
        $model = ProductionModel::where('name', 'SPEED MAX')->firstOrFail();

        $this->actingAs($this->admin)
            ->post('/admin-v2/articles', ['code' => 'SM-001', 'model_id' => $model->id, 'is_active' => true])
            ->assertRedirect();

        $article = Article::where('code', 'SM-001')->firstOrFail();

        $this->actingAs($this->admin)
            ->post('/admin-v2/purchase-orders', [
                'po_number' => 'MTF-SM-001',
                'model_id' => $model->id,
                'article_id' => $article->id,
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post('/admin-v2/model-processes', [
                'model_id' => $model->id,
                'area_id' => $area->id,
                'ctq_type_id' => $ctqType->id,
                'name' => 'Toe Lasting',
                'qty_check_default' => 20,
                'sort_order' => 1,
                'is_active' => true,
            ])
            ->assertRedirect();

        $process = ModelProcess::where('name', 'Toe Lasting')->firstOrFail();

        $this->actingAs($this->admin)
            ->post("/admin-v2/model-processes/{$process->id}/defects", ['name' => 'WRINKLE', 'is_active' => true])
            ->assertRedirect();

        // Tugaskan model ke roving 1 melalui Admin Vue Users
        $this->actingAs($this->admin)
            ->put("/admin-v2/users/{$this->roving->id}", [
                'name' => $this->roving->name,
                'nik' => $this->roving->nik,
                'email' => $this->roving->email,
                'role' => 'roving',
                'is_active' => true,
                'model_ids' => [$model->id],
            ])
            ->assertRedirect();

        // Atur visibilitas cell untuk model
        $this->actingAs($this->admin)
            ->post("/admin-v2/models/{$model->id}/sync-cells", [
                'active_cell_ids' => [$cell->id],
            ])
            ->assertRedirect();

        // Roving 1 melihat model SPEED MAX di /rqc
        $this->actingAs($this->roving)
            ->get('/rqc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rqc/Index')
                ->has('models', 1)
                ->where('models.0.name', 'SPEED MAX')
            );

        // Roving 2 (belum ditugaskan) ditolak 403 saat membuka form input model tersebut
        $this->actingAs($this->otherRoving)
            ->get("/rqc/input/{$model->id}")
            ->assertForbidden();
    }

    public function test_02_roving_multi_area_input_validation_duplicate_guard_and_admin_notification(): void
    {
        $s = $this->seedScenario();
        $date = '2026-11-02'; // Senin

        // 1. Validasi: qty defect > 0 tanpa action_plan & root_cause HARUS ditolak
        $this->actingAs($this->roving)
            ->post("/rqc/input/{$s['model']->id}", [
                'inspected_date' => $date,
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $s['cellVisible']->id,
                'area_ids' => [$s['assembly']->id],
                'purchase_order_id' => $s['po']->id,
                'items' => [
                    [
                        'model_process_id' => $s['procAssembly']->id,
                        'defects' => [
                            ['process_defect_id' => $s['defectLineUp']->id, 'qty' => 2],
                        ],
                    ],
                ],
            ])
            ->assertSessionHasErrors();

        $this->assertDatabaseCount('rqc_inspections', 0);

        // 2. Input valid multi-area (Assembly 20 pcs + Stitching 30 pcs = 50 pcs sampel)
        // Total defect = 5 + 5 = 10 pcs -> defect rate 20% + stop_line true
        $this->actingAs($this->roving)
            ->post("/rqc/input/{$s['model']->id}", [
                'inspected_date' => $date,
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $s['cellVisible']->id,
                'area_ids' => [$s['assembly']->id, $s['stitching']->id],
                'purchase_order_id' => $s['po']->id,
                'items' => [
                    [
                        'model_process_id' => $s['procAssembly']->id,
                        'defects' => [
                            [
                                'process_defect_id' => $s['defectLineUp']->id,
                                'qty' => 5,
                                'action_plan' => 'Rework dan kalibrasi jig',
                                'root_cause' => 'Posisi last miring',
                                'corrective' => 'Training ulang operator',
                                'stop_line_duration' => '15 menit',
                            ],
                        ],
                    ],
                    [
                        'model_process_id' => $s['procStitching']->id,
                        'defects' => [
                            [
                                'process_defect_id' => $s['defectSkipStitch']->id,
                                'qty' => 5,
                                'action_plan' => 'Ganti jarum jahit',
                                'root_cause' => 'Jarum tumpul',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('rqc.history'));

        $inspection = RqcInspection::with(['areas', 'items.defects'])->firstOrFail();
        $this->assertEquals(2, $inspection->areas->count());
        $this->assertEquals(50, (int) $inspection->items->sum('qty_check'));
        $this->assertEquals(10, (int) $inspection->items->sum('qty_defect'));

        // 3. Cek duplikat slot (user + tanggal + Pagi + cell) HARUS ditolak
        $this->actingAs($this->roving)
            ->post("/rqc/input/{$s['model']->id}", [
                'inspected_date' => $date,
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $s['cellVisible']->id,
                'area_ids' => [$s['assembly']->id],
                'purchase_order_id' => $s['po']->id,
                'items' => [
                    [
                        'model_process_id' => $s['procAssembly']->id,
                        'defects' => [
                            ['process_defect_id' => $s['defectLineUp']->id, 'qty' => 0],
                        ],
                    ],
                ],
            ])
            ->assertSessionHasErrors();

        $this->assertDatabaseCount('rqc_inspections', 1);

        // 4. Cek Lonceng Notifikasi Admin Vue otomatis menerima notifikasi severity=danger
        $this->actingAs($this->admin)
            ->getJson('/admin-v2/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.severity', 'danger')
            ->assertJsonPath('items.0.has_stop_line', true)
            ->assertJsonPath('items.0.inspection_id', $inspection->id);
    }

    public function test_03_roving_edit_own_session_and_daily_target_warning_on_third_session(): void
    {
        $s = $this->seedScenario();
        $this->otherRoving->models()->sync([$s['model']->id]);
        $date = '2026-11-02';

        // Sesi 1: Roving 1 Pagi (defect 5)
        $this->actingAs($this->roving)
            ->post("/rqc/input/{$s['model']->id}", [
                'inspected_date' => $date,
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $s['cellVisible']->id,
                'area_ids' => [$s['assembly']->id],
                'purchase_order_id' => $s['po']->id,
                'items' => [
                    [
                        'model_process_id' => $s['procAssembly']->id,
                        'defects' => [
                            [
                                'process_defect_id' => $s['defectLineUp']->id,
                                'qty' => 5,
                                'action_plan' => 'Rework awal',
                                'root_cause' => 'Salah setel',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('rqc.history'));

        $session1 = RqcInspection::firstOrFail();

        // Roving 1 mengoreksi sesinya sendiri (defect 5 -> 2; tanggal & model terkunci)
        $this->actingAs($this->roving)
            ->put("/rqc/riwayat/{$session1->id}", [
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $s['cellVisible']->id,
                'area_ids' => [$s['assembly']->id],
                'purchase_order_id' => $s['po']->id,
                'items' => [
                    [
                        'model_process_id' => $s['procAssembly']->id,
                        'defects' => [
                            [
                                'process_defect_id' => $s['defectLineUp']->id,
                                'qty' => 2,
                                'action_plan' => 'Rework koreksi',
                                'root_cause' => 'Salah setel',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect("/rqc/riwayat/{$session1->id}");

        $session1->refresh();
        $this->assertEquals(2, (int) $session1->items()->sum('qty_defect'));
        $this->assertEquals($date, $session1->inspected_date->toDateString());
        $this->assertTrue(Activity::where('subject_type', RqcInspection::class)->where('subject_id', $session1->id)->exists());

        // Sesi 2: Roving 1 Sore (target 2 sesi/cell/hari tercapai)
        $this->actingAs($this->roving)
            ->post("/rqc/input/{$s['model']->id}", [
                'inspected_date' => $date,
                'checking_time' => RqcInspection::AFTERNOON,
                'cell_id' => $s['cellVisible']->id,
                'area_ids' => [$s['assembly']->id],
                'purchase_order_id' => $s['po']->id,
                'items' => [
                    [
                        'model_process_id' => $s['procAssembly']->id,
                        'defects' => [
                            ['process_defect_id' => $s['defectLineUp']->id, 'qty' => 0],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('rqc.history'));

        // Sesi 3: Roving 2 (handover) di cell & tanggal sama -> tetap tersimpan + flash warning target terlampaui
        $this->actingAs($this->otherRoving)
            ->post("/rqc/input/{$s['model']->id}", [
                'inspected_date' => $date,
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $s['cellVisible']->id,
                'area_ids' => [$s['assembly']->id],
                'purchase_order_id' => $s['po']->id,
                'items' => [
                    [
                        'model_process_id' => $s['procAssembly']->id,
                        'defects' => [
                            ['process_defect_id' => $s['defectLineUp']->id, 'qty' => 0],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('rqc.history'))
            ->assertSessionHas('warning');

        $this->assertDatabaseCount('rqc_inspections', 3);
    }

    public function test_04_tqc_manual_defect_and_calendar_sync_with_manual_override_protection(): void
    {
        $s = $this->seedScenario();
        $monday = '2026-11-02';

        // Admin input defect TQC manual via Admin Vue
        $this->actingAs($this->admin)
            ->post('/admin-v2/tqc-inspections', [
                'inspected_date' => $monday,
                'time_start' => 'A007',
                'cell_id' => $s['cellVisible']->id,
                'purchase_order_id' => $s['po']->id,
                'seq' => 1,
                'category' => 'Bonding',
                'defect_name' => 'BONDING GAP',
                'defect_code' => 'BG01',
                'qty' => 48,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('tqc_defects', ['defect_name' => 'BONDING GAP', 'qty' => 48]);

        // Admin klik Sinkronkan kalender TQC -> otomatis membuat baris 960 pcs (120 x 8) origin = file
        $this->actingAs($this->admin)
            ->post('/admin-v2/tqc-daily-checks/sync')
            ->assertRedirect();

        $calendar = TqcDailyCheck::whereDate('check_date', $monday)
            ->where('cell_id', $s['cellVisible']->id)
            ->where('model_id', $s['model']->id)
            ->firstOrFail();

        $this->assertEquals(960, (int) $calendar->qty_check);
        $this->assertEquals(TqcDailyCheck::ORIGIN_FILE, $calendar->origin);

        // Admin koreksi jam kerja menjadi 10 jam (120 x 10 = 1200) -> origin berubah menjadi manual
        $this->actingAs($this->admin)
            ->put("/admin-v2/tqc-daily-checks/{$calendar->id}", [
                'target_per_hour' => 120,
                'hours' => 10,
            ])
            ->assertRedirect();

        $calendar->refresh();
        $this->assertEquals(1200, (int) $calendar->qty_check);
        $this->assertEquals(TqcDailyCheck::ORIGIN_MANUAL, $calendar->origin);

        // Sync ulang tidak boleh menimpa koreksi manual admin
        $this->actingAs($this->admin)
            ->post('/admin-v2/tqc-daily-checks/sync')
            ->assertRedirect();

        $calendar->refresh();
        $this->assertEquals(1200, (int) $calendar->qty_check);
        $this->assertEquals(TqcDailyCheck::ORIGIN_MANUAL, $calendar->origin);
    }

    public function test_05_auditor_dashboard_exact_math_rqc_tqc_master_and_hidden_cell_exclusion(): void
    {
        $this->travelTo(Carbon::parse('2026-11-05 10:00:00'));

        $s = $this->seedScenario();
        $monday = '2026-11-02';

        // 1. Roving input RQC Pagi pada cell TERLIHAT (F1-1):
        // Assembly (20 pcs, 4 defect) + Stitching (30 pcs, 6 defect) = 50 pcs sampel, 10 defect
        // -> RQC Defect Rate = 10/50 = 20%, RQC Pass Rate = 80% (0.8)
        $this->actingAs($this->roving)
            ->post("/rqc/input/{$s['model']->id}", [
                'inspected_date' => $monday,
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $s['cellVisible']->id,
                'area_ids' => [$s['assembly']->id, $s['stitching']->id],
                'purchase_order_id' => $s['po']->id,
                'items' => [
                    [
                        'model_process_id' => $s['procAssembly']->id,
                        'defects' => [
                            [
                                'process_defect_id' => $s['defectLineUp']->id,
                                'qty' => 4,
                                'action_plan' => 'Setel ulang jig',
                                'root_cause' => 'Jig geser',
                            ],
                        ],
                    ],
                    [
                        'model_process_id' => $s['procStitching']->id,
                        'defects' => [
                            [
                                'process_defect_id' => $s['defectSkipStitch']->id,
                                'qty' => 6,
                                'action_plan' => 'Ganti jarum baru',
                                'root_cause' => 'Jarum bengkok',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('rqc.history'));

        // 2. Roving input RQC pada cell TERSEMBUNYI (F1-2): 20 pcs sampel, 10 defect
        // Data ini HARUS diabaikan oleh Dashboard Auditor karena F1-2 nonaktif di model_cell!
        $this->actingAs($this->roving)
            ->post("/rqc/input/{$s['model']->id}", [
                'inspected_date' => $monday,
                'checking_time' => RqcInspection::AFTERNOON,
                'cell_id' => $s['cellHidden']->id,
                'area_ids' => [$s['assembly']->id],
                'purchase_order_id' => $s['po']->id,
                'items' => [
                    [
                        'model_process_id' => $s['procAssembly']->id,
                        'defects' => [
                            [
                                'process_defect_id' => $s['defectLineUp']->id,
                                'qty' => 10,
                                'action_plan' => 'Hidden cell rework',
                                'root_cause' => 'Hidden cell cause',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('rqc.history'));

        // 3. Admin input TQC pada F1-1 (48 defect) & sinkron kalender (960 pcs)
        // -> TQC Defect Rate = 48/960 = 5% (0.05), TQC Pass Rate = 95% (0.95)
        // -> Master Pass Rate (50:50) = (0.80 + 0.95) / 2 = 0.875 (87.5%)
        $this->actingAs($this->admin)
            ->post('/admin-v2/tqc-inspections', [
                'inspected_date' => $monday,
                'time_start' => 'A007',
                'cell_id' => $s['cellVisible']->id,
                'purchase_order_id' => $s['po']->id,
                'seq' => 1,
                'category' => 'Bonding',
                'defect_name' => 'BONDING GAP',
                'defect_code' => 'BG01',
                'qty' => 48,
            ])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post('/admin-v2/tqc-daily-checks/sync')
            ->assertRedirect();

        // A. Auditor buka Model Picker (/)
        $this->actingAs($this->auditor)
            ->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Home')
                ->has('models', 1)
                ->where('models.0.name', 'RUNNER PRO')
                ->where('models.0.process_count', 2)
            );

        // B. Auditor buka Dashboard Utama (/dashboard) — cek kalkulasi RQC, TQC, dan Master 50:50
        $this->actingAs($this->auditor)
            ->get("/dashboard?model_id={$s['model']->id}&date_from={$monday}&date_to={$monday}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('rqc.sample', 50)
                ->where('rqc.defect', 10)
                ->where('rqc.pass_rate', fn ($v) => abs($v - 0.8) < 0.0001)
                ->where('rqc.defect_rate', fn ($v) => abs($v - 0.2) < 0.0001)
                ->where('tqc.available', true)
                ->where('tqc.sample', 960)
                ->where('tqc.defect', 48)
                ->where('tqc.pass_rate', fn ($v) => abs($v - 0.95) < 0.0001)
                ->where('tqc.defect_rate', fn ($v) => abs($v - 0.05) < 0.0001)
                ->where('totalPassRate', fn ($v) => abs($v - 0.875) < 0.0001)
                // Opsi filter cell hanya menampilkan F1-1 (F1-2 tersembunyi)
                ->has('filterOptions.cells', 1)
                ->where('filterOptions.cells.0.name', 'F1-1')
            );

        // C. Auditor buka RQC Inline (/dashboard/rqc) untuk Area Assembly
        $this->actingAs($this->auditor)
            ->get("/dashboard/rqc?model_id={$s['model']->id}&area_id={$s['assembly']->id}&date_from={$monday}&date_to={$monday}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Rqc')
                ->where('consistency.sample', 20)
                ->where('consistency.defect', 4)
                ->where('consistency.pass_rate', fn ($v) => abs($v - 0.8) < 0.0001)
                ->where('processRates.0.name', 'Back Height')
                ->where('defectRates.0.name', 'LINE UP')
                ->where('defectRates.0.qty', 4)
            );

        // D. Auditor buka halaman Tipe CTQ Appearance (/dashboard/ctq/{id}) -> konsisten dengan RQC Inline
        $this->actingAs($this->auditor)
            ->get("/dashboard/ctq/{$s['appearance']->id}?model_id={$s['model']->id}&date_from={$monday}&date_to={$monday}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/CtqType')
                ->where('ctqType.name', 'Appearance')
                ->where('ctqType.sample', 20)
                ->where('ctqType.defect', 4)
                ->where('ctqType.pass_rate', fn ($v) => abs($v - 0.8) < 0.0001)
            );

        // E. Auditor buka Immediate Action (/dashboard/rqc/immediate-action) -> 2 baris defect dari F1-1 saja
        $this->actingAs($this->auditor)
            ->get("/dashboard/rqc/immediate-action?model_id={$s['model']->id}&date_from={$monday}&date_to={$monday}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/ImmediateAction')
                ->has('rows', 2)
            );

        // F. Auditor buka TQC EOL (/dashboard/tqc)
        $this->actingAs($this->auditor)
            ->get("/dashboard/tqc?model_id={$s['model']->id}&date_from={$monday}&date_to={$monday}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Tqc')
                ->where('tqc.sample', 960)
                ->where('tqc.defect', 48)
                ->where('tqc.pass_rate', fn ($v) => abs($v - 0.95) < 0.0001)
                ->where('defects.0.name', 'BONDING GAP')
                ->where('defects.0.qty', 48)
            );
    }

    public function test_06_deactivating_area_excludes_it_from_dashboard_and_roving_without_deleting_history(): void
    {
        $s = $this->seedScenario();
        $monday = '2026-11-02';

        // Roving input sesi multi-area (Assembly 20 pcs / 4 defect, Stitching 30 pcs / 6 defect)
        app(RqcInspectionService::class)->create([
            'inspected_date' => $monday,
            'checking_time' => RqcInspection::MORNING,
            'cell_id' => $s['cellVisible']->id,
            'area_ids' => [$s['assembly']->id, $s['stitching']->id],
            'model_id' => $s['model']->id,
            'purchase_order_id' => $s['po']->id,
            'user_id' => $this->roving->id,
            'items' => [
                [
                    'model_process_id' => $s['procAssembly']->id,
                    'defects' => [
                        [
                            'process_defect_id' => $s['defectLineUp']->id,
                            'qty' => 4,
                            'action_plan' => 'Fix A',
                            'root_cause' => 'Cause A',
                        ],
                    ],
                ],
                [
                    'model_process_id' => $s['procStitching']->id,
                    'defects' => [
                        [
                            'process_defect_id' => $s['defectSkipStitch']->id,
                            'qty' => 6,
                            'action_plan' => 'Fix B',
                            'root_cause' => 'Cause B',
                        ],
                    ],
                ],
            ],
        ], $this->roving);

        // Admin menonaktifkan Area Stitching via Switch di Admin Vue Model Setup
        $this->actingAs($this->admin)
            ->post("/admin-v2/models/{$s['model']->id}/toggle-area", [
                'area_id' => $s['stitching']->id,
                'is_active' => false,
            ])
            ->assertRedirect();

        // Riwayat item di DB tetap tersimpan (2 item)
        $this->assertDatabaseCount('rqc_items', 2);

        // Dashboard Auditor hanya menjumlahkan proses aktif (Assembly: 20 sampel, 4 defect)
        $this->actingAs($this->auditor)
            ->get("/dashboard?model_id={$s['model']->id}&date_from={$monday}&date_to={$monday}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rqc.sample', 20)
                ->where('rqc.defect', 4)
            );

        // Form input Roving hanya menawarkan 1 area aktif (Assembly)
        $this->actingAs($this->roving)
            ->get("/rqc/input/{$s['model']->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('areas', 1)
                ->where('areas.0.name', 'Assembly')
            );
    }

    public function test_07_admin_vue_rqc_edit_area_removal_and_minimum_one_area_guard(): void
    {
        $s = $this->seedScenario();
        $monday = '2026-11-02';

        $inspection = app(RqcInspectionService::class)->create([
            'inspected_date' => $monday,
            'checking_time' => RqcInspection::MORNING,
            'cell_id' => $s['cellVisible']->id,
            'area_ids' => [$s['assembly']->id, $s['stitching']->id],
            'model_id' => $s['model']->id,
            'purchase_order_id' => $s['po']->id,
            'user_id' => $this->roving->id,
            'items' => [
                [
                    'model_process_id' => $s['procAssembly']->id,
                    'defects' => [['process_defect_id' => $s['defectLineUp']->id, 'qty' => 0]],
                ],
                [
                    'model_process_id' => $s['procStitching']->id,
                    'defects' => [['process_defect_id' => $s['defectSkipStitch']->id, 'qty' => 0]],
                ],
            ],
        ], $this->roving);

        // Menghapus semua area (0 area) HARUS ditolak
        $this->actingAs($this->admin)
            ->put("/admin-v2/rqc-inspections/{$inspection->id}", [
                'inspected_date' => $monday,
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $s['cellVisible']->id,
                'model_id' => $s['model']->id,
                'area_ids' => [],
                'purchase_order_id' => $s['po']->id,
                'user_id' => $this->roving->id,
                'items' => [],
            ])
            ->assertSessionHasErrors('area_ids');

        // Menghapus 1 area (Stitching) menyisakan Assembly & menghapus item Stitching
        $this->actingAs($this->admin)
            ->put("/admin-v2/rqc-inspections/{$inspection->id}", [
                'inspected_date' => $monday,
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $s['cellVisible']->id,
                'model_id' => $s['model']->id,
                'area_ids' => [$s['assembly']->id],
                'purchase_order_id' => $s['po']->id,
                'user_id' => $this->roving->id,
                'items' => [
                    [
                        'model_process_id' => $s['procAssembly']->id,
                        'defects' => [['process_defect_id' => $s['defectLineUp']->id, 'qty' => 1, 'action_plan' => 'Fix', 'root_cause' => 'Cause']],
                    ],
                ],
            ])
            ->assertRedirect();

        $inspection->refresh();
        $this->assertEquals([$s['assembly']->id], $inspection->areas()->pluck('areas.id')->all());
        $this->assertEquals(1, $inspection->items()->count());
        $this->assertEquals(1, (int) $inspection->items()->sum('qty_defect'));
    }

    public function test_08_admin_vue_dashboard_reflects_today_rqc_tqc_cell_status_and_activity_log(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 10:00:00'));

        $s = $this->seedScenario();
        $today = '2026-11-02';

        // Roving input 1 sesi RQC hari ini (20 pcs, 2 defect -> 10% defect rate)
        $this->actingAs($this->roving)
            ->post("/rqc/input/{$s['model']->id}", [
                'inspected_date' => $today,
                'checking_time' => RqcInspection::MORNING,
                'cell_id' => $s['cellVisible']->id,
                'area_ids' => [$s['assembly']->id],
                'purchase_order_id' => $s['po']->id,
                'items' => [
                    [
                        'model_process_id' => $s['procAssembly']->id,
                        'defects' => [
                            [
                                'process_defect_id' => $s['defectLineUp']->id,
                                'qty' => 2,
                                'action_plan' => 'Rework',
                                'root_cause' => 'Operator baru',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('rqc.history'));

        // Admin input TQC hari ini (48 defect) & sync kalender (960 pcs -> 5% defect rate)
        $this->actingAs($this->admin)
            ->post('/admin-v2/tqc-inspections', [
                'inspected_date' => $today,
                'time_start' => 'A007',
                'cell_id' => $s['cellVisible']->id,
                'purchase_order_id' => $s['po']->id,
                'seq' => 1,
                'category' => 'Bonding',
                'defect_name' => 'BONDING GAP',
                'defect_code' => 'BG01',
                'qty' => 48,
            ])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post('/admin-v2/tqc-daily-checks/sync')
            ->assertRedirect();

        // Admin membuka Dashboard Admin Vue (/admin-v2)
        $this->actingAs($this->admin)
            ->get('/admin-v2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->where('overview.rqc_sessions', 1)
                ->where('overview.rqc_rate', fn ($v) => abs($v - 10.0) < 0.01)
                ->where('overview.tqc_rate', fn ($v) => abs($v - 5.0) < 0.01)
                ->has('todayCells.rows')
                ->has('activities.rows')
            );
    }
}
