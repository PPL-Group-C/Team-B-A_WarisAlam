@extends('layouts.app')

@section('title', 'Akses ditolak — WarisAlam')

@section('content')
    <section class="py-16 text-center">
        <h1 class="text-2xl font-bold text-forest">Halaman ini tidak bisa dibuka</h1>
        <p class="mx-auto mt-3 max-w-xl text-sm">
            @auth
                Anda masuk sebagai <strong>{{ auth()->user()->email }}</strong>, dan akun ini tidak punya akses ke halaman ini. Untuk memakai akun lain, pilih Keluar lalu masuk kembali.
            @else
                Silakan masuk dengan akun yang punya akses ke halaman ini.
            @endauth
        </p>
        <a href="{{ url('/') }}" class="mt-8 inline-block rounded-lg bg-forest px-5 py-3 text-sm font-semibold text-white">Ke Halaman Depan</a>
    </section>
@endsection
