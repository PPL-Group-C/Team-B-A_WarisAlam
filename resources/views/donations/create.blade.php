@extends('layouts.app')

@section('title', 'Donasi untuk '.$site->name.' — WarisAlam')

@section('content')
<div class="mx-auto max-w-lg space-y-5">
    <a href="{{ route('sites.show', $site) }}" class="text-sm font-semibold text-forest hover:underline">&larr; Kembali ke situs</a>
    <div>
        <h1 class="text-2xl font-bold text-forest">Donasi untuk {{ $site->name }}</h1>
        <p class="mt-1 text-sm">Ini simulasi pembayaran (Midtrans Sandbox). Tidak ada uang sungguhan yang ditarik.</p>
    </div>

    @if ($isReady)
        <form method="POST" action="{{ route('donations.store', $site) }}" x-data="{ amount: @js(old('amount', '')) }" class="space-y-4 rounded-2xl bg-mint p-6">
            @csrf
            <div class="grid grid-cols-3 gap-2">
                @foreach ([10000, 25000, 50000] as $choice)
                    <button type="button" @click="amount = {{ $choice }}"
                            class="rounded-lg bg-white px-2 py-2.5 text-sm font-semibold text-forest ring-1 ring-forest/20 hover:ring-forest">Rp {{ number_format($choice, 0, ',', '.') }}</button>
                @endforeach
            </div>
            <div>
                <label for="amount" class="block text-sm font-semibold">Nominal (Rp)</label>
                <input id="amount" name="amount" type="number" inputmode="numeric" min="1000" max="10000000" step="1" required x-model="amount"
                       @error('amount') aria-invalid="true" aria-describedby="amount-error" @enderror
                       class="mt-1 w-full rounded-xl bg-white p-3 outline-none focus:ring-2 focus:ring-forest">
                <p class="mt-1 text-xs">Minimal Rp 1.000, maksimal Rp 10.000.000.</p>
                @error('amount') <p id="amount-error" class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="w-full rounded-lg bg-forest px-5 py-3 text-sm font-semibold text-white hover:bg-forest-700">Buat Kode QRIS</button>
        </form>
    @else
        <p class="rounded-2xl bg-mint p-6 text-sm" role="status">Donasi belum bisa dipakai karena pembayaran belum diaktifkan. Silakan coba lagi nanti.</p>
    @endif
</div>
@endsection
