@extends('layouts.app')

@section('title', 'Halaman tidak ditemukan — WarisAlam')

@section('content')
    <section class="py-16 text-center">
        <h1 class="wa-title">Halaman tidak ditemukan</h1>
        <p class="wa-lead mx-auto max-w-xl">Alamatnya mungkin salah ketik, atau halaman ini sudah tidak tersedia untuk umum.</p>
        <div class="mt-8 flex flex-wrap justify-center gap-3 text-sm font-semibold">
            <a href="{{ url('/') }}" class="wa-btn">Ke Halaman Depan</a>
            <a href="{{ route('map.index') }}" class="wa-btn wa-btn--outline">Peta Situs</a>
        </div>
    </section>
@endsection
