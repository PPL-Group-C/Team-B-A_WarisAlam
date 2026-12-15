<?php

namespace Tests\Browser\BlackBox;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI #29: As a citizen, I want to earn or lose reputation points based on my report outcomes,
 * so that accurate reporters are recognised.
 *
 * Preconditions (a moderator decision on a report) are set up by changing the report's status as test
 * data. Every expected result is judged only on screen: the points page, the header and the report cards.
 *
 * Rules used as the specification (config/reputation.php):
 *   approved +10, community-verified +5, community-disputed -5, duplicate -2, rejected -10,
 *   tiers: 0 Relawan Baru, 100 Relawan Pratama, 500 Relawan Madya, 1000 Relawan Utama,
 *   the visible score never goes below 0.
 */
class ReputationBlackBoxTest extends DuskTestCase
{
    use BlackBoxSupport, DatabaseMigrations;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->seedUser('Budi Santoso');
    }

    // ===================== POSITIVE =====================

    /** TC-REP-P01 | EP | an approved report earns +10 and shows in the history */
    public function test_tc_rep_p01_approved_report_earns_points(): void
    {
        $this->seedReport($this->owner)->update(['status' => 'approved']);

        $this->browse(function (Browser $b) {
            $b->loginAs($this->owner)->visit('/poin')
                ->assertSee('10 Poin')
                ->assertSee('Laporan disetujui moderator')
                ->assertSee('+10');

            $this->evidence($b);
        });
    }

    /** TC-REP-P02 | EP | the header shows the total and the tier */
    public function test_tc_rep_p02_header_shows_points_and_tier(): void
    {
        $this->seedReport($this->owner)->update(['status' => 'approved']);

        $this->browse(function (Browser $b) {
            $b->loginAs($this->owner)->visit('/laporan')
                ->assertSeeIn('header', '10 Poin')
                ->assertSeeIn('header', 'Relawan Baru');

            $this->evidence($b);
        });
    }

    /** TC-REP-P03 | BVA | three citizen confirmations earn +5 for the owner */
    public function test_tc_rep_p03_community_confirmation_earns_points(): void
    {
        $report = $this->seedReport($this->owner);
        $voters = [$this->seedUser('Siti Rahma'), $this->seedUser('Andi Wijaya'), $this->seedUser('Dewi Lestari')];

        $this->browse(function (Browser $b) use ($report, $voters) {
            foreach ($voters as $i => $voter) {
                $b->loginAs($voter)->visit("/laporan/{$report->id}")
                    ->waitForText('Verifikasi Warga')
                    ->click('button[name="verdict"][value="confirm"]')
                    ->waitForText(($i + 1).' Dikonfirmasi');
            }

            $b->loginAs($this->owner)->visit('/poin')
                ->assertSee('5 Poin')
                ->assertSee('Laporan dikonfirmasi warga');

            $this->evidence($b);
        });
    }

    /** TC-REP-P04 | EP | points from several reports add up */
    public function test_tc_rep_p04_points_from_two_reports_add_up(): void
    {
        $this->seedReport($this->owner)->update(['status' => 'approved']);
        $this->seedReport($this->owner)->update(['status' => 'approved']);

        $this->browse(function (Browser $b) {
            $b->loginAs($this->owner)->visit('/poin')
                ->assertSee('20 Poin');

            $this->evidence($b);
        });
    }

    /** TC-REP-P05 | EP | the page shows the tier and the way to the next tier */
    public function test_tc_rep_p05_page_shows_tier_and_progress(): void
    {
        $this->seedReport($this->owner)->update(['status' => 'approved']);

        $this->browse(function (Browser $b) {
            $b->loginAs($this->owner)->visit('/poin')
                ->assertSee('Relawan Baru')
                ->assertSee('90 poin lagi menuju Relawan Pratama');

            $this->evidence($b);
        });
    }

    /** TC-REP-P06 | EP | recognition: a named reporter's tier is shown on the report card */
    public function test_tc_rep_p06_tier_is_shown_next_to_a_named_reporter(): void
    {
        $this->seedReport($this->owner, ['is_anonymous' => false])->update(['status' => 'approved']);

        $this->browse(function (Browser $b) {
            $b->visit('/laporan')
                ->assertSeeIn('article', 'Dilaporkan oleh Budi Santoso')
                ->assertSeeIn('article', 'Relawan Baru');

            $this->evidence($b);
        });
    }

    // ===================== NEGATIVE =====================

    /** TC-REP-N01 | EP | a rejected report loses points, but the visible score stops at 0 */
    public function test_tc_rep_n01_rejected_report_loses_points(): void
    {
        $this->seedReport($this->owner)->update(['status' => 'rejected']);

        $this->browse(function (Browser $b) {
            $b->loginAs($this->owner)->visit('/poin')
                ->assertSee('0 Poin')
                ->assertSee('Laporan ditolak moderator')
                ->assertSee('-10');

            $this->evidence($b);
        });
    }

    /** TC-REP-N02 | EP | a report that has not been decided earns nothing */
    public function test_tc_rep_n02_undecided_report_earns_nothing(): void
    {
        $this->seedReport($this->owner);

        $this->browse(function (Browser $b) {
            $b->loginAs($this->owner)->visit('/poin')
                ->assertSee('0 Poin')
                ->assertSee('Belum ada riwayat poin.');

            $this->evidence($b);
        });
    }

    /** TC-REP-N03 | EP | an anonymous reporter's tier is never shown publicly */
    public function test_tc_rep_n03_anonymous_reporter_has_no_public_tier(): void
    {
        $this->seedReport($this->owner, ['is_anonymous' => true])->update(['status' => 'approved']);

        $this->browse(function (Browser $b) {
            $b->visit('/laporan')
                ->assertSeeIn('article', 'Dilaporkan oleh Pelapor Anonim')
                ->assertDontSeeIn('article', 'Relawan')
                ->assertDontSeeIn('article', 'Budi Santoso');

            $this->evidence($b);
        });
    }

    /** TC-REP-N04 | EP | another user's points are not visible on my page */
    public function test_tc_rep_n04_other_users_points_are_not_shown(): void
    {
        $this->seedReport($this->owner)->update(['status' => 'approved']);
        $other = $this->seedUser('Siti Rahma');

        $this->browse(function (Browser $b) use ($other) {
            $b->loginAs($other)->visit('/poin')
                ->assertSee('0 Poin')
                ->assertSee('Belum ada riwayat poin.')
                ->assertDontSee('Laporan disetujui moderator');

            $this->evidence($b);
        });
    }

    /** TC-REP-N05 | EP | if the moderator takes the approval back, the points go too */
    public function test_tc_rep_n05_reverting_an_approval_removes_the_points(): void
    {
        $report = $this->seedReport($this->owner);
        $report->update(['status' => 'approved']);
        $report->update(['status' => 'submitted']);

        $this->browse(function (Browser $b) {
            $b->loginAs($this->owner)->visit('/poin')
                ->assertSee('0 Poin')
                ->assertSee('Belum ada riwayat poin.');

            $this->evidence($b);
        });
    }

    /** TC-REP-N06 | EP | a duplicate report costs 2 points (the score stops at 0) */
    public function test_tc_rep_n06_duplicate_report_loses_points(): void
    {
        $this->seedReport($this->owner)->update(['rejected_as_duplicate' => true]);

        $this->browse(function (Browser $b) {
            $b->loginAs($this->owner)->visit('/poin')
                ->assertSee('Laporan ditandai duplikat')
                ->assertSee('-2')
                ->assertSee('0 Poin');

            $this->evidence($b);
        });
    }

    /** TC-REP-N07 | BVA | two confirmations (one below the bound) earn nothing yet */
    public function test_tc_rep_n07_two_confirmations_earn_no_points(): void
    {
        $report = $this->seedReport($this->owner);
        $voters = [$this->seedUser('Siti Rahma'), $this->seedUser('Andi Wijaya')];

        $this->browse(function (Browser $b) use ($report, $voters) {
            foreach ($voters as $i => $voter) {
                $b->loginAs($voter)->visit("/laporan/{$report->id}")
                    ->waitForText('Verifikasi Warga')
                    ->click('button[name="verdict"][value="confirm"]')
                    ->waitForText(($i + 1).' Dikonfirmasi');
            }

            $b->loginAs($this->owner)->visit('/poin')
                ->assertSee('0 Poin')
                ->assertSee('Belum ada riwayat poin.');

            $this->evidence($b);
        });
    }
}
