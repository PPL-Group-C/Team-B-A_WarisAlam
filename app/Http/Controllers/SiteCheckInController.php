<?php

namespace App\Http\Controllers;

use App\Models\HeritageSite;
use App\Models\SiteCheckIn;
use App\Services\SiteGuardianService;
use App\Support\Geo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * PBI-38 (Raihan): check-in GPS di situs yang diadopsi. Posisi diambil
 * browser (Geolocation API); server menghitung jarak ke titik situs dan
 * hanya mencatat check-in yang berada dalam radius situs.
 */
class SiteCheckInController extends Controller
{
    public function store(Request $request, HeritageSite $site, SiteGuardianService $guardian): RedirectResponse
    {
        $data = $request->validateWithBag('adoption', [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
        ], [
            'latitude.required' => 'Lokasi GPS belum terbaca. Izinkan akses lokasi lalu coba lagi.',
            'longitude.required' => 'Lokasi GPS belum terbaca. Izinkan akses lokasi lalu coba lagi.',
        ]);

        $user = $request->user();
        $back = redirect()->to(route('sites.show', $site).'#adopsi');

        if (! $site->isAdoptedBy($user)) {
            return $back->withErrors(['site' => 'Adopsi situs ini terlebih dahulu untuk bisa check-in.'], 'adoption');
        }

        if ($site->hasCheckInTodayBy($user)) {
            return $back->withErrors(['location' => 'Kamu sudah check-in di situs ini hari ini. Coba lagi besok.'], 'adoption');
        }

        $distance = Geo::distanceMeters(
            (float) $data['latitude'], (float) $data['longitude'],
            (float) $site->latitude, (float) $site->longitude,
        );
        $radius = $site->checkinRadius();

        if ($distance > $radius) {
            return $back->withErrors(['location' => sprintf(
                'Check-in gagal: kamu berada %s dari titik situs. Check-in hanya sah dalam radius %s.',
                Geo::formatDistance($distance),
                Geo::formatDistance($radius),
            )], 'adoption');
        }

        SiteCheckIn::create([
            'heritage_site_id' => $site->id,
            'user_id' => $user->id,
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'accuracy_m' => isset($data['accuracy']) ? (int) round((float) $data['accuracy']) : null,
            'distance_m' => (int) round($distance),
        ]);

        // PBI-39: check-in bisa membuat warga memenuhi syarat Site Guardian.
        $badge = $guardian->evaluate($user, $site);

        return $back
            ->with('adoption_status', sprintf('Check-in berhasil! Kamu berada %s dari titik situs.', Geo::formatDistance($distance)))
            ->with('badge_awarded', $badge ? "Selamat! Kamu meraih badge Site Guardian untuk {$site->name}." : null);
    }
}
