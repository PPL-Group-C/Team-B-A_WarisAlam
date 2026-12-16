{{-- PBI-25: status penerusan laporan ke instansi sesuai provinsi situs. --}}
@if ($report->forwarded_at)
    <section class="rounded-xl border border-forest/15 bg-mint/60 p-4 text-sm" data-testid="forwarding-info">
        <h3 class="flex items-center gap-2 font-bold text-forest"><i data-lucide="send" class="h-4 w-4"></i> Diteruskan ke Instansi</h3>
        <p class="mt-1">
            Instansi Provinsi <strong>{{ $report->forwarded_province }}</strong>
            pada {{ $report->forwarded_at->translatedFormat('d M Y, H:i') }} WIB.
        </p>
    </section>
@elseif ($forwarding)
    <section class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm" data-testid="forwarding-pending">
        <h3 class="flex items-center gap-2 font-bold text-amber-800"><i data-lucide="clock-alert" class="h-4 w-4"></i> Belum Diteruskan ke Instansi</h3>
        <p class="mt-1 text-amber-900">{{ $forwarding['outcome']->message($forwarding['province']) }}</p>
        @if ($forwarding['outcome']->isForwarded())
            <p class="mt-1 text-xs text-amber-900">Petugas instansi untuk provinsi ini sudah tersedia.</p>
        @else
            <p class="mt-1 text-xs text-amber-900/80">Laporan akan diteruskan setelah admin menugaskan petugas instansi untuk provinsi situs ini.</p>
        @endif
        <form method="POST" action="{{ route('moderation.forward', $report) }}" class="mt-3">
            @csrf
            <input type="hidden" name="return_query" value="{{ $returnQuery }}">
            <button type="submit" data-action="forward"
                    class="inline-flex items-center gap-2 rounded-lg bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest-700">
                <i data-lucide="send" class="h-4 w-4"></i> Teruskan ke Instansi
            </button>
        </form>
    </section>
@endif
