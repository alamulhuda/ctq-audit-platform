<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_filament_login_screen_can_be_rendered(): void
    {
        $this->get('/admin/login')->assertOk();
    }

    public function test_user_can_login_to_filament_with_nik(): void
    {
        $user = User::factory()->admin()->create(['nik' => '264168']);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => '264168',
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_user_can_login_to_filament_with_email(): void
    {
        $user = User::factory()->admin()->create();

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $user->email,
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_inactive_user_can_not_login_to_filament(): void
    {
        $user = User::factory()->admin()->inactive()->create();

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $user->nik,
                'password' => 'password',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }
}
