<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ModerationTestData;
use Tests\DuskTestCase;

/**
 * PBI #30: halaman Laporan Konfirmasi (/moderasi/konfirmasi).
 * Test case: TC.Moderasi.025 – TC.Moderasi.026.
 *
 * Jalankan: php artisan dusk --filter=PBI30_ConfirmationReportTest
 */
class PBI30_ConfirmationReportTest extends DuskTestCase
{
    use ModerationTestData;

    /** TC.Moderasi.025 */
    public function test_report_page_shows_counts(): void
    {
        $report = $this->pending();
        $this->votes($report, confirms: 4, disputes: 1);

        $this->browse(function (Browser $browser) use ($report) {
            $row = '[data-report-row="'.$report->id.'"]';

            $browser->loginAs($this->moderator)
                ->visit('/moderasi')
                ->click('[data-testid="confirmation-report-link"]')
                ->waitFor($row)
                ->assertPathIs('/moderasi/konfirmasi')
                ->assertSeeIn($row.' [data-testid="row-confirm-count"]', '4')
                ->assertSeeIn($row.' [data-testid="row-dispute-count"]', '1');
        });
    }

    /** TC.Moderasi.026 */
    public function test_filter_disputed_reports(): void
    {
        $confirmed = $this->pending([], 120);
        $disputed = $this->pending([], 60);
        $this->votes($confirmed, confirms: 2);
        $this->votes($disputed, confirms: 1, disputes: 3);

        $this->browse(function (Browser $browser) use ($confirmed, $disputed) {
            $browser->loginAs($this->moderator)
                ->visit('/moderasi/konfirmasi')
                ->select('response', 'disputed')
                ->waitForReload(fn (Browser $b) => $b->press('Terapkan'))
                ->assertPresent('[data-report-row="'.$disputed->id.'"]')
                ->assertMissing('[data-report-row="'.$confirmed->id.'"]');
        });
    }
}
