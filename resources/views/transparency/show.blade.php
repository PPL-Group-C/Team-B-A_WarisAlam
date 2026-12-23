@extends('layouts.app')

@section('title', 'Dana '.$site->name.' — WarisAlam')

@section('content')
@php($left = $site->paid_total - $site->used_total)
<div class="mx-auto max-w-3xl space-y-6">
    <a href="{{ route('transparency.index') }}" class="text-sm font-semibold text-forest hover:underline">Dana Donasi</a>
    <div>
        <h1 class="wa-title">{{ $site->name }}</h1>
        <p class="text-sm">Terkumpul Rp {{ number_format($site->paid_total, 0, ',', '.') }}, sisa <b>Rp {{ number_format($left, 0, ',', '.') }}</b></p>
    </div>

    @if (session('status'))
        <p class="rounded-lg bg-forest px-5 py-3 text-sm text-white" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <ul class="list-disc rounded-lg border border-red-200 bg-red-50 py-4 pl-9 pr-5 text-sm text-red-800" role="alert">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif

    @if ($left > 0)
        <form method="POST" action="{{ route('transparency.store', $site) }}" enctype="multipart/form-data" class="space-y-4 wa-card text-sm">
            @csrf
            <h2 class="wa-h2">Tambah laporan penggunaan dana</h2>
            <label class="block font-semibold">Dana yang dipakai (Rp)
                <input name="amount_used" type="number" min="1" max="{{ $left }}" step="1" required value="{{ old('amount_used') }}" class="mt-1 wa-field font-normal">
            </label>
            <label class="block font-semibold">Dipakai untuk apa
                <textarea name="description" rows="4" minlength="10" maxlength="1000" required class="mt-1 wa-field font-normal">{{ old('description') }}</textarea>
            </label>
            <label class="block font-semibold">Bukti (JPG, PNG, atau PDF, maksimal 2 MB)
                <input name="evidence" type="file" accept=".jpg,.jpeg,.png,.pdf" required class="wa-field mt-1 font-normal">
            </label>
            <p class="wa-meta">Laporan dan bukti ini bisa dilihat semua orang, dan tidak bisa diubah setelah disimpan.</p>
            <button type="submit" class="wa-btn">Simpan Laporan</button>
        </form>
    @else
        <p class="wa-card text-sm">Semua dana sudah dilaporkan penggunaannya.</p>
    @endif

    <section>
        <h2 class="wa-h2">Riwayat penggunaan dana</h2>
        @include('transparency.history', ['uses' => $site->transparencyReports()->latest()->latest('id')->get()])
    </section>
</div>
@endsection
