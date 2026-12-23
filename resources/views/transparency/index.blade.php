@extends('layouts.app')

@section('title', 'Dana Donasi — WarisAlam')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="wa-title">Dana Donasi</h1>
        <p class="wa-lead">Pilih situs untuk melaporkan penggunaan dananya. Hanya situs yang sudah menerima donasi yang tampil.</p>
    </div>

    <ul class="grid gap-4 md:grid-cols-2">
        @forelse ($sites as $site)
            <li class="wa-card">
                <h2 class="wa-h2">{{ $site->name }}</h2>
                <p class="wa-meta">{{ $site->province }}</p>
                <p class="mt-2 text-sm">Terkumpul <b>Rp {{ number_format($site->paid_total, 0, ',', '.') }}</b>, dipakai <b>Rp {{ number_format((int) $site->used_total, 0, ',', '.') }}</b></p>
                <a href="{{ route('transparency.show', $site) }}" class="mt-3 wa-btn">Kelola Laporan Dana</a>
            </li>
        @empty
            <li class="wa-empty md:col-span-2">Belum ada situs yang menerima donasi di wilayah Anda.</li>
        @endforelse
    </ul>

    {{ $sites->links() }}
</div>
@endsection
