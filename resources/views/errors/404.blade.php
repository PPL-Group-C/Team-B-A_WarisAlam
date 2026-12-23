@extends('layouts.app')

@section('title', 'Halaman tidak ditemukan — WarisAlam')

@section('content')
    <section class="py-16 text-center">
        <h1 class="text-2xl font-bold text-forest">Halaman tidak ditemukan</h1>
        <p class="mx-auto mt-3 max-w-xl text-sm">Alamatnya mungkin salah ketik, atau halaman ini sudah tidak tersedia untuk umum.</p>
        <div class="mt-8 flex flex-wrap justify-center gap-3 text-sm font-semibold">
            <a href="{{ url('/') }}" class="rounded-lg bg-forest px-5 py-3 text-white">Ke Halaman Depan</a>
            <a href="{{ route('map.index') }}" class="rounded-lg border border-forest px-5 py-3 text-forest">Jelajahi Peta</a>
        </div>
    </section>
@endsection
