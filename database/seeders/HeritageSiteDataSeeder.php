<?php

namespace Database\Seeders;

use App\Models\HeritageSite;
use App\Models\SitePhoto;
use Illuminate\Database\Seeder;

/**
 * TR-14: real descriptions, history, facts and photos, plus 8 more sites. Safe to run more than once.
 *
 *   php artisan db:seed --class=HeritageSiteDataSeeder
 *
 * Run it after MapDemoSiteSeeder and SiteDetailDemoSeeder: those create the other 18 sites, and this
 * one replaces their placeholder pictures. Text that an admin already filled in is never overwritten.
 */
class HeritageSiteDataSeeder extends Seeder
{
    public function run(): void
    {
        foreach (require database_path('data/heritage_sites.php') as $data) {
            $site = HeritageSite::firstWhere('registration_id', $data['registration_id']);

            if (! $site && ! isset($data['name'])) {
                $this->command?->warn("{$data['registration_id']} belum ada, dilewati.");

                continue;
            }

            $site ??= HeritageSite::create([
                ...collect($data)->only('registration_id', 'name', 'type', 'category', 'province', 'city', 'latitude', 'longitude')->all(),
                'heritage_note' => $data['category'],
            ]);

            if (isset($data['history'])) {
                $texts = [
                    'description' => $data['description'],
                    'history' => implode("\n\n", $data['history']),
                    'facts' => collect($data['facts'])->map(fn ($value, $label) => compact('label', 'value'))->values()->all(),
                ];
                $site->update(array_filter($texts, fn ($key) => blank($site->$key), ARRAY_FILTER_USE_KEY));
            }

            // A query delete keeps the files, so SiteDetailDemoSeeder's folder stays as it is.
            SitePhoto::where('heritage_site_id', $site->id)->where('path', 'like', 'sites/demo/%')->delete();

            foreach ($data['photos'] as $order => [$path, $caption, $credit]) {
                $site->photos()->firstOrCreate(['path' => $path], ['caption' => $caption, 'credit' => $credit, 'sort_order' => $order]);
            }
        }
    }
}
