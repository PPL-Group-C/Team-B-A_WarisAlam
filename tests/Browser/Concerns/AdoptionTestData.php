<?php

namespace Tests\Browser\Concerns;

use App\Enums\ReportStatus;
use App\Models\DamageReport;
use App\Models\HeritageSite;
use App\Models\SiteAdoption;
use App\Models\SiteCheckIn;
use App\Models\User;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Laravel\Dusk\Browser;

/**
 * Data uji untuk test Dusk PBI-37 (adopsi), PBI-38 (check-in GPS) dan
 * PBI-39 (badge Site Guardian).
 *
 * Setiap test membuat situs dan akun ujinya sendiri, lalu menghapusnya lagi
 * setelah selesai (check-in, adopsi dan badge ikut terhapus lewat
 * cascadeOnDelete), jadi data demo di database tidak berubah.
 *
 * Jalankan server dulu: php artisan serve (APP_URL=http://127.0.0.1:8000).
 */
trait AdoptionTestData
{
    /** Koordinat Candi Borobudur, dipakai sebagai titik situs uji. */
    protected const SITE_LAT = -7.607874;

    protected const SITE_LNG = 110.203751;

    /** Meter per derajat lintang (radius bumi 6.371 km), sama dengan App\Support\Geo. */
    protected const METERS_PER_DEGREE = 111_194.9266;

    /** @var array<int, HeritageSite> */
    protected array $testSites = [];

    /** @var array<int, User> */
    protected array $testUsers = [];

    /** Dipanggil otomatis oleh Laravel setelah setiap test. */
    protected function tearDownAdoptionTestData(): void
    {
        foreach ($this->testSites as $site) {
            DamageReport::where('heritage_site_id', $site->id)->delete();
            $site->delete();
        }

        foreach ($this->testUsers as $user) {
            DamageReport::where('user_id', $user->id)->delete();
            $user->delete();
        }

        $this->testSites = [];
        $this->testUsers = [];
    }

    // ---- Pembuat data -----------------------------------------------------

    protected function makeSite(string $name, array $attributes = []): HeritageSite
    {
        return $this->testSites[] = HeritageSiteFactory::new()->create([
            'name' => $name,
            'latitude' => self::SITE_LAT,
            'longitude' => self::SITE_LNG,
            'checkin_radius_m' => 500,
            ...$attributes,
        ]);
    }

    protected function makeCitizen(string $name = 'Warga Uji'): User
    {
        return $this->testUsers[] = User::factory()->create(['name' => $name]);
    }

    protected function adopt(User $user, HeritageSite $site): void
    {
        SiteAdoption::create(['heritage_site_id' => $site->id, 'user_id' => $user->id]);
    }

    /** Check-in lama, satu per hari, mulai kemarin ke belakang. */
    protected function pastCheckIns(User $user, HeritageSite $site, int $days): void
    {
        foreach (range(1, $days) as $daysAgo) {
            SiteCheckIn::create([
                'heritage_site_id' => $site->id,
                'user_id' => $user->id,
                'latitude' => $site->latitude,
                'longitude' => $site->longitude,
                'distance_m' => 0,
                'created_at' => now()->subDays($daysAgo),
                'updated_at' => now()->subDays($daysAgo),
            ]);
        }
    }

    protected function report(User $user, HeritageSite $site, ReportStatus $status): DamageReport
    {
        return DamageReportFactory::new()->atSite($site)->create([
            'user_id' => $user->id,
            'status' => $status->value,
        ]);
    }

    // ---- Aksi di browser --------------------------------------------------

    /**
     * Ganti GPS browser dengan posisi palsu sejauh $meters di utara titik
     * situs, supaya tombol "Check-in di Lokasi" bisa diuji tanpa GPS asli.
     */
    protected function fakeGpsNorthOfSite(Browser $browser, float $meters, int $accuracy = 8): void
    {
        $lat = self::SITE_LAT + $meters / self::METERS_PER_DEGREE;
        $lng = self::SITE_LNG;

        $browser->script(<<<JS
            Object.defineProperty(navigator.geolocation, 'getCurrentPosition', {
                configurable: true,
                value: (ok) => ok({ coords: { latitude: {$lat}, longitude: {$lng}, accuracy: {$accuracy} } }),
            });
        JS);
    }

    /** Klik "Check-in di Lokasi" dan tunggu halaman kembali ke kartu adopsi. */
    protected function checkInFromBrowser(Browser $browser, HeritageSite $site, float $metersFromSite): void
    {
        $browser->visit('/sites/'.$site->id)
            ->waitFor('[data-testid="check-in-button"]');

        $this->fakeGpsNorthOfSite($browser, $metersFromSite);

        $browser->scrollIntoView('#adopsi')
            ->click('[data-testid="check-in-button"]')
            ->waitFor('[data-testid="adoption-status"], [data-testid="adoption-error"]', 10);
    }
}
