<?php

namespace App\Http\Controllers;

use App\Models\HeritageSite;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** PBI-44 (FR-32): admins and agency officers explain how the donations were used. */
class TransparencyReportController extends Controller
{
    public function index(Request $request): View
    {
        return view('transparency.index', ['sites' => $this->sites($request->user())->orderBy('name')->paginate(20)]);
    }

    public function show(Request $request, int $site): View
    {
        return view('transparency.show', ['site' => $this->findSite($request->user(), $site)]);
    }

    public function store(Request $request, int $site): RedirectResponse
    {
        $site = $this->findSite($request->user(), $site);
        $left = $site->paid_total - $site->used_total;

        $data = $request->validate([
            'amount_used' => ['required', 'integer', 'min:1', 'max:'.$left],
            'description' => ['required', 'string', 'min:10', 'max:1000'],
            // shortcut: 2 MB is PHP's default upload_max_filesize, raise both together for bigger files.
            'evidence' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
        ], [
            'amount_used.required' => 'Isi dana yang dipakai.',
            'amount_used.integer' => 'Dana harus berupa angka tanpa titik atau koma.',
            'amount_used.min' => 'Dana yang dipakai minimal Rp 1.',
            'amount_used.max' => 'Dana yang dipakai melebihi sisa donasi (Rp '.number_format($left, 0, ',', '.').').',
            'description.*' => 'Jelaskan penggunaan dana, 10 sampai 1.000 karakter.',
            'evidence.required' => 'Unggah bukti berupa foto atau dokumen.',
            'evidence.*' => 'Bukti harus berupa JPG, PNG, atau PDF, maksimal 2 MB.',
        ]);

        $site->transparencyReports()->create([
            'user_id' => $request->user()->id,
            'amount_used' => $data['amount_used'],
            'description' => $data['description'],
            'evidence_path' => $request->file('evidence')->store('transparency', 'public'),
        ]);

        return redirect()->route('transparency.show', $site)->with('status', 'Laporan penggunaan dana tersimpan dan tampil di halaman situs.');
    }

    private function findSite(User $user, int $id): HeritageSite
    {
        abort_unless($user->isAdmin() || $user->provinces()->where('province', HeritageSite::findOrFail($id)->province)->exists(), 403);

        return $this->sites($user)->findOrFail($id);
    }

    /** Sites that received donations; an officer only gets the ones in their own provinces. */
    private function sites(User $user): Builder
    {
        return HeritageSite::query()
            ->whereHas('donations', fn (Builder $q) => $q->paid())
            ->when(! $user->isAdmin(), fn (Builder $q) => $q->whereIn('province', $user->provinces()->pluck('province')))
            ->withSum(['donations as paid_total' => fn (Builder $q) => $q->paid()], 'amount')
            ->withSum('transparencyReports as used_total', 'amount_used');
    }
}
