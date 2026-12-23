<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Register;
use App\Models\User;
use Database\Factories\DamageReportFactory;
use Filament\Auth\Notifications\VerifyEmail;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

/** A visitor makes their own citizen account. */
class RegistrationTest extends TestCase
{
    use CreatesRoleUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_visitor_registers_as_a_citizen_and_continues_to_the_report_form(): void
    {
        $this->get('/')->assertSee('href="'.route('filament.admin.auth.register').'"', false);
        $this->get('/laporan/baru')->assertRedirect(route('filament.admin.auth.login'));

        $this->register()->assertHasNoFormErrors()->assertRedirect(route('reports.create'));

        $user = User::firstWhere('email', 'baru@example.com');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['warga'], $user->getRoleNames()->all());
        $this->assertTrue($user->is_active);

        // The report form waits until the address is confirmed; the link in the email leads back to it.
        $this->get('/laporan/baru')->assertRedirect(route('filament.admin.auth.email-verification.prompt'));
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        $this->get(Notification::sent($user, VerifyEmail::class)->first()->url)->assertRedirect(route('reports.create'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        $this->actingAs($user->fresh());
        $this->get('/laporan/baru')->assertOk();
        $this->get('/admin')->assertRedirect('/');
        $this->get('/admin/users')->assertForbidden();
        $this->get('/moderasi')->assertForbidden();
    }

    /** Negative: without a confirmed address, or with a link for someone else, nothing can be sent. */
    public function test_unverified_account_cannot_report_or_vote(): void
    {
        $user = User::factory()->unverified()->create();
        $prompt = route('filament.admin.auth.email-verification.prompt');
        $report = DamageReportFactory::new()->create();

        $this->actingAs($user);
        $this->post('/laporan', [])->assertRedirect($prompt);
        $this->post("/laporan/{$report->id}/verifikasi", ['verdict' => 'confirm'])->assertRedirect($prompt);
        $this->assertDatabaseCount('damage_reports', 1);
        $this->assertDatabaseCount('report_verifications', 0);

        $this->get(Filament::getVerifyEmailUrl(User::factory()->unverified()->create()))->assertForbidden();
        $this->get(Filament::getVerifyEmailUrl($user).'x')->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $this->get('/laporan')->assertOk(); // reading stays possible
        $this->get('/laporan/saya')->assertOk();
    }

    public function test_new_citizen_is_not_sent_back_to_an_admin_page(): void
    {
        $this->get('/admin/users')->assertRedirect(route('filament.admin.auth.login'));

        $this->register()->assertRedirect(url('/admin')); // which sends a citizen to the home page
    }

    public function test_forbidden_page_shows_the_account_and_a_way_out(): void
    {
        $citizen = $this->userWithRole('warga', ['is_active' => true]);

        foreach (['/admin/users', '/moderasi'] as $page) {
            $this->actingAs($citizen)->get($page)->assertForbidden()
                ->assertSee($citizen->email)
                ->assertSee('Keluar');
        }
    }

    public function test_visitor_cannot_choose_a_role(): void
    {
        $this->userWithRole('admin');
        $this->register(['roles' => ['admin'], 'is_admin' => true]);

        $this->assertSame(['warga'], User::firstWhere('email', 'baru@example.com')->getRoleNames()->all());
    }

    public function test_used_email_and_short_password_are_rejected(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);

        $this->register(['email' => 'ada@example.com'])->assertHasFormErrors(['email']);
        $this->register(['password' => 'pendek', 'passwordConfirmation' => 'pendek'])->assertHasFormErrors(['password']);
        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_wrong_confirmation_is_rejected(): void
    {
        $this->register(['passwordConfirmation' => 'beda-sekali'])->assertHasFormErrors(['password']);
        $this->assertGuest();
    }

    private function register(array $data = []): Testable
    {
        return Livewire::test(Register::class)->fillForm([
            'name' => 'Warga Baru',
            'email' => 'baru@example.com',
            'password' => 'rahasia-123',
            'passwordConfirmation' => 'rahasia-123',
            ...$data,
        ])->call('register');
    }
}
