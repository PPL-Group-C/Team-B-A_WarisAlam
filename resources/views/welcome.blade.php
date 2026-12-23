@extends('layouts.app')

@section('content')
    <section class="py-16 text-center">
        <h1 class="text-3xl font-bold text-forest">Jaga warisan budaya dan alam Indonesia</h1>
        <p class="mx-auto mt-3 max-w-xl text-sm">Lihat kondisi situs di peta, lalu laporkan kerusakan yang Anda temukan.</p>
        <div class="mt-8 flex flex-wrap justify-center gap-3 text-sm font-semibold">
            <a href="{{ route('map.index') }}" class="rounded-lg bg-forest px-5 py-3 text-white">Jelajahi Peta</a>
            <a href="{{ route('reports.create') }}" class="rounded-lg border border-forest px-5 py-3 text-forest">Laporkan Kerusakan</a>
        </div>
    </section>
@endsection
