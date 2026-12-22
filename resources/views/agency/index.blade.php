@extends('moderation.layout')

@section('title', 'Dasbor Instansi')
@section('role-label', $viewer->hasRole('admin') ? 'Admin' : 'Petugas Instansi')
@section('search-action', route('agency.index'))

@section('content')
@php
    use App\Support\ReportPresenter;
    $regionLabel = $provinces === null ? 'Semua provinsi' : ($provinces ? implode(', ', $provinces) : 'Belum ditetapkan');
    $showProvince = is_array($provinces) && count($provinces) > 1;
@endphp

{{-- ===== Header + statistik wilayah ===== --}}
<section class="mx-auto max-w-7xl bg-mint shadow-sm">
    <div class="px-4 py-6 sm:px-8">
        <nav class="flex flex-wrap items-center gap-2 text-sm">
            <span class="inline-flex items-center gap-1 rounded-full bg-jade/60 px-3 py-1 font-bold text-forest">
                <i data-lucide="building-2" class="h-4 w-4"></i> Tindak Lanjut Instansi
            </span>
            <i data-lucide="chevron-right" class="h-4 w-4 text-forest/50"></i>
            <span class="font-semibold" data-testid="agency-region">Wilayah: {{ $regionLabel }}</span>
        </nav>

        <div class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold leading-tight text-forest lg:text-[32px] lg:leading-10">Dasbor Laporan Wilayah</h1>
                <p class="mt-1 max-w-[672px] text-sm text-ink-soft">
                    Daftar laporan kerusakan yang telah diverifikasi moderator dan diteruskan ke instansi di wilayah Anda.
                    Laporan diurutkan otomatis dari yang paling mendesak.
                </p>
            </div>

            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach ([
                    ['Baru Diteruskan', $stats['forwarded'], 'send'],
                    ['Dalam Penanganan', $stats['in_progress'], 'hammer'],
                    ['Selesai', $stats['resolved'], 'circle-check'],
                    ['Prioritas Tinggi', $stats['high_priority'], 'siren'],
                ] as [$label, $value, $icon])
                    <div class="w-full rounded-xl bg-white p-3 shadow-sm lg:w-[7.25rem]" data-stat="{{ \Illuminate\Support\Str::slug($label) }}">
                        <div class="flex items-start justify-between gap-1 text-[11px] leading-tight text-ink-soft">
                            <span class="max-w-[5rem]">{{ $label }}</span>
                            <i data-lucide="{{ $icon }}" class="h-3.5 w-3.5 shrink-0 {{ $loop->last ? 'text-danger' : 'text-forest' }}"></i>
                        </div>
                        <p class="mt-1.5 text-2xl font-bold leading-8 text-forest">{{ $value }}</p>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- ===== Bar filter ===== --}}
        <form method="GET" action="{{ route('agency.index') }}"
              class="mt-5 grid gap-2 rounded-xl bg-white p-2 shadow-sm sm:grid-cols-2 {{ $showProvince ? 'lg:grid-cols-[minmax(0,1.6fr)_repeat(5,minmax(0,1fr))_auto]' : 'lg:grid-cols-[minmax(0,2fr)_repeat(4,minmax(0,1fr))_auto]' }}">
            <label class="relative block">
                <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-forest/60"></i>
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}"
                       placeholder="Cari nomor laporan atau nama situs"
                       class="w-full rounded-lg bg-mint py-2 pl-9 pr-3 text-sm outline-none focus:ring-2 focus:ring-forest">
            </label>
            <select name="status" aria-label="Status" class="rounded-lg bg-mint px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-forest">
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
            {{-- Pilihan provinsi hanya untuk petugas dengan lebih dari satu wilayah tugas. --}}
            @if ($showProvince)
                <select name="province" aria-label="Provinsi" class="rounded-lg bg-mint px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-forest">
                    <option value="">Semua provinsi</option>
                    @foreach ($provinces as $province)
                        <option value="{{ $province }}" @selected(($filters['province'] ?? null) === $province)>{{ $province }}</option>
                    @endforeach
                </select>
            @endif
            <select name="category" aria-label="Kategori" class="rounded-lg bg-mint px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-forest">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->value }}" @selected(($filters['category'] ?? null) === $category->value)>{{ $category->label() }}</option>
                @endforeach
            </select>
            <select name="severity" aria-label="Tingkat kerusakan" class="rounded-lg bg-mint px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-forest">
                <option value="">Semua tingkat</option>
                @foreach (range(1, 5) as $level)
                    <option value="{{ $level }}" @selected((int) ($filters['severity'] ?? 0) === $level)>{{ ReportPresenter::severityLabel($level) }}</option>
                @endforeach
            </select>
            <select name="sort" aria-label="Urutkan" class="rounded-lg bg-mint px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-forest">
                @foreach ($sorts as $value => $label)
                    <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <div class="flex gap-2">
                <button class="flex-1 rounded-lg bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest-700">Terapkan</button>
                <a href="{{ route('agency.index') }}" class="rounded-lg px-3 py-2 text-sm text-forest hover:bg-mint" title="Atur ulang filter">Atur Ulang</a>
            </div>
        </form>
    </div>
</section>

<main class="mx-auto max-w-7xl px-4 py-6 sm:px-8">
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

    <div class="grid gap-6 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
        {{-- ===== Kolom kiri: daftar laporan ===== --}}
        <section aria-labelledby="agency-list-title">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 id="agency-list-title" class="flex items-center gap-2 font-bold">
                    Laporan di Wilayah Anda
                    <span class="rounded-full bg-jade px-2 py-0.5 text-xs font-semibold text-jade-ink" data-testid="agency-total">{{ $reports->total() }}</span>
                </h2>
                <span class="text-xs text-[#0f2a1d]/60">Urutan: {{ $sorts[$filters['sort']] }}</span>
            </div>

            <div class="space-y-3">
                @forelse ($reports as $report)
                    @include('agency.partials.report-card', ['report' => $report, 'active' => $selected?->id === $report->id])
                @empty
                    <div class="rounded-xl border border-dashed border-forest/20 bg-white p-8 text-center text-sm text-[#0f2a1d]/60" data-testid="agency-empty">
                        <i data-lucide="inbox" class="mx-auto mb-2 h-8 w-8 text-forest/40"></i>
                        Tidak ada laporan yang sesuai dengan filter ini.
                    </div>
                @endforelse
            </div>

            <div class="mt-4">{{ $reports->onEachSide(1)->links() }}</div>
        </section>

        {{-- ===== Kolom kanan: detail ===== --}}
        <section aria-label="Detail laporan">
            @if ($selected)
                @include('agency.partials.detail', ['report' => $selected])
            @else
                <div class="rounded-2xl border border-forest/10 bg-white p-10 text-center text-sm text-[#0f2a1d]/60 shadow-sm">
                    Pilih laporan dari daftar untuk melihat detailnya.
                </div>
            @endif
        </section>
    </div>
</main>
@endsection
