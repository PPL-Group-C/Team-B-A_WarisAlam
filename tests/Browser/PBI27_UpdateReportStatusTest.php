<?php

namespace Tests\Browser;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ModerationTestData;
use Tests\Browser\Pages\AgencyPage;
use Tests\DuskTestCase;

/**
 * PBI #27: petugas instansi memperbarui status laporan menjadi Dalam Penanganan
 * atau Selesai, disertai catatan dan foto bukti lapangan.
 * Test case di sheet: TC.Instansi.008 – TC.Instansi.011.
 *
 * Strategi pengujian (E2E, black-box):
 * - Alur status: Diteruskan → Dalam Penanganan (foto opsional) → Selesai (foto wajib) → terkunci.
 * - Partisi catatan: kosong / < 10 karakter (ditolak) | ≥ 10 karakter (diterima).
 * - Partisi foto saat Selesai: tanpa foto (ditolak) | 1 foto JPG (diterima).
 * - Konfirmasi: Batal (status tetap) | Ya, Perbarui Status (status berubah).
 *
 * Jalankan: php artisan dusk --filter=PBI27_UpdateReportStatusTest
 */
class PBI27_UpdateReportStatusTest extends DuskTestCase
{
    use ModerationTestData;

    private const NOTE_PROGRESS = 'Tim konservasi dijadwalkan membersihkan coretan besok pagi.';

    private const NOTE_DONE = 'Coretan sudah dibersihkan tanpa merusak permukaan batu.';

    private function officer(): User
    {
        return $this->userWithRole('instansi', ['name' => 'Dewi Petugas BPK'], ['Jawa Tengah']);
    }

