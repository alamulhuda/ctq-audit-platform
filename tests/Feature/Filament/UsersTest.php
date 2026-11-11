<?php

namespace Tests\Feature\Filament;

use App\Enums\UserRole;
use App\Filament\Pages\ManageRoles;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Area;
use App\Models\Cell;
use App\Models\Model;
use App\Models\PurchaseOrder;
use App\Models\User;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UsersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);
    }

    public function test_admin_can_open_user_pages(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/users')->assertOk();
        $this->actingAs($admin)->get('/admin/users/create')->assertOk();
        $this->actingAs($admin)->get("/admin/users/{$admin->id}/edit")->assertOk();
    }

    public function test_auditor_can_not_open_user_pages(): void
    {
        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)->get('/admin/users')->assertForbidden();
        $this->actingAs($auditor)->get('/admin/users/create')->assertForbidden();
    }

    public function test_admin_can_create_user(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Roving Baru',
                'nik' => '1234567890',
                'email' => 'roving.baru@example.com',
                'password' => 'rahasia123',
                'role' => UserRole::Roving->value,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::query()->where('nik', '1234567890')->firstOrFail();

        $this->assertSame(UserRole::Roving, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('rahasia123', $user->password));
    }

    public function test_nik_and_email_must_be_unique(): void
    {
        $admin = User::factory()->admin()->create();
        $existing = User::factory()->create();

        $this->actingAs($admin);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Duplikat',
                'nik' => $existing->nik,
                'email' => $existing->email,
                'password' => 'rahasia123',
                'role' => UserRole::Auditor->value,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['nik' => 'unique', 'email' => 'unique']);
    }

    public function test_editing_without_password_keeps_old_password(): void
    {
        $admin = User::factory()->admin()->create();
        $roving = User::factory()->create(['password' => Hash::make('lama12345')]);

        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $roving->getKey()])
            ->fillForm([
                'name' => 'Nama Baru',
                'password' => '',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $roving->refresh();

        $this->assertSame('Nama Baru', $roving->name);
        $this->assertTrue(Hash::check('lama12345', $roving->password));
    }

    public function test_admin_can_not_change_own_role_or_status(): void
    {
        $admin = User::factory()->admin()->create(['is_active' => true]);

        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $admin->getKey()])
            ->fillForm([
                'role' => UserRole::Auditor->value,
                'is_active' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $admin->refresh();

        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue($admin->is_active);
    }

    public function test_user_with_rqc_history_can_not_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $roving = User::factory()->create();

        $this->actingAs($admin);

        DB::table('rqc_inspections')->insert([
            'user_id' => $roving->id,
            'created_by' => $admin->id,
            'inspected_date' => now()->toDateString(),
            'checking_time' => 'MORNING',
            'cell_id' => Cell::query()->value('id'),
            'model_id' => Model::query()->value('id'),
            'purchase_order_id' => PurchaseOrder::query()->value('id'),
            'area_id' => Area::query()->value('id'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Livewire::test(ListUsers::class)
            ->assertTableActionDisabled('delete', $roving)
            ->assertTableActionDisabled('delete', $admin);
    }

    public function test_roles_page_lists_every_role(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageRoles::class)
            ->assertOk()
            ->assertSee('Admin')
            ->assertSee('Roving')
            ->assertSee('Auditor');
    }
}
