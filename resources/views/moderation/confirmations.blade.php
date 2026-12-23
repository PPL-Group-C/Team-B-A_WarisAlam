@extends('moderation.layout')

@section('title', 'Laporan Konfirmasi')

@section('content')
@php
    use App\Support\ReportPresenter;
@endphp

<section class="mx-auto max-w-7xl">
    <div class="px-4 pt-6 sm:px-6 sm:pt-8">
        <a href="{{ route('moderation.index') }}" class="font-semibold text-forest hover:underline">Moderasi</a>
        <h1 class="wa-title mt-2">Suara Warga</h1>
        <p class="wa-lead">Bandingkan konfirmasi dan bantahan warga sebelum mengambil keputusan.</p>

        <div class="mt-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach ([
                ['voted', 'Laporan Ditanggapi', $stats['voted']],
                ['confirms', 'Total Konfirmasi', $stats['confirms']],
                ['disputes', 'Total Bantahan', $stats['disputes']],
                ['disputed', 'Bantahan Lebih Banyak', $stats['disputed']],
            ] as [$key, $label, $value])
                <div class="rounded-2xl border border-line bg-white p-4">
                    <p class="wa-meta">{{ $label }}</p>
                    <p class="mt-1 text-2xl font-bold" data-testid="stat-{{ $key }}">{{ $value }}</p>
                </div>
            @endforeach
        </div>

        <form method="GET" action="{{ route('moderation.confirmations') }}"
              class="mt-5 grid gap-2 rounded-2xl border border-line bg-white p-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_repeat(3,minmax(0,1fr))_auto]">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" aria-label="Cari"
                   placeholder="Cari nomor laporan atau nama situs"
                   class="wa-field">
            <select name="status" aria-label="Status" class="wa-field">
                <option value="all">Semua status</option>
                @foreach ($statusOptions as $status)
                    <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
            <select name="response" aria-label="Tanggapan" class="wa-field">
                @foreach ($responses as $value => $label)
                    <option value="{{ $value }}" @selected($filters['response'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="sort" aria-label="Urutkan" class="wa-field">
                @foreach ($sorts as $value => $label)
                    <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <div class="flex gap-2">
                <button class="wa-btn flex-1">Terapkan</button>
                <a href="{{ route('moderation.confirmations') }}" class="wa-btn wa-btn--outline whitespace-nowrap">Atur Ulang</a>
            </div>
        </form>
    </div>
</section>

<main class="mx-auto max-w-7xl px-4 py-6 sm:px-6">
    <div class="wa-card overflow-x-auto !p-2 sm:!p-4">
        <table class="w-full min-w-[46rem] text-left text-sm">
            <thead class="border-b border-line text-xs text-ink-muted">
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
                            <span class="inline-block whitespace-nowrap rounded px-2 py-0.5 text-xs font-bold {{ ReportPresenter::severityBadge($report->severity) }}">{{ ReportPresenter::severityLabel($report->severity) }}</span>
                        </td>
                        <td class="px-3 py-3 text-right text-base font-bold text-forest" data-testid="row-confirm-count">{{ $report->confirm_count }}</td>
                        <td class="px-3 py-3 text-right">
                            <span class="text-base font-bold text-red-700" data-testid="row-dispute-count">{{ $report->dispute_count }}</span>
                            @if ($report->dispute_count > $report->confirm_count)
                                <span class="block text-xs font-semibold text-red-700" data-testid="row-disputed">Lebih banyak dibantah</span>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-right">
                            <a href="{{ route('moderation.index', ['status' => 'all', 'report' => $report->id]) }}"
                               class="whitespace-nowrap text-xs font-bold text-forest hover:underline">Periksa</a>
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
