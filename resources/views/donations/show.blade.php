@extends('layouts.app')

@section('title', 'Pembayaran Donasi — WarisAlam')

@section('content')
<div class="mx-auto max-w-lg space-y-5 text-center">
    <h1 class="wa-title">
        {{ ['paid' => 'Terima kasih, donasi diterima', 'failed' => 'Pembayaran gagal'][$donation->status] ?? 'Pindai kode QRIS' }}
    </h1>
    <p class="text-sm">Rp {{ number_format($donation->amount, 0, ',', '.') }} untuk {{ $donation->site->name }}</p>

    @if ($donation->status === 'pending')
        <img src="{{ $donation->qr_url }}" alt="Kode QRIS untuk donasi ini" class="mx-auto h-72 w-72 rounded-2xl bg-white object-contain p-3 ring-1 ring-forest/10">
        <p class="text-sm" role="status">Menunggu pembayaran. Halaman ini berubah sendiri setelah pembayaran masuk.</p>
        <div class="wa-card text-left text-sm">
            <p class="font-semibold text-forest">Mode simulasi</p>
            <p class="mt-1">Jangan pindai dengan dompet digital asli. Salin alamat gambar ini, lalu bayar di
                <a href="https://simulator.sandbox.midtrans.com/" target="_blank" rel="noopener" class="font-semibold text-forest underline">simulator Midtrans</a> bagian QRIS.</p>
            <input readonly value="{{ $donation->qr_url }}" aria-label="Alamat gambar QRIS" onfocus="this.select()" class="mt-2 wa-field">
        </div>
        <script>
            setInterval(async () => {
                const answer = await fetch(location.href, { headers: { Accept: 'application/json' } }).catch(() => null);
                if (answer?.ok && (await answer.json()).status !== 'pending') location.reload();
            }, 5000);
        </script>
    @elseif ($donation->status === 'paid')
        <p class="text-sm">Donasi Anda sudah masuk ke total dana situs ini.</p>
    @else
        <p class="text-sm">Pembayaran ditolak atau kodenya kedaluwarsa. Donasi ini tidak dicatat.</p>
        <a href="{{ route('donations.create', $donation->site) }}" class="wa-btn">Coba Lagi</a>
    @endif

    <p><a href="{{ route('sites.show', $donation->site) }}#donasi" class="text-sm font-semibold text-forest underline">Kembali ke halaman situs</a></p>
</div>
@endsection
