<?php

namespace App\Http\Controllers;

use App\Models\Donation;
use App\Models\HeritageSite;
use App\Services\MidtransService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/** PBI-43 (FR-31): donate to a site with QRIS from the Midtrans sandbox. */
class DonationController extends Controller
{
    public function __construct(private MidtransService $midtrans) {}

    public function create(HeritageSite $site): View
    {
        return view('donations.create', ['site' => $site, 'isReady' => $this->midtrans->isConfigured()]);
    }

    public function store(Request $request, HeritageSite $site): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'integer', 'min:1000', 'max:10000000']], [
            'amount.required' => 'Isi nominal donasi.',
            'amount.integer' => 'Nominal harus berupa angka tanpa titik atau koma.',
            'amount.min' => 'Donasi minimal Rp 1.000.',
            'amount.max' => 'Donasi maksimal Rp 10.000.000.',
        ]);

        $order = ['order_id' => 'WARISALAM-'.Str::ulid(), 'amount' => (int) $data['amount']];

        try {
            $order['qr_url'] = $this->midtrans->createQris($order['order_id'], $order['amount']);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['amount' => 'Kode QRIS gagal dibuat. Coba lagi beberapa saat lagi.']);
        }

        $donation = Donation::create([...$order, 'heritage_site_id' => $site->id, 'user_id' => $request->user()->id]);

        return redirect()->route('donations.show', $donation);
    }

    /** The QRIS page. Its script asks for JSON every few seconds until the payment is done. */
    public function show(Request $request, Donation $donation): View|JsonResponse
    {
        abort_unless($donation->user_id === $request->user()->id, 404);

        try {
            $this->midtrans->refresh($donation);
        } catch (Throwable $e) {
            report($e); // the page still shows the code, and the next check may work
        }

        return $request->expectsJson()
            ? response()->json(['status' => $donation->status])
            : view('donations.show', ['donation' => $donation->load('site')]);
    }

    /** Called by Midtrans itself, so without login; the signature is the proof. */
    public function notification(Request $request): JsonResponse
    {
        abort_unless($this->midtrans->hasValidSignature($request->all()), 403);

        if ($donation = Donation::firstWhere('order_id', $request->input('order_id'))) {
            $this->midtrans->apply($donation, $request->all());
        }

        return response()->json(['ok' => true]);
    }
}
