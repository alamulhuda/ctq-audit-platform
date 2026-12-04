<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Area;
use App\Models\Cell;
use App\Models\CtqType;
use App\Models\Model as ProductionModel;
use App\Models\ModelProcess;
use App\Models\ProcessDefect;
use App\Models\PurchaseOrder;
use App\Models\RqcInspection;
use App\Models\User;
use App\Services\RqcInspectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_roving_rqc_submission_notifies_admin_and_can_be_marked_read(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $roving = User::factory()->create(['name' => 'Roving Satu', 'role' => UserRole::Roving, 'is_active' => true]);
        $cell = Cell::query()->create(['name' => 'F1-13', 'factory' => 'Factory 1']);
        $area = Area::query()->create(['name' => 'Assembly']);
        $ctqType = CtqType::query()->create(['name' => 'Appearance']);
        $model = ProductionModel::query()->create(['name' => 'DURAMO SL2 M', 'is_active' => true]);
        $roving->models()->attach($model->getKey());

        $po = PurchaseOrder::query()->create([
            'po_number' => '0903397258',
            'model_id' => $model->getKey(),
        ]);

        $process = ModelProcess::query()->create([
            'model_id' => $model->getKey(),
            'area_id' => $area->getKey(),
            'ctq_type_id' => $ctqType->getKey(),
            'name' => 'Cementing',
            'qty_check_default' => 20,
            'is_active' => true,
        ]);

        $defect = ProcessDefect::query()->create([
            'model_process_id' => $process->getKey(),
            'name' => 'Over cementing',
            'is_active' => true,
        ]);

        // Roving input sesi RQC dengan stop line -> severity = danger
        $inspection = app(RqcInspectionService::class)->create([
            'user_id' => $roving->getKey(),
            'inspected_date' => '2026-12-05',
            'checking_time' => RqcInspection::MORNING,
            'cell_id' => $cell->getKey(),
            'model_id' => $model->getKey(),
            'purchase_order_id' => $po->getKey(),
            'area_ids' => [$area->getKey()],
            'items' => [
                [
                    'model_process_id' => $process->getKey(),
                    'defects' => [
                        [
                            'process_defect_id' => $defect->getKey(),
                            'qty' => 2,
                            'root_cause' => 'Lem tebal',
                            'action_plan' => 'Setel nozzle',
                            'stop_line_duration' => '5 menit',
                        ],
                    ],
                ],
            ],
        ], $roving);

        $response = $this->actingAs($admin)
            ->getJson('/admin-v2/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.inspection_id', $inspection->getKey())
            ->assertJsonPath('items.0.severity', 'danger')
            ->assertJsonPath('items.0.has_stop_line', true);

        $notificationId = $response->json('items.0.id');

        // Mark single as read
        $this->actingAs($admin)
            ->postJson("/admin-v2/notifications/{$notificationId}/read")
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        // Roving koreksi sesi -> notifikasi kedua muncul
        app(RqcInspectionService::class)->update($inspection, [
            'checking_time' => RqcInspection::AFTERNOON,
            'cell_id' => $cell->getKey(),
            'purchase_order_id' => $po->getKey(),
            'area_ids' => [$area->getKey()],
            'items' => [
                [
                    'model_process_id' => $process->getKey(),
                    'defects' => [],
                ],
            ],
        ], $roving);

        $this->actingAs($admin)
            ->getJson('/admin-v2/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1);

        // Mark all read
        $this->actingAs($admin)
            ->postJson('/admin-v2/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }
}
