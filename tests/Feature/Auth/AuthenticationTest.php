<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_email(): void
    {
        $user = User::factory()->admin()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_authenticate_using_nik(): void
    {
        $user = User::factory()->admin()->create(['nik' => '264168']);

        $response = $this->post('/login', [
            'email' => '264168',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_inactive_users_can_not_authenticate(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_admin_can_access_admin_panel(): void
    {
        $user = User::factory()->create(['role' => UserRole::Admin]);

        $this->assertTrue($user->canAccessPanel());
        $this->actingAs($user)->get('/admin')->assertOk();
    }

    public function test_roving_and_auditor_can_not_access_admin_panel(): void
    {
        $roving = User::factory()->create();
        $auditor = User::factory()->auditor()->create();

        $this->assertFalse($roving->canAccessPanel());
        $this->assertFalse($auditor->canAccessPanel());
        $this->actingAs($roving)->get('/admin')->assertForbidden();
        $this->actingAs($auditor)->get('/admin')->assertForbidden();
    }

    public function test_inactive_user_can_not_access_admin_panel(): void
    {
        $user = User::factory()->inactive()->admin()->create();

        $this->assertFalse($user->canAccessPanel());
        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_only_admin_and_auditor_can_access_dashboard(): void
    {
        $this->assertTrue(User::factory()->admin()->create()->canAccessDashboard());
        $this->assertTrue(User::factory()->auditor()->create()->canAccessDashboard());
        $this->assertFalse(User::factory()->create()->canAccessDashboard());
    }

    public function test_inactive_admin_is_forbidden_instead_of_redirect_loop(): void
    {
        $user = User::factory()->inactive()->admin()->create();

        $this->actingAs($user)->get('/dashboard')->assertForbidden();
    }

    public function test_roving_user_is_redirected_away_from_the_dashboard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect(route('rqc.index'));
    }

    public function test_logged_in_user_opening_login_is_redirected_by_role(): void
    {
        $roving = User::factory()->create();

        $this->actingAs($roving)
            ->get('/login')
            ->assertRedirect(route('rqc.index'));

        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get('/login')
            ->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_auditor_can_open_the_dashboard(): void
    {
        $user = User::factory()->auditor()->create();

        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
