<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin-v2')
            ->assertRedirect('/login');
    }

    public function test_active_admin_can_open_vue_admin_dashboard(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get('/admin-v2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->has('filters')
                ->has('overview')
                ->has('charts.rqc')
                ->has('charts.tqc')
                ->has('todayCells')
                ->has('recentImports')
                ->has('access')
                ->has('activities'));
    }

    public function test_non_admin_and_inactive_admin_are_forbidden(): void
    {
        $roving = User::factory()->create(['role' => UserRole::Roving, 'is_active' => true]);
        $auditor = User::factory()->create(['role' => UserRole::Auditor, 'is_active' => true]);
        $inactiveAdmin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => false]);

        $this->actingAs($roving)->get('/admin-v2')->assertForbidden();
        $this->actingAs($auditor)->get('/admin-v2')->assertForbidden();
        $this->actingAs($inactiveAdmin)->get('/admin-v2')->assertForbidden();
    }
}
