@php
    use App\Support\ReportPresenter;
    $status = $report->statusEnum();
@endphp

<article class="space-y-5 rounded-2xl border border-forest/10 bg-white p-4 shadow-sm sm:p-6" data-agency-report="{{ $report->id }}">

    {{-- ===== Ringkasan ===== --}}
    <div class="rounded-xl bg-mint p-4">
        <div class="flex flex-wrap items-center gap-2">
            <span class="rounded-full bg-forest px-2.5 py-0.5 text-xs font-semibold text-white">{{ ReportPresenter::code($report->id) }}</span>
            @if ($status)
                <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $status->badgeClasses() }}">
                    <i data-lucide="circle-dot" class="h-3 w-3"></i> Status: {{ $status->label() }}
                </span>
            @endif
        </div>
        <h2 class="mt-3 text-xl font-bold text-forest sm:text-2xl">{{ $report->site?->name ?? 'Situs tidak diketahui' }}</h2>
        <p class="mt-1 text-sm text-[#0f2a1d]/70">
            {{ collect([$report->site?->city, $report->forwarded_province])->filter()->join(', ') }}
        </p>
        <div class="mt-3 flex flex-wrap gap-2 text-xs">
            @if ($report->category)
                <span class="rounded-full bg-white px-2.5 py-1 font-medium text-forest">{{ $report->category->label() }}</span>
            @endif
            <span class="rounded-full px-2.5 py-1 font-semibold {{ ReportPresenter::severityBadge($report->severity) }}">{{ ReportPresenter::severityLabel($report->severity) }}</span>
        </div>

        <dl class="mt-4 grid gap-2 text-sm sm:grid-cols-2">
            @foreach ([
                ['Pelapor', $report->reporterNameFor($viewer)],
                ['Waktu Pengiriman', ($report->submitted_at?->translatedFormat('d M Y, H:i') ?? '-').' WIB'],
                ['Diteruskan', ($report->forwarded_at?->translatedFormat('d M Y, H:i') ?? '-').' WIB'],
                ['Koordinat Laporan', ReportPresenter::coordinate($report->latitude, $report->longitude)],
                ['Konfirmasi Warga', "{$report->confirm_count} konfirmasi, {$report->dispute_count} bantahan"],
                ['Disetujui oleh', $report->moderator?->name ?? '-'],
            ] as [$label, $value])
                <div class="grid grid-cols-[8.5rem_minmax(0,1fr)] gap-2 rounded-lg bg-white px-3 py-2">
                    <dt class="text-[#0f2a1d]/60">{{ $label }}</dt>
                    <dd class="font-semibold">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    </div>

    {{-- ===== Deskripsi & catatan moderator ===== --}}
    <section>
        <h3 class="mb-2 flex items-center gap-2 font-bold"><i data-lucide="file-text" class="h-5 w-5 text-forest"></i> Deskripsi dari Pelapor</h3>
        <p class="whitespace-pre-line rounded-xl border border-forest/10 p-4 text-sm leading-relaxed">{{ $report->description ?: 'Tanpa deskripsi.' }}</p>
    </section>

    @if ($report->moderator_note)
        <section class="rounded-xl border border-forest/15 bg-mint/60 p-4 text-sm" data-testid="moderator-note">
            <h3 class="flex items-center gap-2 font-bold text-forest"><i data-lucide="notebook-pen" class="h-4 w-4"></i> Catatan Moderator untuk Instansi</h3>
            <p class="mt-1 whitespace-pre-line">{{ $report->moderator_note }}</p>
        </section>
    @endif

    {{-- ===== Foto ===== --}}
    <section x-data="{ zoom: null }">
        <h3 class="mb-2 flex items-center gap-2 font-bold"><i data-lucide="images" class="h-5 w-5 text-forest"></i> Bukti Foto Lapangan ({{ $report->photos->count() }} Foto)</h3>
        @if ($report->photos->isEmpty())
            <p class="rounded-xl border border-dashed border-forest/20 p-6 text-center text-sm text-[#0f2a1d]/60">Laporan ini tidak memiliki foto.</p>
        @else
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($report->photos as $i => $photo)
                    @php $url = Storage::disk('public')->url($photo->path); @endphp
                    <button type="button" @click="zoom = @js($url)" class="group relative aspect-[4/3] overflow-hidden rounded-xl bg-mint">
                        <img src="{{ $url }}" alt="Foto #{{ $i + 1 }}" loading="lazy" class="h-full w-full object-cover transition group-hover:scale-105">
                        <span class="absolute bottom-3 left-3 rounded bg-forest px-2 py-0.5 text-[11px] font-semibold text-white">Foto #{{ $i + 1 }}</span>
                    </button>
                @endforeach
            </div>
            <div x-cloak x-show="zoom" x-transition.opacity @click="zoom = null" @keydown.escape.window="zoom = null"
                 class="fixed inset-0 z-50 grid place-items-center bg-black/80 p-4" role="dialog" aria-label="Foto diperbesar">
                <img :src="zoom" alt="" class="max-h-[90vh] max-w-full rounded-lg object-contain">
                <button type="button" class="absolute right-4 top-4 rounded-full bg-white px-3 py-1 text-sm font-semibold text-forest">Tutup</button>
            </div>
        @endif
    </section>

    {{-- ===== Form tindak lanjut instansi (PBI-27) ===== --}}
    @include('agency.partials.status-update')

    {{-- ===== Riwayat status ===== --}}
    @if ($report->statusHistories->isNotEmpty())
        <section x-data="{ zoom: null }">
            <h3 class="mb-2 flex items-center gap-2 font-bold"><i data-lucide="history" class="h-5 w-5 text-forest"></i> Riwayat Status</h3>
            <ol class="space-y-3 border-l-2 border-mint-200 pl-4 text-sm">
                @foreach ($report->statusHistories as $history)
                    <li>
                        <span class="font-semibold">{{ $history->from_status?->label() ?? '-' }} → {{ $history->to_status->label() }}</span>
                        <span class="text-xs text-[#0f2a1d]/60">• {{ $history->changedBy?->name ?? 'Sistem' }} • {{ $history->created_at->translatedFormat('d M Y, H:i') }}</span>
                        @if ($history->note)
                            <p class="mt-0.5 whitespace-pre-line text-xs text-[#0f2a1d]/80">{{ $history->note }}</p>
                        @endif
                        @if ($history->photos->isNotEmpty())
                            <div class="mt-2 grid max-w-md grid-cols-2 gap-2 sm:grid-cols-3" data-testid="history-photos">
                                @foreach ($history->photos as $j => $evidence)
                                    @php $evidenceUrl = Storage::disk('public')->url($evidence->path); @endphp
                                    <button type="button" @click="zoom = @js($evidenceUrl)"
                                            class="group relative aspect-[4/3] overflow-hidden rounded-lg bg-mint"
                                            title="{{ $evidence->original_name }}">
                                        <img src="{{ $evidenceUrl }}" alt="Bukti #{{ $j + 1 }}" loading="lazy"
                                             class="h-full w-full object-cover transition group-hover:scale-105">
                                        <span class="absolute bottom-1.5 left-1.5 rounded bg-forest px-1.5 py-0.5 text-[10px] font-semibold text-white">Bukti #{{ $j + 1 }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </li>
                @endforeach
            </ol>

            <div x-cloak x-show="zoom" x-transition.opacity @click="zoom = null" @keydown.escape.window="zoom = null"
                 class="fixed inset-0 z-50 grid place-items-center bg-black/80 p-4" role="dialog" aria-label="Bukti diperbesar"
                 data-testid="history-photo-zoom">
                <img :src="zoom" alt="" class="max-h-[90vh] max-w-full rounded-lg object-contain">
                <button type="button" class="absolute right-4 top-4 rounded-full bg-white px-3 py-1 text-sm font-semibold text-forest">Tutup</button>
            </div>
        </section>
    @endif
</article>
