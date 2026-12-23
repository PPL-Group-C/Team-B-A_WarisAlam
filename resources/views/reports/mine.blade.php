@extends('layouts.app')

@section('title', 'Laporan Saya — WarisAlam')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-forest">Laporan Saya</h1>
        <p class="text-sm">Pantau perkembangan semua laporan yang Anda buat. Halaman ini hanya bisa dilihat oleh Anda.</p>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        @forelse ($reports as $r)
            <article class="rounded-2xl bg-mint p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <h2 class="font-semibold text-forest">{{ $r->site->name }}</h2>
                    <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold {{ $r->rejection_reason ? 'text-red-700' : 'text-forest' }}">{{ $r->statusEnum()?->label() ?? 'Draf' }}</span>
                </div>
                <p class="mt-1 text-sm">{{ $r->category?->label() ?? 'Kategori belum dipilih' }} @if ($r->severity) &bull; Keparahan {{ $r->severity }}/5 @endif</p>
                <p class="mt-1 text-xs">
                    {{ $r->submitted_at ? 'Dikirim '.$r->submitted_at->locale('id')->translatedFormat('j F Y, H:i').' WIB' : 'Belum dikirim' }}
                    @if ($r->is_anonymous) &bull; Anonim @endif
                </p>
                @if ($r->rejection_reason)
                    <p class="mt-2 line-clamp-2 text-xs text-red-800">Alasan ditolak: {{ $r->rejection_reason }}</p>
                @endif
                @if ($r->status === 'draft')
                    <a href="{{ route('reports.edit', $r) }}"
                       class="mt-3 mr-2 inline-block rounded-lg bg-forest px-4 py-2 text-xs font-semibold text-white hover:bg-forest-700">Lanjutkan Draf</a>
                @endif
                <a href="{{ route('reports.show', $r) }}"
                   class="mt-3 inline-block rounded-lg bg-forest px-4 py-2 text-xs font-semibold text-white hover:bg-forest-700">Lihat Perkembangan</a>
            </article>
        @empty
            <p class="text-sm">Anda belum membuat laporan. <a href="{{ route('reports.create') }}" class="font-semibold text-forest underline">Lapor kerusakan</a></p>
        @endforelse
    </div>

    {{ $reports->links() }}
</div>
@endsection
