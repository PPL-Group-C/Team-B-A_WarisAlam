<?php

namespace Tests\Feature\Moderation;

use App\Models\User;
use App\Services\ReportStatusService;
use Database\Factories\DamageReportFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

/**
 * Tampilan dasbor moderasi untuk laporan milik moderator sendiri: tombol
 * Setujui, Tolak, dan Tandai Duplikat dinonaktifkan sejak awal, bukan baru
 * ditolak setelah dikirim.
 */
class OwnReportViewTest extends TestCase
{
    use CreatesRoleUsers, RefreshDatabase;

    private const NOTICE = 'Ini laporan Anda sendiri. Laporan harus diperiksa moderator lain.';

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moderator = $this->userWithRole('moderator');
    }

    public function test_own_pending_report_shows_notice_and_disabled_actions(): void
    {
        $report = DamageReportFactory::new()->create(['user_id' => $this->moderator->id]);
        // Laporan lain di situs yang sama: biasanya memunculkan kotak "Tandai Duplikat".
        DamageReportFactory::new()->create(['heritage_site_id' => $report->heritage_site_id]);

        $page = $this->actingAs($this->moderator)
            ->get(route('moderation.index', ['report' => $report->id]))
            ->assertOk()
            ->assertSee(self::NOTICE)
            ->assertDontSee('Tombol Setujui dan Tolak hanya tersedia');

        $html = $page->getContent();
        $this->assertTrue($this->buttonDisabled($html, 'approve'));
        $this->assertTrue($this->buttonDisabled($html, 'reject'));
        $page->assertDontSee('href="#tandai-duplikat"', false)
            ->assertDontSee(route('moderation.duplicate', $report), false);
    }

    public function test_other_moderator_can_still_decide_the_report(): void
    {
        $report = DamageReportFactory::new()->create(['user_id' => $this->moderator->id]);
        $other = $this->userWithRole('moderator');

        $html = $this->actingAs($other)
            ->get(route('moderation.index', ['report' => $report->id]))
            ->assertOk()
            ->assertDontSee(self::NOTICE)
            ->getContent();

        $this->assertFalse($this->buttonDisabled($html, 'approve'));
        $this->assertFalse($this->buttonDisabled($html, 'reject'));
    }

    public function test_service_rule_only_applies_to_own_pending_reports(): void
    {
        $service = app(ReportStatusService::class);
        $own = DamageReportFactory::new()->create(['user_id' => $this->moderator->id]);
        $others = DamageReportFactory::new()->create();
        $ownVerified = DamageReportFactory::new()->create(['user_id' => $this->moderator->id, 'status' => 'verified']);

        $this->assertTrue($service->isOwnPendingReport($own, $this->moderator));
        $this->assertFalse($service->isOwnPendingReport($others, $this->moderator));
        $this->assertFalse($service->isOwnPendingReport($ownVerified, $this->moderator));
        $this->assertFalse($service->isOwnPendingReport($own, null));
    }

    /** Apakah tombol aksi punya atribut HTML "disabled" (bukan kelas Tailwind "disabled:..."). */
    private function buttonDisabled(string $html, string $action): bool
    {
        $this->assertSame(1, preg_match('/<button(?=[^>]*data-action="'.$action.'")[^>]*>/s', $html, $tag), "tombol {$action} tidak ditemukan");

        return preg_match('/\sdisabled(?=[\s>=])/', $tag[0]) === 1;
    }
}
