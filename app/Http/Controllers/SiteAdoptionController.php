<?php

namespace App\Http\Controllers;

use App\Models\HeritageSite;
use App\Models\SiteAdoption;
use App\Models\SiteBadge;
use App\Models\SiteCheckIn;
use App\Services\SiteGuardianService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * PBI-37 (Raihan): warga mengadopsi dan berhenti mengadopsi situs, lalu
 * mengikuti situs adopsinya di halaman "Adopsi & Check-in Saya".
 */
class SiteAdoptionController extends Controller
{
    public function index(Request $request, SiteGuardianService $guardian): View
    {
        $user = $request->user();

        $adoptions = SiteAdoption::with('site')
            ->where('user_id', $user->id)
            ->latest()
            ->latest('id')
            ->get()
            ->filter(fn (SiteAdoption $adoption) => $adoption->site !== null)
            ->values();

        $checkIns = SiteCheckIn::where('user_id', $user->id)
            ->toBase()
            ->selectRaw('heritage_site_id, count(*) as total, max(created_at) as last_at')
            ->groupBy('heritage_site_id')
            ->get()
            ->keyBy('heritage_site_id');

        $badges = SiteBadge::with('site')
            ->where('user_id', $user->id)
            ->where('type', SiteBadge::GUARDIAN)
            ->latest('awarded_at')
            ->get();

        return view('adoptions.index', [
            'adoptions' => $adoptions,
            'checkIns' => $checkIns,
            'badges' => $badges,
            'progress' => $adoptions->mapWithKeys(fn (SiteAdoption $adoption) => [
                $adoption->heritage_site_id => $guardian->progress($user, $adoption->site),
            ]),
            'totalCheckIns' => (int) $checkIns->sum('total'),
        ]);
    }

    public function store(Request $request, HeritageSite $site): RedirectResponse
    {
        $adoption = SiteAdoption::createOrFirst([
            'heritage_site_id' => $site->id,
            'user_id' => $request->user()->id,
        ]);

        $message = $adoption->wasRecentlyCreated
            ? "Kamu sekarang mengadopsi {$site->name}. Check-in saat berkunjung untuk mencatat kunjunganmu."
            : "Kamu sudah mengadopsi {$site->name}.";

        return redirect()->to(route('sites.show', $site).'#adopsi')
            ->with('adoption_status', $message);
    }

    public function destroy(Request $request, HeritageSite $site): RedirectResponse
    {
        $deleted = SiteAdoption::where('heritage_site_id', $site->id)
            ->where('user_id', $request->user()->id)
            ->delete();

        $message = $deleted
            ? "Kamu berhenti mengadopsi {$site->name}. Riwayat check-in dan badge-mu tetap tersimpan."
            : "Kamu belum mengadopsi {$site->name}.";

        // Dari detail situs kembali ke kartu adopsi; dari "Adopsi Saya" kembali ke daftar.
        $target = $request->input('redirect') === 'site'
            ? redirect()->to(route('sites.show', $site).'#adopsi')
            : back(fallback: route('adoptions.index'));

        return $target->with('adoption_status', $message);
    }
}
