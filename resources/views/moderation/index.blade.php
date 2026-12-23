@extends('moderation.layout')

@section('title', 'Dasbor Moderasi')

@section('content')
@php
    use App\Support\ReportPresenter;
@endphp

{{-- ===== Header mint + statistik ===== --}}
{{-- Figma: banner mint selebar kontainer 1280px (bukan selebar layar), padding 32/24. --}}
<section class="mx-auto max-w-7xl">
    <div class="px-4 pt-6 sm:px-6 sm:pt-8">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="wa-title">Dasbor Moderasi Laporan Kerusakan</h1>
                <p class="wa-lead">Pilih laporan dari antrean, periksa buktinya, lalu setujui atau tolak.</p>
            </div>
            <a href="{{ route('moderation.confirmations') }}" data-testid="confirmation-report-link" class="wa-btn wa-btn--outline">Lihat Suara Warga</a>
        </div>

        <div class="mt-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach ([
                ['Menunggu Verifikasi', $stats['pending'], $stats['emergency'] > 0 ? "{$stats['emergency']} darurat" : 'laporan'],
                ['Terverifikasi Hari Ini', $stats['verified_today'], 'laporan'],
                ['Laporan Duplikat', $stats['duplicates'] ?? '—', $stats['duplicates'] !== null ? 'laporan' : null],
                ['Rata-rata Waktu Tanggapan', $stats['avg_response_hours'] !== null ? number_format($stats['avg_response_hours'], 1, ',', '.') : '—', 'jam'],
            ] as [$label, $value, $suffix])
                <div class="rounded-2xl border border-line bg-white p-4" data-stat="{{ \Illuminate\Support\Str::slug($label) }}">
                    <p class="wa-meta">{{ $label }}</p>
                    <p class="mt-1 text-2xl font-bold">{{ $value }} <span class="text-sm font-normal {{ $loop->first && $stats['emergency'] > 0 ? 'font-semibold text-danger' : 'text-ink-muted' }}">{{ $suffix }}</span></p>
                </div>
            @endforeach
        </div>
        <p class="wa-meta mt-3" data-testid="duplicate-engine">Deteksi Duplikat Otomatis Aktif (Radius {{ config('moderation.duplicate_radius_m') }} m)</p>

        {{-- ===== Bar filter ===== --}}
        <form method="GET" action="{{ route('moderation.index') }}"
              class="mt-5 grid gap-2 rounded-2xl border border-line bg-white p-3 sm:grid-cols-2 lg:grid-cols-[repeat(4,minmax(0,1fr))_auto]">
            <label class="relative col-span-full block">
                <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-forest/60"></i>
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}"
                       placeholder="Cari nomor laporan atau nama situs (contoh: Prambanan)"
                       class="wa-field !pl-9">
            </label>
            <select name="status" aria-label="Status" class="wa-field">
                @foreach ($statusOptions as $status)
                    <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                @endforeach
                <option value="all" @selected($filters['status'] === 'all')>Semua status</option>
            </select>
            <select name="category" aria-label="Kategori" class="wa-field">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->value }}" @selected(($filters['category'] ?? null) === $category->value)>{{ $category->label() }}</option>
                @endforeach
            </select>
            <select name="severity" aria-label="Tingkat kerusakan" class="wa-field">
                <option value="">Semua tingkat kerusakan</option>
                @foreach (range(1, 5) as $level)
                    <option value="{{ $level }}" @selected((int) ($filters['severity'] ?? 0) === $level)>{{ ReportPresenter::severityLabel($level) }}</option>
                @endforeach
            </select>
            <select name="sort" aria-label="Urutkan" class="wa-field">
                @foreach ($sorts as $value => $label)
                    <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <div class="flex gap-2">
                <button class="wa-btn flex-1">Terapkan</button>
                <a href="{{ route('moderation.index') }}" class="wa-btn wa-btn--outline whitespace-nowrap" title="Atur ulang filter">Atur Ulang</a>
            </div>
        </form>
    </div>
</section>

