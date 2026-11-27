<?php

namespace Tests\Feature;

use App\Models\Model;
use App\Models\User;
use Database\Seeders\MasterSeeder;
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

    public function test_admin_sees_the_model_picker(): void
    {
        $this->seed(MasterSeeder::class);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Home')
                ->has('models', 2)
                ->where('models.0.name', 'DURAMO SL2 M')
            );
    }

    public function test_auditor_sees_the_model_picker(): void
    {
        $this->seed(MasterSeeder::class);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard/Home'));
    }

    public function test_inactive_models_are_hidden_from_the_picker(): void
    {
        $this->seed(MasterSeeder::class);

        Model::query()->create(['name' => 'MODEL NONAKTIF', 'is_active' => false]);

        $this->actingAs(User::factory()->auditor()->create())
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page
                ->has('models', 2)
                ->where('models', fn ($models) => collect($models)->pluck('name')->doesntContain('MODEL NONAKTIF'))
            );
    }

    public function test_roving_is_redirected_to_the_rqc_input_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('rqc.index'));
    }

    public function test_shared_auth_user_only_exposes_needed_fields(): void
    {
        $this->seed(MasterSeeder::class);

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
