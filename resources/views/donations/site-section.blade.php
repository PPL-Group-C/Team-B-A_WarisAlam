{{-- PBI-45 (FR-33): donation total and use of the money, on the site detail page. Needs $site. --}}
@php
    $rupiah = fn ($amount) => 'Rp '.number_format((int) $amount, 0, ',', '.');
    $donated = $site->donations()->paid()->sum('amount');
    $uses = $site->transparencyReports()->latest()->latest('id')->get();
@endphp
<section id="donasi" aria-labelledby="donasi-title" class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-forest/10">
    <h2 id="donasi-title" class="flex items-center gap-2 text-sm font-semibold text-forest">
        <i data-lucide="hand-coins" class="h-4 w-4"></i>Donasi &amp; Transparansi Dana
    </h2>

    <dl class="mt-3 grid grid-cols-2 gap-2 text-center">
        <div class="rounded-lg bg-mint px-2 py-2">
            <dt class="text-xs">Terkumpul</dt>
            <dd class="font-bold text-forest" data-testid="donation-total">{{ $rupiah($donated) }}</dd>
        </div>
        <div class="rounded-lg bg-mint px-2 py-2">
            <dt class="text-xs">Sudah dipakai</dt>
            <dd class="font-bold text-forest">{{ $rupiah($uses->sum('amount_used')) }}</dd>
        </div>
    </dl>

    <a href="{{ route('donations.create', $site) }}"
       class="mt-3 flex w-full items-center justify-center gap-2 rounded-lg bg-forest px-4 py-2.5 text-sm font-semibold text-white hover:bg-forest-700">Donasi lewat QRIS</a>

    <h3 class="mt-4 text-sm font-semibold text-forest">Penggunaan dana</h3>
    @include('transparency.history', ['uses' => $uses])
</section>
