<?php

namespace Tests\Browser;

use App\Models\Donation;
use App\Models\HeritageSite;
use App\Models\TransparencyReport;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\ModerationTestData;
use Tests\DuskTestCase;

/**
 * PBI #43 (donate), #44 (report the use of the money) and #45 (public transparency).
 * The payment itself is covered by tests/Feature/DonationTest.php with a fake Midtrans.
 *
 * Run against a *_dusk database: php artisan dusk --filter=PBI43_DonationTest
 */
class PBI43_DonationTest extends DuskTestCase
{
    use ModerationTestData;

    private HeritageSite $site;

    private User $citizen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->site = $this->site('Candi Sewu', ['province' => 'Jawa Tengah']);
        $this->citizen = $this->userWithRole('warga', ['is_active' => true]);
    }

    protected function tearDown(): void
    {
        Storage::disk('public')->delete(TransparencyReport::pluck('evidence_path')->all());

        parent::tearDown();
    }

    /** TC.Donation.001 */
    public function test_visitor_sees_the_paid_total_on_the_site_page(): void
    {
        $this->donation(25000);
        $this->donation(90000, 'failed');

        $this->browse(fn (Browser $browser) => $browser->visit("/sites/{$this->site->id}")
            ->scrollIntoView('#donasi')
            ->assertSeeIn('[data-testid="donation-total"]', 'Rp 25.000')
            ->assertSee('Belum ada laporan penggunaan dana.'));
    }

    /** TC.Donation.002 (negative) */
    public function test_guest_must_log_in_before_donating(): void
    {
        $this->browse(fn (Browser $browser) => $browser->visit("/sites/{$this->site->id}")
            ->scrollIntoView('#donasi')
            ->clickLink('Donasi lewat QRIS')
            ->waitForLocation('/admin/login')->assertPathIs('/admin/login'));
    }

    /** TC.Donation.003 */
    public function test_donor_sees_the_thank_you_page(): void
    {
        $donation = $this->donation(25000);

        $this->browse(fn (Browser $browser) => $browser->loginAs($this->citizen)->visit("/donasi/{$donation->id}")
            ->assertSee('Terima kasih, donasi diterima')->assertSee('Rp 25.000 untuk Candi Sewu'));
    }

    /** TC.Donation.004 (negative) */
    public function test_failed_payment_is_explained(): void
    {
        $donation = $this->donation(25000, 'failed');

        $this->browse(fn (Browser $browser) => $browser->loginAs($this->citizen)->visit("/donasi/{$donation->id}")
            ->assertSee('Pembayaran gagal')->assertSeeLink('Coba Lagi'));
    }

    /** TC.Donation.005 */
    public function test_officer_reports_the_use_of_the_money(): void
    {
        $this->donation(25000);
        $officer = $this->userWithRole('instansi', ['is_active' => true], ['Jawa Tengah']);

        $this->browse(function (Browser $browser) use ($officer) {
            $browser->loginAs($officer)->visit('/dana-donasi')
                ->clickLink('Kelola Laporan Dana')
                ->waitFor('input[name=amount_used]');
            $this->fillReport($browser, '10000')
                ->waitForText('Laporan penggunaan dana tersimpan')
                ->visit("/sites/{$this->site->id}")
                ->scrollIntoView('#donasi')
                ->assertSee('Perbaikan pagar sisi utara')->assertSeeLink('Lihat bukti');
        });
    }

    /** TC.Donation.006 (negative) */
    public function test_more_money_than_was_donated_is_refused(): void
    {
        $this->donation(25000);

        $this->browse(function (Browser $browser) {
            $browser->loginAs($this->userWithRole('admin', ['is_active' => true]))->visit("/dana-donasi/{$this->site->id}");
            // Without the browser's own check, so the server has to refuse it.
            $browser->script('document.querySelector("input[name=amount_used]").form.noValidate = true');
            $this->fillReport($browser, '25001')->waitForText('melebihi sisa donasi (Rp 25.000)');
        });

        $this->assertDatabaseEmpty('transparency_reports');
    }

    /** TC.Donation.007 (negative) */
    public function test_officer_of_another_region_is_refused(): void
    {
        $this->donation(25000);

        $this->browse(fn (Browser $browser) => $browser
            ->loginAs($this->userWithRole('instansi', ['is_active' => true], ['Bali']))
            ->visit('/dana-donasi')->assertDontSee('Candi Sewu')
            ->visit("/dana-donasi/{$this->site->id}")->assertSee('Halaman ini tidak bisa dibuka'));
    }

    private function fillReport(Browser $browser, string $amount): Browser
    {
        $photo = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dusk-bukti.jpg';
        imagejpeg(imagecreatetruecolor(400, 300), $photo);

        return $browser->type('amount_used', $amount)
            ->type('description', 'Perbaikan pagar sisi utara')
            ->attach('evidence', $photo)
            ->press('Simpan Laporan');
    }

    private function donation(int $amount, string $status = 'paid'): Donation
    {
        return Donation::create([
            'heritage_site_id' => $this->site->id,
            'user_id' => $this->citizen->id,
            'order_id' => 'DUSK-'.uniqid(),
            'amount' => $amount,
            'status' => $status,
            'qr_url' => 'https://example.test/qr.png',
        ]);
    }
}