    /** Foto bukti asli di disk untuk diunggah lewat input file. */
    private function evidenceFile(string $name = 'bukti-selesai.jpg'): string
    {
        $path = storage_path('app/dusk-uploads/'.$name);
        @mkdir(dirname($path), 0777, true);

        $image = imagecreatetruecolor(800, 600);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 80));
        imagestring($image, 5, 290, 290, 'FOTO BUKTI SELESAI', imagecolorallocate($image, 255, 255, 255));
        imagejpeg($image, $path, 85);
        imagedestroy($image);

        return $path;
    }

    /** Isi catatan, klik tombol aksi, lalu konfirmasi di modal. */
    private function submitStatus(Browser $browser, string $note, string $button): Browser
    {
        return $browser->type('#agency_note', $note)
            ->press($button)
            ->waitFor('[data-testid="status-confirm-modal"]')
            ->screenshot($this->screenshotName('konfirmasi'))
            ->waitForReload(fn (Browser $b) => $b->press('Ya, Perbarui Status'))
            ->waitFor('@detail');
    }

    private function screenshotName(string $step): string
    {
        return 'evidence/'.class_basename(static::class).'-'.$this->name().'-'.$step;
    }

    protected function tearDown(): void
    {
        foreach (Storage::disk('public')->directories('reports') as $dir) {
            if (Storage::disk('public')->exists($dir.'/progress')) {
                Storage::disk('public')->deleteDirectory($dir.'/progress');
            }
        }
        @array_map('unlink', glob(storage_path('app/dusk-uploads/*')) ?: []);

        parent::tearDown();
    }

    /** TC.Instansi.008 */
    public function test_officer_marks_report_as_in_progress(): void
    {
        $officer = $this->officer();
        $report = $this->forwardedTo('Jawa Tengah', ['severity' => 4], 60, 'Candi Borobudur');

        $this->browse(function (Browser $browser) use ($officer, $report) {
            $browser->loginAs($officer)
                ->visit(new AgencyPage(['report' => $report->id]))
                ->assertSeeIn('[data-testid="next-status-badge"]', 'Diteruskan → Dalam Penanganan')
                ->assertSee('(opsional)');

            $this->submitStatus($browser, self::NOTE_PROGRESS, 'Tandai Dalam Penanganan');

            $browser->assertSeeIn('[data-flash="success"]', 'Laporan '.AgencyPage::code($report->id).' diperbarui menjadi Dalam Penanganan.')
                ->assertSeeIn('@detail', 'Diteruskan → Dalam Penanganan')
                ->assertSeeIn('@detail', self::NOTE_PROGRESS)
                ->assertSeeIn('@detail', 'Dewi Petugas BPK')
                ->assertSeeIn('[data-testid="next-status-badge"]', 'Dalam Penanganan → Selesai');
        });

        $this->assertSame('in_progress', $report->fresh()->status);
    }

    /** TC.Instansi.009 */
    public function test_officer_resolves_report_with_photo_evidence(): void
    {
        $officer = $this->officer();
        $report = $this->forwardedTo('Jawa Tengah', ['severity' => 4], 60, 'Candi Borobudur', 'in_progress');
        $file = $this->evidenceFile();

        $this->browse(function (Browser $browser) use ($officer, $report, $file) {
            $browser->loginAs($officer)
                ->visit(new AgencyPage(['report' => $report->id]))
                ->assertSee('minimal 1 foto bukti')
                ->attach('evidence_photos[]', $file)
                ->waitFor('[data-testid="selected-evidence-files"]')
                ->assertSeeIn('[data-testid="selected-evidence-files"]', 'bukti-selesai.jpg');

            $this->submitStatus($browser, self::NOTE_DONE, 'Tandai Selesai');

            // Laporan selesai pindah dari filter bawaan "Perlu tindak lanjut", jadi buka dengan status=all.
            $browser->assertSeeIn('[data-flash="success"]', 'diperbarui menjadi Selesai.')
                ->visit(new AgencyPage(['status' => 'all', 'report' => $report->id]))
                ->assertSeeIn('[data-testid="status-completed-notice"]', 'Penanganan laporan ini telah selesai dan tidak dapat diubah lagi.')
                ->assertMissing('[data-testid="agency-status-form"]')
                ->assertSeeIn('@detail', self::NOTE_DONE)
                ->assertPresent('[data-testid="history-photos"] img');
        });

        $this->assertSame('resolved', $report->fresh()->status);
    }

    /** TC.Instansi.010 */
    public function test_invalid_note_or_missing_photo_is_rejected(): void
    {
        $officer = $this->officer();
        $report = $this->forwardedTo('Jawa Tengah', [], 60, 'Candi Mendut', 'in_progress');

        $this->browse(function (Browser $browser) use ($officer, $report) {
            $browser->loginAs($officer)
                ->visit(new AgencyPage(['report' => $report->id]))
                ->type('#agency_note', 'Selesai')
                ->assertSee('7 karakter (minimal 10)');

            // Catatan terlalu pendek dan tanpa foto bukti.
            $browser->press('Tandai Selesai')
                ->waitFor('[data-testid="status-confirm-modal"]')
                ->waitForReload(fn (Browser $b) => $b->press('Ya, Perbarui Status'))
                ->waitFor('@detail')
                ->assertSee('Catatan tindak lanjut minimal 10 karakter.')
                ->assertSee('Unggah minimal 1 foto bukti penyelesaian.');

            // Catatan sudah benar, tetapi foto bukti tetap belum ada.
            $this->submitStatus($browser, self::NOTE_DONE, 'Tandai Selesai');
            $browser->assertSee('Unggah minimal 1 foto bukti penyelesaian.')
                ->assertDontSee('Catatan tindak lanjut minimal 10 karakter.')
                ->assertSeeIn('[data-testid="next-status-badge"]', 'Dalam Penanganan → Selesai');
        });

        $this->assertSame('in_progress', $report->fresh()->status);
    }

    /** TC.Instansi.011 */
    public function test_cancel_confirmation_keeps_status(): void
    {
        $officer = $this->officer();
        $report = $this->forwardedTo('Jawa Tengah', [], 60, 'Candi Pawon');

        $this->browse(function (Browser $browser) use ($officer, $report) {
            $browser->loginAs($officer)
                ->visit(new AgencyPage(['report' => $report->id]))
                ->type('#agency_note', self::NOTE_PROGRESS)
                ->press('Tandai Dalam Penanganan')
                ->waitFor('[data-testid="status-confirm-modal"]')
                ->assertSeeIn('[data-testid="status-confirm-modal"]', 'Ubah status laporan '.AgencyPage::code($report->id).'?')
                ->press('Batal')
                ->waitUntilMissing('[data-testid="status-confirm-modal"]')
                ->assertSeeIn('[data-testid="next-status-badge"]', 'Diteruskan → Dalam Penanganan')
                ->assertMissing('[data-flash="success"]');
        });

        $this->assertSame('forwarded', $report->fresh()->status);
    }
}