<main class="mx-auto max-w-7xl px-4 py-6 sm:px-6">
    @foreach (['success' => 'bg-emerald-50 text-emerald-800 border-emerald-200', 'error' => 'bg-red-50 text-red-700 border-red-200'] as $key => $classes)
        @if (session($key))
            <div class="mb-4 rounded-lg border px-4 py-3 text-sm {{ $classes }}" role="status" data-flash="{{ $key }}">{{ session($key) }}</div>
        @endif
    @endforeach
    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
            Tindakan belum tersimpan: {{ $errors->first() }}
        </div>
    @endif

    <div class="grid gap-6 grid-cols-[minmax(0,1fr)] lg:grid-cols-[23rem_minmax(0,1fr)]">
        {{-- ===== Kolom kiri: antrean ===== --}}
        <section aria-labelledby="queue-title">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 id="queue-title" class="flex items-center gap-2 font-bold">
                    Antrean Laporan Lapangan
                    <span class="rounded-full bg-jade px-2 py-0.5 text-xs font-semibold text-jade-ink" data-testid="queue-total">{{ $queue->total() }}{{ $filters['status'] === 'pending' ? ' Baru' : '' }}</span>
                </h2>
                <span class="text-xs text-ink-muted" @if ($filters['sort'] === 'priority') title="{{ \App\Support\ReportPriority::explanation() }}" @endif>Urutan: {{ $sorts[$filters['sort']] }}</span>
            </div>

            <div class="space-y-3">
                @forelse ($queue as $report)
                    @include('moderation.partials.queue-card', ['report' => $report, 'active' => $selected?->id === $report->id])
                @empty
                    <div class="rounded-xl border border-dashed border-forest/20 bg-white p-8 text-center text-sm text-ink-muted">
                        <i data-lucide="inbox" class="mx-auto mb-2 h-8 w-8 text-forest/40"></i>
                        Tidak ada laporan yang cocok dengan filter ini.
                    </div>
                @endforelse
            </div>

            <div class="mt-4">{{ $queue->onEachSide(1)->links() }}</div>
        </section>

        {{-- ===== Kolom kanan: detail ===== --}}
        <section id="detail" aria-label="Detail laporan" class="scroll-mt-20">
            @if ($selected)
                @include('moderation.partials.detail')
            @else
                <div class="rounded-2xl border border-forest/10 bg-white p-10 text-center text-sm text-ink-muted shadow-sm">
                    Pilih laporan dari antrean untuk melihat detailnya.
                </div>
            @endif
            {{-- ===== Riwayat tindakan moderasi (Figma: di kolom kanan, di bawah panel detail) ===== --}}
            <section class="wa-card mt-6" aria-labelledby="log-title">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 id="log-title" class="flex items-center gap-1.5 font-bold text-ink"><i data-lucide="history" class="h-[18px] w-[18px] text-forest"></i> Riwayat Tindakan Moderasi Terbaru</h2>
                    <a href="{{ route('moderation.index', ['status' => 'all']) }}" class="text-xs font-bold text-forest hover:underline">Lihat Semua Laporan</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[32rem] text-left text-sm">
                        <thead class="border-b border-line text-xs text-ink-muted">
                            <tr>
                                <th class="px-2.5 py-4 font-bold">Waktu</th>
                                <th class="px-2.5 py-4 font-bold">Nomor Laporan</th>
                                <th class="px-2.5 py-4 font-bold">Nama Situs</th>
                                <th class="px-2.5 py-4 font-bold">Keputusan</th>
                                <th class="px-2.5 py-4 font-bold">Moderator</th>
                                <th class="px-2.5 py-4 font-bold">Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-mint-100">
                            @forelse ($recentActions as $action)
                                <tr data-log-row="{{ $action->id }}">
                                    <td class="whitespace-nowrap px-2.5 py-2.5 text-xs text-ink-muted" title="{{ $action->created_at->translatedFormat('d M Y, H:i') }}">
                                        {{ $action->created_at->isToday() ? $action->created_at->format('H:i').' WIB' : $action->created_at->translatedFormat('d M, H:i') }}
                                    </td>
                                    <td class="px-2.5 py-2.5">
                                        <a href="{{ route('moderation.index', ['status' => 'all', 'report' => $action->report_id]) }}" class="text-xs font-bold hover:underline {{ match ($action->to_status) { \App\Enums\ReportStatus::Rejected => 'text-danger', \App\Enums\ReportStatus::Pending => 'text-ink', default => 'text-forest' } }}">
                                            {{ ReportPresenter::code($action->report_id) }}
                                        </a>
                                    </td>
                                    <td class="px-2.5 py-2.5 text-xs font-medium text-ink">{{ $action->report?->site?->name ?? '-' }}</td>
                                    <td class="px-2.5 py-2.5">
                                        @if ($action->to_status === \App\Enums\ReportStatus::Rejected && str_starts_with((string) $action->note, 'Duplikat dari'))
                                            <span class="inline-block rounded-2xl bg-leaf px-2 py-0.5 text-xs font-bold leading-4 text-sage">Ditandai Duplikat</span>
                                        @else
                                            <span class="inline-block rounded-2xl px-2 py-0.5 text-xs font-bold leading-4 {{ $action->to_status->badgeClasses() }}">{{ $action->to_status->label() }}</span>
                                        @endif
                                    </td>
                                    <td class="px-2.5 py-2.5 text-xs text-ink">{{ $action->changedBy?->name ?? 'Sistem' }}</td>
                                    <td class="max-w-[9rem] truncate px-2.5 py-2.5 text-xs text-ink-muted" title="{{ $action->note }}">{{ $action->note ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-3 py-6 text-center text-sm text-ink-muted">Belum ada tindakan moderasi.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </section>
    </div>

</main>
@endsection

@include('moderation.partials.open-detail')
