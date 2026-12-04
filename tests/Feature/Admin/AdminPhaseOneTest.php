<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\DashboardSetting;
use App\Models\Model as ProductionModel;
use App\Models\Setting;
use App\Models\TqcImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminPhaseOneTest extends TestCase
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

    public function test_dashboard_renders_with_tqc_import_rows(): void
    {
        TqcImport::query()->create([
            'user_id' => $this->admin->getKey(),
            'file_name' => 'tqc-sample.xlsx',
            'status' => TqcImport::STATUS_COMPLETED,
            'rows_read' => 10,
            'rows_imported' => 10,
            'rows_created' => 5,
            'rows_skipped' => 0,
            'rows_failed' => 0,
            'defect_qty' => 12,
        ]);

        $this->actingAs($this->admin)
            ->get('/admin-v2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->where('recentImports.rows.0.file_name', 'tqc-sample.xlsx')
                ->where('recentImports.rows.0.uploader', $this->admin->name));
    }

    public function test_admin_can_manage_users_and_roving_model_assignments(): void
    {
        $model = ProductionModel::query()->create([
            'name' => 'DURAMO SL2 M',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)
            ->post('/admin-v2/users', [
                'name' => 'Roving Baru',
                'nik' => 'ROV999',
                'email' => 'roving999@example.com',
                'password' => 'secret123',
                'role' => UserRole::Roving->value,
                'is_active' => true,
                'model_ids' => [$model->getKey()],
            ])
            ->assertRedirect();

        $created = User::query()->where('nik', 'ROV999')->first();
        $this->assertNotNull($created);
        $this->assertTrue($created->hasModel($model->getKey()));

        // Update user
        $this->actingAs($this->admin)
            ->put("/admin-v2/users/{$created->getKey()}", [
                'name' => 'Roving Diubah',
                'nik' => 'ROV999',
                'email' => 'roving999@example.com',
                'role' => UserRole::Auditor->value,
                'is_active' => true,
                'model_ids' => [],
            ])
            ->assertRedirect();

        $created->refresh();
        $this->assertSame('Roving Diubah', $created->name);
        $this->assertSame(UserRole::Auditor, $created->role);
        $this->assertSame(0, $created->models()->count());

        // Delete user without history
        $this->actingAs($this->admin)
            ->delete("/admin-v2/users/{$created->getKey()}")
            ->assertRedirect();

        $this->assertDatabaseMissing('users', ['id' => $created->getKey()]);
    }

    public function test_admin_cannot_demote_deactivate_or_delete_self(): void
    {
        $this->actingAs($this->admin)
            ->put("/admin-v2/users/{$this->admin->getKey()}", [
                'name' => $this->admin->name,
                'email' => $this->admin->email,
                'role' => UserRole::Auditor->value,
                'is_active' => true,
            ])
            ->assertSessionHas('error');

        $this->actingAs($this->admin)
            ->put("/admin-v2/users/{$this->admin->getKey()}", [
                'name' => $this->admin->name,
                'email' => $this->admin->email,
                'role' => UserRole::Admin->value,
                'is_active' => false,
            ])
            ->assertSessionHas('error');

        $this->actingAs($this->admin)
            ->delete("/admin-v2/users/{$this->admin->getKey()}")
            ->assertSessionHas('error');

        $this->admin->refresh();
        $this->assertSame(UserRole::Admin, $this->admin->role);
        $this->assertTrue($this->admin->is_active);
    }

    public function test_admin_can_view_roles_page(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin-v2/roles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Roles/Index')
                ->has('roles', 3));
    }

    public function test_admin_can_manage_domain_settings(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin-v2/settings', [
                'key' => 'rqc_sample_size',
                'value' => '25',
            ])
            ->assertRedirect();

        $this->assertSame(25, Setting::get('rqc_sample_size'));

        $this->actingAs($this->admin)
            ->put('/admin-v2/settings/rqc_sample_size', [
                'value' => '20',
            ])
            ->assertRedirect();

        $this->assertSame(20, Setting::get('rqc_sample_size'));
    }

    public function test_admin_can_update_dashboard_settings(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin-v2/dashboard-settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/DashboardSettings/Edit'));

        $this->actingAs($this->admin)
            ->put('/admin-v2/dashboard-settings', [
                'daily_defect_threshold' => 15,
                'weekly_defect_threshold' => 4,
                'chart_point_width' => 40,
                'top_defect_limit' => 8,
                'findings_limit' => 25,
                'panel_row_limit' => 5,
                'summary_widgets' => ['master_pass_rate', 'daily_pass_rate'],
                'rqc_widgets' => ['consistency', 'process_chart'],
            ])
            ->assertRedirect();

        $setting = DashboardSetting::current();
        $this->assertSame(15.0, (float) $setting->daily_defect_threshold);
        $this->assertSame(4.0, (float) $setting->weekly_defect_threshold);
        $this->assertSame(40, (int) $setting->chart_point_width);
        $this->assertSame(['master_pass_rate', 'daily_pass_rate'], $setting->summary_widgets);
    }
}
