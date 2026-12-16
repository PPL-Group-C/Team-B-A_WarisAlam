<?php

namespace Tests\Browser;

use App\Models\DamageReport;
use App\Models\HeritageSite;
use App\Support\ReportPresenter;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class PBI15_SiteCaseHistoryPositiveTest extends DuskTestCase
{
    /**
     * TC.History.001 (Positive) — Riwayat Candi Borobudur hanya berisi laporan terverifikasi.
     */
    public function testVerifiedHistory(): void
    {
        $site = HeritageSite::where('registration_id', 'CB-JTG-MAGELANG-1991-001')->firstOrFail();

        $verified = DamageReport::where('heritage_site_id', $site->id)   // laporan yang sudah diverifikasi
            ->where('status', 'in_progress')
            ->latest('id')
            ->firstOrFail();
        $pending = DamageReport::where('heritage_site_id', $site->id)    // laporan yang belum diverifikasi
            ->where('status', 'pending')
            ->pluck('id');
        $this->assertNotEmpty($pending, 'Data demo harus punya laporan pending di Candi Borobudur.');

        $this->browse(function (Browser $browser) use ($site, $verified, $pending) {
            $browser->visit('/sites/'.$site->id)                            // 1. buka detail Candi Borobudur
                ->assertSee('Riwayat Laporan Terverifikasi')                // 2. judul riwayat
                ->assertSeeIn('#riwayat-laporan', '1 laporan')
                ->assertSeeIn('#riwayat-laporan', ReportPresenter::code($verified->id))  // 3. kartu laporan terverifikasi
                ->assertSeeIn('#riwayat-laporan', 'Dalam Penanganan')
                ->assertSeeIn('#riwayat-laporan', 'Vandalisme')
                ->assertSeeIn('#riwayat-laporan', 'Level 3 - Sedang')
                ->assertSeeIn('#riwayat-laporan', 'Dilaporkan oleh Rian Hidayat')
                ->assertSeeLink('Lihat rekam jejak kasus');

            foreach ($pending as $id) {                                     // 4. laporan pending tidak tampil
                $browser->assertDontSeeIn('#riwayat-laporan', ReportPresenter::code($id));
            }

            $browser->scrollIntoView('#riwayat-laporan')
                ->screenshot('evidence/TC.History.001');
        });
    }
}