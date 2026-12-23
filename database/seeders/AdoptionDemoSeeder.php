<?php

namespace Database\Seeders;

use App\Models\HeritageSite;
use App\Models\SiteAdoption;
use App\Models\SiteBadge;
use App\Models\SiteCheckIn;
use App\Models\User;
use App\Services\SiteGuardianService;
use Illuminate\Database\Seeder;

/**
 * Data demo adopsi, check-in dan Site Guardian (Raihan, PBI-37..39).
 *
 * Jalankan setelah ModerationDemoSeeder, SiteDetailDemoSeeder dan MapDemoSiteSeeder:
 *   php artisan db:seed --class=AdoptionDemoSeeder
 *
 * Akun demo (password: password), bisa masuk lewat /admin/login:
 *   rian@warisalam.test — mengadopsi Borobudur (Site Guardian) dan Prambanan
 *   siti@warisalam.test — mengadopsi Borobudur, 1 check-in
 */
class AdoptionDemoSeeder extends Seeder
{
    public function run(SiteGuardianService $guardian): void
    {
        // Taman nasional sangat luas: radius check-in 5 km dari titik situs.
        HeritageSite::where('type', 'natural')
            ->whereNull('checkin_radius_m')
            ->update(['checkin_radius_m' => 5000]);

        $borobudur = HeritageSite::where('registration_id', 'CB-JTG-MAGELANG-1991-001')->first();
        $prambanan = HeritageSite::where('registration_id', 'CB-DIY-SLEMAN-1991-001')->first();
        $rian = User::where('email', 'rian@warisalam.test')->first();
        $siti = User::where('email', 'siti@warisalam.test')->first();

        if (! $borobudur || ! $prambanan || ! $rian || ! $siti) {
            $this->command?->warn('Jalankan ModerationDemoSeeder terlebih dahulu.');

            return;
        }

        foreach ([SiteAdoption::class, SiteCheckIn::class, SiteBadge::class] as $model) {
            $model::whereIn('user_id', [$rian->id, $siti->id])->delete();
        }

        $this->adopt($rian, $borobudur, daysAgo: 20, visits: [9, 7, 5, 3, 1]);
        $this->adopt($rian, $prambanan, daysAgo: 12, visits: [6, 2]);
        $this->adopt($siti, $borobudur, daysAgo: 4, visits: [2]);

        $awarded = $guardian->syncAll();
        $this->command?->info("Demo adopsi siap ({$awarded} badge Site Guardian).");
    }

    /** @param  list<int>  $visits  check-in sekian hari yang lalu */
    private function adopt(User $user, HeritageSite $site, int $daysAgo, array $visits): void
    {
        SiteAdoption::create([
            'heritage_site_id' => $site->id,
            'user_id' => $user->id,
            'created_at' => now()->subDays($daysAgo),
            'updated_at' => now()->subDays($daysAgo),
        ]);

        foreach ($visits as $i => $day) {
            $meters = 40 + $i * 35; // sedikit bergeser dari titik situs
            $at = now()->subDays($day)->setTime(2 + $i, 15); // pagi hari WIB

            SiteCheckIn::create([
                'heritage_site_id' => $site->id,
                'user_id' => $user->id,
                'latitude' => (float) $site->latitude + $meters / 111_195,
                'longitude' => (float) $site->longitude,
                'accuracy_m' => 10 + $i * 3,
                'distance_m' => $meters,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }
    }
}
