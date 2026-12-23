<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Database\Factories\DamageReportFactory;
use Database\Seeders\DatabaseSeeder;
use Filament\Actions\DeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

/** Only a superadmin manages admin accounts, and one superadmin always remains. */
class SuperadminTest extends TestCase
{
    use CreatesRoleUsers;
    use RefreshDatabase;

    private User $superadmin;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superadmin = $this->userWithRole('superadmin', ['is_active' => true]);
        $this->admin = $this->userWithRole('admin', ['is_active' => true]);
        Role::findOrCreate('moderator', 'web');
    }

    public function test_superadmin_opens_every_staff_page(): void
    {
        $this->actingAs($this->superadmin);

        $this->get('/admin/users')->assertOk();
        $this->get('/moderasi')->assertOk();
        $this->get('/instansi')->assertOk()->assertSee('Wilayah: Semua provinsi');
        $this->get('/')->assertSee('href="'.route('filament.admin.resources.users.index').'"', false);
    }

    public function test_user_list_treats_an_account_without_a_role_as_a_citizen(): void
    {
        $citizens = [User::factory()->create(), $this->userWithRole('warga')];
        $this->actingAs($this->admin);

        Livewire::test(ListUsers::class)
            ->set('activeTab', 'warga')
            ->assertCanSeeTableRecords($citizens)
            ->assertCanNotSeeTableRecords([$this->admin, $this->superadmin]);
    }

    public function test_admin_manages_normal_accounts_but_not_other_admins(): void
    {
        $citizen = $this->userWithRole('warga');
        $this->actingAs($this->admin);

        $this->get(UserResource::getUrl('edit', ['record' => $citizen]))->assertOk();
        foreach ([$this->superadmin, $this->userWithRole('admin')] as $other) {
            $this->get(UserResource::getUrl('edit', ['record' => $other]))->assertForbidden();
            $this->assertFalse(UserResource::canDelete($other));
        }
    }

    public function test_admin_cannot_give_an_admin_role(): void
    {
        $this->actingAs($this->admin);

        foreach (['admin', 'superadmin'] as $role) {
            $this->createUserWithRole($role)->assertHasFormErrors(['roles.0']);
        }
        $this->assertDatabaseMissing('users', ['email' => 'baru@warisalam.test']);

        $this->createUserWithRole('moderator')->assertHasNoFormErrors();
        $this->assertTrue(User::firstWhere('email', 'baru@warisalam.test')->hasRole('moderator'));
    }

    public function test_superadmin_can_create_and_delete_an_admin(): void
    {
        $this->actingAs($this->superadmin);

        $this->createUserWithRole('admin')->assertHasNoFormErrors();
        $this->assertTrue(User::firstWhere('email', 'baru@warisalam.test')->hasRole('admin'));

        Livewire::test(EditUser::class, ['record' => $this->admin->id])->callAction(DeleteAction::class);
        $this->assertModelMissing($this->admin);
    }

    public function test_an_account_with_reports_can_be_deactivated_but_not_deleted(): void
    {
        $this->actingAs($this->superadmin);
        $report = DamageReportFactory::new()->create();

        Livewire::test(EditUser::class, ['record' => $report->user_id])
            ->assertActionDisabled(DeleteAction::class)
            ->fillForm(['is_active' => false, 'roles' => [Role::findOrCreate('warga', 'web')->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($report->user->fresh()->is_active);
        $this->assertModelExists($report);
    }

    public function test_nobody_can_delete_demote_or_deactivate_themselves(): void
    {
        foreach (['superadmin' => $this->superadmin, 'admin' => $this->admin] as $role => $user) {
            $this->actingAs($user);

            Livewire::test(EditUser::class, ['record' => $user->id])
                ->assertActionHidden(DeleteAction::class)
                ->fillForm([
                    'name' => 'Nama Baru',
                    'roles' => [Role::findByName('moderator')->id],
                    'is_active' => false,
                ])
                ->call('save')
                ->assertHasNoFormErrors();

            $user = User::find($user->id);
            $this->assertSame('Nama Baru', $user->name);
            $this->assertSame([$role], $user->getRoleNames()->all());
            $this->assertTrue($user->is_active);
        }
    }

    public function test_seeder_creates_one_superadmin_even_when_run_twice(): void
    {
        $this->superadmin->delete();
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(['superadmin@warisalam.test'], User::role('superadmin')->pluck('email')->all());
    }

    private function createUserWithRole(string $role)
    {
        return Livewire::test(CreateUser::class)->fillForm([
            'name' => 'Akun Baru',
            'email' => 'baru@warisalam.test',
            'password' => 'password',
            'roles' => [Role::findByName($role)->id],
        ])->call('create');
    }
}
