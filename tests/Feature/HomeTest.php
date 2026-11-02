<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_admin_sees_the_dashboard(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
    }

    public function test_pembaca_sees_the_dashboard(): void
    {
        $user = User::factory()->pembaca()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
    }

    public function test_roving_is_redirected_to_the_rqc_input_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('filament.admin.resources.rqc-inspections.create'));
    }

    public function test_shared_auth_user_only_exposes_needed_fields(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.id', $user->id)
                ->where('auth.user.name', $user->name)
                ->where('auth.user.email', $user->email)
                ->where('auth.user.role', 'admin')
                ->where('auth.user.is_admin', true)
                ->missing('auth.user.nik')
                ->missing('auth.user.password')
            );
    }
}
