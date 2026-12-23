@extends('layouts.app')

@section('title', 'Laporan Warga — WarisAlam')

@section('content')
@php
    $votes = ['verified' => 'Terverifikasi warga', 'disputed' => 'Diperdebatkan', 'unverified' => 'Belum cukup suara warga'];
@endphp

<div class="space-y-6">
    <div>
        <h1 class="wa-title">Laporan Warga</h1>
        <p class="wa-lead">Pernah melihat kerusakannya? Buka laporan, lalu konfirmasi atau sanggah.</p>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        @forelse ($reports as $r)
            <article class="wa-card flex flex-col">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="wa-badge {{ $r->statusEnum()?->badgeClasses() ?? 'wa-badge--plain' }}">{{ $r->statusEnum()?->label() ?? 'Draf' }}</span>
                    <span class="wa-meta">{{ $r->category?->label() }}, Keparahan {{ $r->severity }}/5</span>
                </div>
                <h2 class="wa-h2 mt-2">{{ $r->site->name }}</h2>
                <p class="mt-1 line-clamp-2 text-sm">{{ $r->description }}</p>
                <p class="wa-meta mt-3">
                    Dilaporkan oleh {{ $r->reporterNameFor(auth()->user()) }}@unless ($r->is_anonymous), {{ \App\Support\Reputation::tier((int) $r->user->reputation_points) }}@endunless
                </p>
                <div class="mt-auto flex flex-wrap items-center justify-between gap-3 pt-4">
                    <p class="wa-meta">
                        <b class="block font-semibold text-ink">{{ $votes[$r->verificationStatus()] }}</b>
                        {{ $r->confirms_count }} Dikonfirmasi, {{ $r->disputes_count }} Disanggah
                    </p>
                    <a href="{{ route('reports.show', $r) }}" class="wa-btn wa-btn--outline" aria-label="Lihat laporan {{ $r->site->name }}">Lihat &amp; Verifikasi</a>
                </div>
            </article>
        @empty
            <p class="wa-empty md:col-span-2">Belum ada laporan yang dikirim.</p>
        @endforelse
    </div>

    {{ $reports->links() }}
</div>
@endsection
