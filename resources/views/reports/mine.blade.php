@extends('layouts.app')

@section('title', 'Laporan Saya — WarisAlam')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="wa-title">Laporan Saya</h1>
        <p class="wa-lead">Pantau perkembangan laporan Anda. Halaman ini hanya bisa dilihat oleh Anda.</p>
    </div>

    <div class="space-y-3">
        @forelse ($reports as $r)
            <article class="wa-card flex flex-wrap items-center justify-between gap-4">
                <div class="min-w-0 flex-1 basis-72">
                    <span class="wa-badge {{ $r->statusEnum()?->badgeClasses() ?? 'wa-badge--plain' }}">{{ $r->statusEnum()?->label() ?? 'Draf' }}</span>
                    <h2 class="wa-h2 mt-2">{{ $r->site->name }}</h2>
                    <p class="wa-meta">
                        {{ $r->category?->label() ?? 'Kategori belum dipilih' }}{{ $r->severity ? ", Keparahan {$r->severity}/5" : '' }}{{ $r->is_anonymous ? ', Anonim' : '' }}<br>
                        {{ $r->submitted_at ? 'Dikirim '.$r->submitted_at->locale('id')->translatedFormat('j F Y, H:i').' WIB' : 'Belum dikirim' }}
                    </p>
                    @if ($r->rejection_reason)
                        <p class="mt-2 line-clamp-2 text-sm text-red-800">Alasan ditolak: {{ $r->rejection_reason }}</p>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('reports.show', $r) }}" class="wa-btn wa-btn--outline">Lihat Perkembangan</a>
                    @if ($r->status === 'draft')
                        <a href="{{ route('reports.edit', $r) }}" class="wa-btn">Lanjutkan Draf</a>
                    @endif
                </div>
            </article>
        @empty
            <div class="wa-empty">
                <p>Anda belum membuat laporan.</p>
                <a href="{{ route('reports.create') }}" class="wa-btn mt-4">Lapor kerusakan</a>
            </div>
        @endforelse
    </div>

    {{ $reports->links() }}
</div>
@endsection
