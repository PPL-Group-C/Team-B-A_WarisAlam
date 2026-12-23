@extends('layouts.app')

@section('title', 'Akses ditolak — WarisAlam')

@section('content')
    <section class="py-16 text-center">
        <h1 class="wa-title">Halaman ini tidak bisa dibuka</h1>
        <p class="wa-lead mx-auto max-w-xl">
            @auth
                Anda masuk sebagai <strong>{{ auth()->user()->email }}</strong>, dan akun ini tidak punya akses ke halaman ini. Untuk memakai akun lain, pilih Keluar lalu masuk kembali.
            @else
                Silakan masuk dengan akun yang punya akses ke halaman ini.
            @endauth
        </p>
        <a href="{{ url('/') }}" class="mt-8 wa-btn">Ke Halaman Depan</a>
    </section>
@endsection
