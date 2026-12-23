@extends('layouts.app')

@section('title', 'Donasi untuk '.$site->name.' — WarisAlam')

@section('content')
<div class="mx-auto max-w-lg space-y-5">
    <a href="{{ route('sites.show', $site) }}" class="text-sm font-semibold text-forest hover:underline">Kembali ke situs</a>
    <div>
        <h1 class="wa-title">Donasi untuk {{ $site->name }}</h1>
        <p class="mt-1 text-sm">Ini simulasi pembayaran (Midtrans Sandbox). Tidak ada uang sungguhan yang ditarik.</p>
    </div>

    @if ($isReady)
        <form method="POST" action="{{ route('donations.store', $site) }}" x-data="{ amount: @js(old('amount', '')) }" class="space-y-4 wa-card">
            @csrf
            <div class="grid grid-cols-3 gap-2">
                @foreach ([10000, 25000, 50000] as $choice)
                    <button type="button" @click="amount = {{ $choice }}"
                            class="wa-btn wa-btn--outline !px-2">Rp {{ number_format($choice, 0, ',', '.') }}</button>
                @endforeach
            </div>
            <div>
                <label for="amount" class="block text-sm font-semibold">Nominal (Rp)</label>
                <input id="amount" name="amount" type="number" inputmode="numeric" min="1000" max="10000000" step="1" required x-model="amount"
                       @error('amount') aria-invalid="true" aria-describedby="amount-error" @enderror
                       class="mt-1 wa-field">
                <p class="wa-meta mt-1">Minimal Rp 1.000, maksimal Rp 10.000.000.</p>
                @error('amount') <p id="amount-error" class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="w-full wa-btn">Buat Kode QRIS</button>
        </form>
    @else
        <p class="wa-card text-sm" role="status">Donasi belum bisa dipakai karena pembayaran belum diaktifkan. Silakan coba lagi nanti.</p>
    @endif
</div>
@endsection
