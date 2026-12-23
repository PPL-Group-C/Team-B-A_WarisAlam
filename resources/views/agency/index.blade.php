@extends('moderation.layout')

@section('title', 'Dasbor Instansi')

@section('content')
@php
    use App\Support\ReportPresenter;
    $regionLabel = $provinces === null ? 'Semua provinsi' : ($provinces ? implode(', ', $provinces) : 'Belum ditetapkan');
    $showProvince = is_array($provinces) && count($provinces) > 1;
@endphp

{{-- ===== Header + statistik wilayah ===== --}}
<section class="mx-auto max-w-7xl">
    <div class="px-4 pt-6 sm:px-6 sm:pt-8">
        <h1 class="wa-title">Dasbor Laporan Wilayah</h1>
        <p class="wa-lead">Laporan yang sudah lolos moderasi, dari yang paling mendesak.</p>
        <p class="mt-2 font-semibold" data-testid="agency-region">Wilayah: {{ $regionLabel }}</p>

        <div class="mt-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach ([
                ['Baru Diteruskan', $stats['forwarded']],
                ['Dalam Penanganan', $stats['in_progress']],
                ['Selesai', $stats['resolved']],
                ['Prioritas Tinggi', $stats['high_priority']],
            ] as [$label, $value])
                <div class="rounded-2xl border border-line bg-white p-4" data-stat="{{ \Illuminate\Support\Str::slug($label) }}">
                    <p class="wa-meta">{{ $label }}</p>
                    <p class="mt-1 text-2xl font-bold {{ $loop->last && $value ? 'text-danger' : '' }}">{{ $value }}</p>
                </div>
            @endforeach
        </div>

        {{-- ===== Bar filter ===== --}}
        <form method="GET" action="{{ route('agency.index') }}"
              class="mt-5 grid gap-2 rounded-2xl border border-line bg-white p-3 sm:grid-cols-2 {{ $showProvince ? 'lg:grid-cols-[repeat(5,minmax(0,1fr))_auto]' : 'lg:grid-cols-[repeat(4,minmax(0,1fr))_auto]' }}">
            <label class="relative col-span-full block">
                <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-forest/60"></i>
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}"
                       placeholder="Cari nomor laporan atau nama situs"
                       class="wa-field !pl-9">
            </label>
            <select name="status" aria-label="Status" class="wa-field">
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
            {{-- Pilihan provinsi hanya untuk petugas dengan lebih dari satu wilayah tugas. --}}
            @if ($showProvince)
                <select name="province" aria-label="Provinsi" class="wa-field">
                    <option value="">Semua provinsi</option>
                    @foreach ($provinces as $province)
                        <option value="{{ $province }}" @selected(($filters['province'] ?? null) === $province)>{{ $province }}</option>
                    @endforeach
                </select>
            @endif
            <select name="category" aria-label="Kategori" class="wa-field">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->value }}" @selected(($filters['category'] ?? null) === $category->value)>{{ $category->label() }}</option>
                @endforeach
            </select>
            <select name="severity" aria-label="Tingkat kerusakan" class="wa-field">
                <option value="">Semua tingkat</option>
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
                <a href="{{ route('agency.index') }}" class="wa-btn wa-btn--outline whitespace-nowrap" title="Atur ulang filter">Atur Ulang</a>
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
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ $errors->first() }}</div>
    @endif

    @if ($provinces === [])
        <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" data-testid="no-region">
            Akun Anda belum ditetapkan ke provinsi mana pun, sehingga belum ada laporan yang dapat ditampilkan.
            Hubungi admin untuk menetapkan wilayah tugas Anda.
        </div>
    @endif

    <div class="grid gap-6 grid-cols-[minmax(0,1fr)] lg:grid-cols-[23rem_minmax(0,1fr)]">
        {{-- ===== Kolom kiri: daftar laporan ===== --}}
        <section aria-labelledby="agency-list-title">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 id="agency-list-title" class="flex items-center gap-2 font-bold">
                    Laporan di Wilayah Anda
                    <span class="rounded-full bg-jade px-2 py-0.5 text-xs font-semibold text-jade-ink" data-testid="agency-total">{{ $reports->total() }}</span>
                </h2>
                <span class="text-xs text-ink-muted">Urutan: {{ $sorts[$filters['sort']] }}</span>
            </div>

            <div class="space-y-3">
                @forelse ($reports as $report)
                    @include('agency.partials.report-card', ['report' => $report, 'active' => $selected?->id === $report->id])
                @empty
                    <div class="rounded-xl border border-dashed border-forest/20 bg-white p-8 text-center text-sm text-ink-muted" data-testid="agency-empty">
                        <i data-lucide="inbox" class="mx-auto mb-2 h-8 w-8 text-forest/40"></i>
                        Tidak ada laporan yang sesuai dengan filter ini.
                    </div>
                @endforelse
            </div>

            <div class="mt-4">{{ $reports->onEachSide(1)->links() }}</div>
        </section>

        {{-- ===== Kolom kanan: detail ===== --}}
        <section id="detail" aria-label="Detail laporan" class="scroll-mt-20">
            @if ($selected)
                @include('agency.partials.detail', ['report' => $selected])
            @else
                <div class="rounded-2xl border border-forest/10 bg-white p-10 text-center text-sm text-ink-muted shadow-sm">
                    Pilih laporan dari daftar untuk melihat detailnya.
                </div>
            @endif
        </section>
    </div>
</main>
@endsection

@include('moderation.partials.open-detail')
