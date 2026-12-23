<?php

namespace Tests\Feature;

use App\Models\DamageReport;
use App\Models\HeritageSite;
use App\Models\SiteAdoption;
use App\Models\User;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

/** PBI-34 (in-app notifications), PBI-35 (email) and PBI-36 (adopted site gets worse). */
class NotificationTest extends TestCase
{
    use CreatesRoleUsers;
    use RefreshDatabase;

    private function report(User $reporter, string $province = 'Jambi'): DamageReport
    {
        $site = HeritageSiteFactory::new()->create(['province' => $province]);

        return DamageReportFactory::new()->atSite($site)->create(['user_id' => $reporter->id]);
    }

    private function approve(DamageReport $report): void
    {
        $this->actingAs($this->userWithRole('moderator'))
            ->post(route('moderation.approve', $report), ['moderator_note' => 'Catatan rahasia untuk instansi'])
            ->assertSessionHasNoErrors();
    }

    /** @return list<string> */
    private function titles(User $user): array
    {
        return $user->notifications()->get()->map(fn ($n) => strtok($n->data['title'], ':'))->all();
    }

    public function test_reporter_is_told_once_when_the_approved_report_is_forwarded(): void
    {
        $reporter = User::factory()->create();
        $this->userWithRole('instansi', ['is_active' => true], ['Jambi']);

        $this->approve($this->report($reporter));

        $this->assertSame(['Laporan disetujui dan diteruskan'], $this->titles($reporter));
        $this->assertStringNotContainsString('rahasia', $reporter->notifications()->sole()->data['body']);
        $this->assertDatabaseCount('notifications', 1); // nobody else gets it
    }

    public function test_reporter_is_told_about_the_approval_when_no_officer_covers_the_province(): void
    {
        $reporter = User::factory()->create();

        $this->approve($this->report($reporter));

        $this->assertSame(['Laporan disetujui'], $this->titles($reporter));
    }

    public function test_reporter_reads_the_rejection_reason_without_the_internal_note(): void
    {
        $reporter = User::factory()->create();
        $report = $this->report($reporter);

        $this->actingAs($this->userWithRole('moderator'))->post(route('moderation.reject', $report), [
            'rejection_reason' => 'Foto tidak menunjukkan kerusakan.',
            'moderator_note' => 'Catatan internal moderator',
        ]);

        $this->actingAs($reporter)->get('/notifikasi')->assertOk()
            ->assertSee('Foto tidak menunjukkan kerusakan.')->assertDontSee('Catatan internal moderator')
            ->assertSee('href="/laporan/'.$report->id.'"', false);
    }

    public function test_bell_counts_unread_ones_until_the_list_is_opened(): void
    {
        $reporter = User::factory()->create();
        $this->approve($this->report($reporter));
        $this->actingAs($reporter);

        $this->get('/laporan')->assertSee('Notifikasi, 1 belum dibaca');
        $this->get('/notifikasi')->assertSee('Baru</span>', false);
        $this->get('/notifikasi')->assertDontSee('Baru</span>', false)->assertSee('Laporan disetujui');
        $this->get('/laporan')->assertDontSee('belum dibaca');
    }

    public function test_email_goes_to_the_reporter_with_a_full_link_and_without_the_internal_note(): void
    {
        $reporter = User::factory()->create();
        $report = $this->report($reporter);

        $this->approve($report);

        $mail = Mail::getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame($reporter->email, $mail->getTo()[0]->getAddress());
        $this->assertSame('Laporan disetujui: '.$report->site->name, $mail->getSubject());
        $this->assertStringContainsString('href="'.route('reports.show', $report).'"', $mail->getHtmlBody());
        $this->assertStringNotContainsString('rahasia', $mail->getHtmlBody());
    }

    public function test_refused_rejection_sends_neither_email_nor_notification(): void
    {
        $reporter = User::factory()->create();

        $this->actingAs($this->userWithRole('moderator'))
            ->post(route('moderation.reject', $this->report($reporter)), ['rejection_reason' => 'buram'])
            ->assertSessionHasErrors('rejection_reason');

        $this->assertSame([], $this->titles($reporter));
        $this->assertCount(0, Mail::getSymfonyTransport()->messages());
    }

    public function test_broken_mail_server_does_not_stop_the_moderator(): void
    {
        config(['queue.default' => 'database', 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $reporter = User::factory()->create();

        $this->approve($this->report($reporter));

        $this->assertSame(['Laporan disetujui'], $this->titles($reporter)); // the bell does not wait for the queue
        $this->assertDatabaseCount('jobs', 1);

        $this->artisan('queue:work --stop-when-empty');
        $this->assertDatabaseCount('jobs', 1); // kept for another try
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_list_is_private(): void
    {
        $this->get('/notifikasi')->assertRedirect(route('filament.admin.auth.login'));

        $this->approve($this->report(User::factory()->create()));
        $this->actingAs(User::factory()->create())->get('/notifikasi')->assertOk()->assertSee('Belum ada notifikasi.');
    }

    public function test_only_active_adopters_hear_that_their_site_got_worse_and_only_once(): void
    {
        $site = HeritageSiteFactory::new()->create();
        $adopter = User::factory()->create();
        $inactive = User::factory()->create(['is_active' => false]);
        foreach ([$adopter, $inactive] as $user) {
            SiteAdoption::create(['heritage_site_id' => $site->id, 'user_id' => $user->id]);
        }
        $addReport = fn () => DamageReportFactory::new()->atSite($site)->create(['status' => 'verified', 'severity' => 5]);

        $this->freezeSecond();
        $this->artisan('sites:recalculate-scores'); // still safe
        $this->assertSame([], $this->titles($adopter));

        $addReport();
        $this->artisan('sites:recalculate-scores');
        $this->artisan('sites:recalculate-scores'); // no change, no second message
        $this->assertSame(['Situs adopsi Anda kini Waspada'], $this->titles($adopter));

        $addReport();
        $addReport();
        $this->travel(1)->seconds();
        $this->artisan('sites:recalculate-scores'); // 14.99…, rounded to 15
        $this->assertSame('threatened', HeritageSite::find($site->id)->status);
        $this->assertSame(['Situs adopsi Anda kini Terancam', 'Situs adopsi Anda kini Waspada'], $this->titles($adopter));

        $this->travel(30)->days();
        $this->artisan('sites:recalculate-scores'); // back to watch: good news, no message
        $this->assertCount(2, $this->titles($adopter));
        $this->assertDatabaseCount('notifications', 2);
    }
}
