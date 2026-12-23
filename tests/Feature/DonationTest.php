<?php

namespace Tests\Feature;

use App\Filament\Resources\Sites\SiteResource;
use App\Models\Donation;
use App\Models\HeritageSite;
use App\Models\TransparencyReport;
use App\Models\User;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

/** PBI-43, 44 and 45. Midtrans is always faked, so nothing leaves this computer. */
class DonationTest extends TestCase
{
    use CreatesRoleUsers;
    use RefreshDatabase;

    private HeritageSite $site;

    private User $citizen;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.midtrans.server_key' => 'test-key']);
        Http::preventStrayRequests();
        Storage::fake('public');

        $this->site = HeritageSiteFactory::new()->create(['name' => 'Candi Sewu', 'province' => 'Jawa Tengah']);
        $this->citizen = User::factory()->create();
    }

    // ---- PBI-43 -----------------------------------------------------------

    public function test_citizen_gets_a_qris_code_and_the_money_counts_only_after_payment(): void
    {
        Http::fake([
            '*/charge' => Http::response(['status_code' => '201', 'actions' => [['name' => 'generate-qr-code', 'url' => 'https://midtrans.test/qr.png']]]),
            '*/status' => fn () => Http::response($this->midtrans(Donation::sole(), 'settlement')),
        ]);

        $response = $this->actingAs($this->citizen)->post(route('donations.store', $this->site), ['amount' => 25000]);

        $donation = Donation::sole();
        $response->assertRedirect(route('donations.show', $donation));
        $this->assertSame(['pending', 25000, $this->citizen->id], [$donation->status, $donation->amount, $donation->user_id]);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.sandbox.midtrans.com/v2/charge'
            && $request['payment_type'] === 'qris' && $request['transaction_details']['gross_amount'] === 25000
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('test-key:')));
        $this->get(route('sites.show', $this->site))->assertSee('Rp 0')->assertDontSee('Rp 25.000');

        $this->getJson(route('donations.show', $donation))->assertExactJson(['status' => 'paid']);
        $this->get(route('donations.show', $donation))->assertSee('Terima kasih');
        $this->get(route('sites.show', $this->site))->assertSee('Rp 25.000');
    }

    #[DataProvider('wrongAmounts')]
    public function test_wrong_amount_is_refused_without_asking_midtrans(mixed $amount): void
    {
        Http::fake();

        $this->actingAs($this->citizen)->post(route('donations.store', $this->site), ['amount' => $amount])
            ->assertSessionHasErrors('amount');

        Http::assertNothingSent();
        $this->assertDatabaseEmpty('donations');
    }

    public static function wrongAmounts(): array
    {
        return ['empty' => [''], 'zero' => [0], 'negative' => [-5000], 'too small' => [999], 'too big' => [10000001], 'text' => ['lima ribu'], 'decimal' => ['1000.5']];
    }

    #[DataProvider('midtransFailures')]
    public function test_no_donation_is_recorded_when_midtrans_gives_no_code(int $http, array $body): void
    {
        Http::fake(['*' => Http::response($body, $http)]);

        $this->actingAs($this->citizen)->post(route('donations.store', $this->site), ['amount' => 5000])
            ->assertSessionHasErrors(['amount' => 'Kode QRIS gagal dibuat. Coba lagi beberapa saat lagi.']);

        $this->assertDatabaseEmpty('donations');
    }

    public static function midtransFailures(): array
    {
        return ['wrong key' => [401, []], 'down' => [500, []], 'refused with HTTP 200' => [200, ['status_code' => '402', 'status_message' => 'channel not active']]];
    }

    public function test_page_explains_that_donations_are_off_without_a_key(): void
    {
        config(['services.midtrans.server_key' => null]);

        $this->actingAs($this->citizen)->get(route('donations.create', $this->site))
            ->assertOk()->assertSee('Donasi belum bisa dipakai')->assertDontSee('Buat Kode QRIS');
        $this->get(route('donations.show', $this->donation()))->assertOk(); // asks Midtrans nothing
    }

    public function test_guest_deactivated_account_and_other_citizen_are_kept_out(): void
    {
        $donation = $this->donation();

        $this->get(route('donations.create', $this->site))->assertRedirect(route('filament.admin.auth.login'));
        $this->post(route('donations.store', $this->site), ['amount' => 5000])->assertRedirect(route('filament.admin.auth.login'));

        $this->actingAs(User::factory()->create())->get(route('donations.show', $donation))->assertNotFound();
        $this->actingAs(User::factory()->create(['is_active' => false]))
            ->post(route('donations.store', $this->site), ['amount' => 5000])->assertForbidden();
    }

    public function test_notification_from_midtrans_marks_the_donation_paid_once(): void
    {
        $donation = $this->donation();

        $this->postJson(route('donations.notification'), $this->midtrans($donation, 'settlement'))->assertOk();
        $this->assertSame('paid', $donation->refresh()->status);

        // Late or repeated messages never undo a payment.
        $this->postJson(route('donations.notification'), $this->midtrans($donation, 'expire'))->assertOk();
        $this->postJson(route('donations.notification'), $this->midtrans($donation, 'settlement'))->assertOk();
        $this->assertSame('paid', $donation->refresh()->status);
        $this->assertSame(25000, (int) $this->site->donations()->paid()->sum('amount'));
    }

    public function test_forged_or_mismatching_notification_changes_nothing(): void
    {
        $donation = $this->donation();
        $real = $this->midtrans($donation, 'settlement');

        $this->postJson(route('donations.notification'), ['signature_key' => 'palsu'] + $real)->assertForbidden();
        $this->postJson(route('donations.notification'), [])->assertForbidden();
        $this->postJson(route('donations.notification'), ['order_id' => ['x']] + $real)->assertForbidden();
        $this->postJson(route('donations.notification'), $this->midtrans($donation, 'settlement', '1000.00'))->assertOk();
        $this->assertSame('pending', $donation->refresh()->status);

        // Without a key everybody could calculate the signature.
        config(['services.midtrans.server_key' => null]);
        $this->postJson(route('donations.notification'), $this->midtrans($donation, 'settlement'))->assertForbidden();
        $this->assertSame('pending', $donation->refresh()->status);
    }

    public function test_expired_payment_is_not_counted(): void
    {
        $donation = $this->donation();
        Http::fake(['*/status' => Http::response($this->midtrans($donation, 'expire'))]);

        $this->actingAs($this->citizen)->get(route('donations.show', $donation))->assertSee('Pembayaran gagal');

        $this->assertSame(0, (int) $this->site->donations()->paid()->sum('amount'));
    }

    // ---- PBI-44 -----------------------------------------------------------

    public function test_officer_reports_the_use_of_the_money_and_visitors_see_it(): void
    {
        $this->donation('paid');
        $other = HeritageSiteFactory::new()->create(['name' => 'Pura Besakih', 'province' => 'Bali']);
        $this->donation('paid', $other);

        $this->actingAs($this->userWithRole('instansi', [], ['Jawa Tengah']));
        $this->get(route('transparency.index'))->assertSee('Candi Sewu')->assertDontSee('Pura Besakih');
        $this->post(route('transparency.store', $this->site), $this->use())->assertRedirect(route('transparency.show', $this->site));

        $report = TransparencyReport::sole();
        Storage::disk('public')->assertExists($report->evidence_path);

        auth()->logout();
        $this->get(route('sites.show', $this->site))->assertOk()
            ->assertSee('Rp 25.000')->assertSee('Rp 10.000')->assertSee('Perbaikan pagar sisi utara')->assertSee($report->evidenceUrl(), false);
        $this->get(route('sites.show', $other))->assertDontSee('Perbaikan pagar sisi utara');
    }

    public function test_only_admins_and_officers_of_the_region_may_report(): void
    {
        $this->donation('paid');

        $this->post(route('transparency.store', $this->site), $this->use())->assertRedirect(route('filament.admin.auth.login'));
        foreach ([$this->citizen, $this->userWithRole('moderator'), $this->userWithRole('instansi', [], ['Bali']), $this->userWithRole('instansi')] as $user) {
            $this->actingAs($user)->get(route('transparency.show', $this->site))->assertForbidden();
            $this->post(route('transparency.store', $this->site), $this->use())->assertForbidden();
        }
        $this->assertDatabaseEmpty('transparency_reports');

        $this->actingAs($this->userWithRole('admin'))->post(route('transparency.store', $this->site), $this->use())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('transparency_reports', 1);
    }

    public function test_wrong_report_is_refused_and_saves_nothing(): void
    {
        $this->donation('paid');
        $this->donation('pending'); // must not raise the limit
        $this->actingAs($this->userWithRole('admin'));

        foreach ([
            ['amount_used' => 25001],
            ['amount_used' => 0],
            ['description' => ''],
            ['evidence' => null],
            ['evidence' => UploadedFile::fake()->create('virus.exe', 10)],
            ['evidence' => UploadedFile::fake()->create('halaman.html', 10, 'text/html')],
            ['evidence' => UploadedFile::fake()->create('besar.pdf', 3000, 'application/pdf')],
        ] as $wrong) {
            $this->post(route('transparency.store', $this->site), $wrong + $this->use())->assertSessionHasErrors(array_key_first($wrong));
        }

        $this->assertDatabaseEmpty('transparency_reports');
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_site_without_paid_donations_has_nothing_to_report(): void
    {
        $this->donation('pending');

        $this->actingAs($this->userWithRole('admin'))->get(route('transparency.index'))->assertDontSee('Candi Sewu');
        $this->get(route('transparency.show', $this->site))->assertNotFound();
    }

    // ---- PBI-45 -----------------------------------------------------------

    public function test_visitor_sees_the_total_and_that_nothing_was_used_yet(): void
    {
        $this->donation('paid');
        $this->donation('paid');
        $this->donation('failed');

        $this->get(route('sites.show', $this->site))->assertOk()
            ->assertSee('Rp 50.000')->assertSee('Belum ada laporan penggunaan dana.')
            ->assertSee('href="'.route('donations.create', $this->site).'"', false);
    }

    public function test_site_with_donations_cannot_be_deleted(): void
    {
        $this->actingAs($this->userWithRole('admin'));
        $this->assertTrue(SiteResource::getDeleteAuthorizationResponse($this->site)->allowed());

        $this->donation('paid');
        $this->assertFalse(SiteResource::getDeleteAuthorizationResponse($this->site)->allowed());
    }

    // ---- data -------------------------------------------------------------

    private function donation(string $status = 'pending', ?HeritageSite $site = null): Donation
    {
        return Donation::create([
            'heritage_site_id' => ($site ?? $this->site)->id,
            'user_id' => $this->citizen->id,
            'order_id' => 'WARISALAM-'.uniqid(),
            'amount' => 25000,
            'status' => $status,
            'qr_url' => 'https://midtrans.test/qr.png',
        ]);
    }

    private function use(): array
    {
        return [
            'amount_used' => 10000,
            'description' => 'Perbaikan pagar sisi utara',
            'evidence' => UploadedFile::fake()->create('nota.pdf', 100, 'application/pdf'),
        ];
    }

    /** A signed message in the form Midtrans sends. */
    private function midtrans(Donation $donation, string $status, string $amount = '25000.00'): array
    {
        return [
            'order_id' => $donation->order_id,
            'status_code' => '200',
            'gross_amount' => $amount,
            'transaction_status' => $status,
            'signature_key' => hash('sha512', $donation->order_id.'200'.$amount.config('services.midtrans.server_key')),
        ];
    }
}
