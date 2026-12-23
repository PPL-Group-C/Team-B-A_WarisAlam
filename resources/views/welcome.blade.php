@extends('layouts.app')

@section('content')
    <section class="mx-auto max-w-3xl py-10 text-center sm:py-16">
        <h1 class="text-3xl font-bold leading-tight tracking-tight sm:text-5xl">Jaga warisan budaya dan alam Indonesia</h1>
        <p class="mx-auto mt-4 max-w-xl text-lg text-ink-muted">Lihat kondisi situs di peta, lalu laporkan kerusakan yang Anda temukan.</p>

        <form method="GET" action="{{ route('map.index') }}" role="search" class="mx-auto mt-8 flex max-w-xl flex-col gap-2 sm:flex-row">
            <input type="search" name="q" aria-label="Cari situs" placeholder="Cari situs, misalnya Borobudur" class="wa-field sm:flex-1">
            <button type="submit" class="wa-btn">Cari di Peta</button>
        </form>
        <p class="mt-4 text-sm text-ink-muted">
            <a href="{{ route('map.index') }}" class="font-semibold text-forest underline">Lihat semua situs</a>
            atau <a href="{{ route('reports.create') }}" class="font-semibold text-forest underline">laporkan kerusakan</a>
        </p>
    </section>

    <section aria-labelledby="cara-title" class="border-t border-line py-10">
        <h2 id="cara-title" class="text-center text-2xl font-bold">Cara melapor</h2>
        <ol class="mt-8 grid gap-8 sm:grid-cols-3">
            @foreach ([
                ['Kirim foto dan lokasi', 'Pilih situsnya, unggah foto kerusakan, lalu tandai titiknya di peta. Laporan bisa dikirim anonim.'],
                ['Moderator memeriksa', 'Laporan yang benar diteruskan ke petugas BPK/BKSDA di provinsi situs itu.'],
                ['Pantau sampai selesai', 'Anda mendapat kabar setiap kali status laporan berubah.'],
            ] as [$title, $text])
                <li>
                    <span class="grid h-10 w-10 place-items-center rounded-full bg-forest font-bold text-white">{{ $loop->iteration }}</span>
                    <h3 class="wa-h2 mt-3">{{ $title }}</h3>
                    <p class="mt-1 text-ink-muted">{{ $text }}</p>
                </li>
            @endforeach
        </ol>
    </section>
@endsection
