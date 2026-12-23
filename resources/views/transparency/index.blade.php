@extends('layouts.app')

@section('title', 'Dana Donasi — WarisAlam')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-forest">Dana Donasi</h1>
        <p class="text-sm">Pilih situs untuk melaporkan penggunaan dananya. Hanya situs yang sudah menerima donasi yang tampil.</p>
    </div>

    <ul class="grid gap-4 md:grid-cols-2">
        @forelse ($sites as $site)
            <li class="rounded-2xl bg-mint p-5">
                <h2 class="font-semibold text-forest">{{ $site->name }}</h2>
                <p class="text-xs">{{ $site->province }}</p>
                <p class="mt-2 text-sm">Terkumpul <b>Rp {{ number_format($site->paid_total, 0, ',', '.') }}</b>, dipakai <b>Rp {{ number_format((int) $site->used_total, 0, ',', '.') }}</b></p>
                <a href="{{ route('transparency.show', $site) }}" class="mt-3 inline-block rounded-lg bg-forest px-4 py-2 text-xs font-semibold text-white hover:bg-forest-700">Kelola Laporan Dana</a>
            </li>
        @empty
            <li class="text-sm">Belum ada situs yang menerima donasi di wilayah Anda.</li>
        @endforelse
    </ul>

    {{ $sites->links() }}
</div>
@endsection
