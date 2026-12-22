@extends('moderation.layout')

@section('title', 'Laporan Konfirmasi')
@section('search-action', route('moderation.confirmations'))

@section('content')
@php
    use App\Support\ReportPresenter;
@endphp

<section class="mx-auto max-w-7xl bg-mint shadow-sm">
    <div class="px-4 py-6 sm:px-8">
        <nav class="flex flex-wrap items-center gap-2 text-sm">
            <a href="{{ route('moderation.index') }}" class="inline-flex items-center gap-1 rounded-full bg-jade/60 px-3 py-1 font-bold text-forest hover:underline">
                <i data-lucide="shield-check" class="h-4 w-4"></i> Moderasi Laporan
            </a>
            <i data-lucide="chevron-right" class="h-4 w-4 text-forest/50"></i>
            <span class="font-semibold">Laporan Konfirmasi Warga</span>
        </nav>

        <div class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold leading-tight text-forest">Laporan Konfirmasi Warga</h1>
                <p class="mt-1 max-w-[672px] text-sm text-ink-soft">
                    Bandingkan jumlah konfirmasi dan bantahan warga pada setiap laporan sebelum mengambil keputusan.
                </p>
            </div>

            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach ([
                    ['voted', 'Laporan Ditanggapi', $stats['voted']],
                    ['confirms', 'Total Konfirmasi', $stats['confirms']],
                    ['disputes', 'Total Bantahan', $stats['disputes']],
                    ['disputed', 'Bantahan Lebih Banyak', $stats['disputed']],
                ] as [$key, $label, $value])
                    <div class="rounded-xl bg-white p-3 shadow-sm lg:w-32">
                        <p class="text-[11px] leading-tight text-ink-soft">{{ $label }}</p>
                        <p class="mt-1.5 text-2xl font-bold leading-8 text-forest" data-testid="stat-{{ $key }}">{{ $value }}</p>
                    </div>
                @endforeach
            </div>
        </div>

        <form method="GET" action="{{ route('moderation.confirmations') }}"
              class="mt-5 grid gap-2 rounded-xl bg-white p-2 shadow-sm sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_repeat(3,minmax(0,1fr))_auto]">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" aria-label="Cari"
                   placeholder="Cari nomor laporan atau nama situs"
                   class="w-full rounded-lg bg-mint px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-forest">
            <select name="status" aria-label="Status" class="rounded-lg bg-mint px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-forest">
                <option value="all">Semua status</option>
                @foreach ($statusOptions as $status)
                    <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
            <select name="response" aria-label="Tanggapan" class="rounded-lg bg-mint px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-forest">
                @foreach ($responses as $value => $label)
                    <option value="{{ $value }}" @selected($filters['response'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="sort" aria-label="Urutkan" class="rounded-lg bg-mint px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-forest">
                @foreach ($sorts as $value => $label)
                    <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <div class="flex gap-2">
                <button class="flex-1 rounded-lg bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest-700">Terapkan</button>
                <a href="{{ route('moderation.confirmations') }}" class="rounded-lg px-3 py-2 text-sm text-forest hover:bg-mint">Atur Ulang</a>
            </div>
        </form>
    </div>
</section>

<main class="mx-auto max-w-7xl px-4 py-6 sm:px-8">
    <div class="overflow-x-auto rounded-2xl bg-white p-4 shadow-sm">
        <table class="w-full min-w-[46rem] text-left text-sm">
            <thead class="bg-mint text-[11px] uppercase text-ink-soft">
                <tr>
                    <th class="px-3 py-4 font-bold">Nomor Laporan</th>
                    <th class="px-3 py-4 font-bold">Nama Situs</th>
                    <th class="px-3 py-4 font-bold">Status</th>
                    <th class="px-3 py-4 font-bold">Kerusakan</th>
                    <th class="px-3 py-4 text-right font-bold">Konfirmasi</th>
                    <th class="px-3 py-4 text-right font-bold">Bantahan</th>
                    <th class="px-3 py-4 font-bold"><span class="sr-only">Tindakan</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-mint-100">
                @forelse ($reports as $report)
                    @php $status = $report->statusEnum(); @endphp
                    <tr data-report-row="{{ $report->id }}">
                        <td class="whitespace-nowrap px-3 py-3 text-xs font-bold text-forest">{{ ReportPresenter::code($report->id) }}</td>
                        <td class="px-3 py-3">
                            <span class="block font-medium">{{ $report->site?->name ?? 'Situs tidak diketahui' }}</span>
                            <span class="text-xs text-ink-muted">{{ $report->submitted_at?->translatedFormat('d M Y, H:i') ?? '-' }}</span>
                        </td>
                        <td class="px-3 py-3">
                            <span class="inline-block rounded-2xl px-2 py-0.5 text-xs font-bold {{ $status->badgeClasses() }}">{{ $status->label() }}</span>
                        </td>
                        <td class="px-3 py-3">
                            <span class="inline-block whitespace-nowrap rounded px-2 py-0.5 text-[11px] font-bold {{ ReportPresenter::severityBadge($report->severity) }}">{{ ReportPresenter::severityLabel($report->severity) }}</span>
                        </td>
                        <td class="px-3 py-3 text-right text-base font-bold text-forest" data-testid="row-confirm-count">{{ $report->confirm_count }}</td>
                        <td class="px-3 py-3 text-right">
                            <span class="text-base font-bold text-red-700" data-testid="row-dispute-count">{{ $report->dispute_count }}</span>
                            @if ($report->dispute_count > $report->confirm_count)
                                <span class="block text-[10px] font-semibold text-red-700" data-testid="row-disputed">Lebih banyak dibantah</span>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-right">
                            <a href="{{ route('moderation.index', ['status' => 'all', 'report' => $report->id]) }}"
                               class="whitespace-nowrap text-xs font-bold text-forest hover:underline">Periksa →</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-3 py-8 text-center text-sm text-ink-muted">Tidak ada laporan yang cocok dengan filter ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $reports->onEachSide(1)->links() }}</div>
</main>
@endsection
