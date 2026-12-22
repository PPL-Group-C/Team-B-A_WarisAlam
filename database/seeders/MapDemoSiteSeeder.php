<?php

namespace Database\Seeders;

use App\Enums\DamageCategory;
use App\Enums\ReportStatus;
use App\Models\DamageReport;
use App\Models\HeritageSite;
use App\Models\User;
use App\Services\ThreatScoreService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Demo sites for the public map (PBI-10–12). Safe to run more than once.
 *
 *   php artisan db:seed --class=MapDemoSiteSeeder
 *
 * Sites are matched by registration_id, so sites created by SiteDetailDemoSeeder
 * or ModerationDemoSeeder keep their name and are not duplicated.
 * Each site gets verified reports that add up to its demo score, so the hourly
 * run (PBI-33) keeps the map colors. Scores fade as the reports get older: run
 * this seeder again to make them fresh.
 */
class MapDemoSiteSeeder extends Seeder
{
    private const REPORTER = 'peta.demo@warisalam.test';

    public function run(ThreatScoreService $scores): void
    {
        $reporter = User::firstOrCreate(
            ['email' => self::REPORTER],
            ['name' => 'Warga Demo Peta', 'password' => Str::random(40)], // nobody logs in with this account
        );
        DamageReport::where('user_id', $reporter->id)->delete();

        foreach (require database_path('data/demo_sites.php') as $data) {
            $site = HeritageSite::firstOrCreate(
                ['registration_id' => $data['registration_id']],
                [
                    'name' => $data['name'],
                    'heritage_note' => $data['category'],
                    'latitude' => $data['lat'],
                    'longitude' => $data['lng'],
                ],
            );

            $site->fill([
                'type' => $data['type'],
                'category' => $data['category'],
                'province' => $data['province'],
                'city' => $data['city'],
            ])->save();

            $this->createReports($site, $reporter, $data['threat_score']);
        }

        $scores->recalculateAll();
    }

    /** Fresh severity 5 reports, then one older report for the rest of the score. */
    private function createReports(HeritageSite $site, User $reporter, float $score): void
    {
        for ($left = $score; $left > 0.01; $left -= 5) {
            $severity = min(5, (int) ceil($left));
            $ageInDays = ThreatScoreService::HALF_LIFE_DAYS * log($severity / min(5, $left), 2);
            $submittedAt = now()->subSeconds((int) round($ageInDays * 86400));

            DamageReport::create([
                'user_id' => $reporter->id,
                'heritage_site_id' => $site->id,
                'status' => ReportStatus::Verified->value,
                'category' => $site->type === 'natural' ? DamageCategory::FloraFauna : DamageCategory::PhysicalDamage,
                'severity' => $severity,
                'latitude' => $site->latitude,
                'longitude' => $site->longitude,
                'description' => 'Laporan contoh untuk data demo peta.',
                'declaration_accepted_at' => $submittedAt,
                'submitted_at' => $submittedAt,
            ]);
        }
    }
}
