@extends('layouts.app')

@section('title', 'Dana '.$site->name.' — WarisAlam')

@section('content')
@php($left = $site->paid_total - $site->used_total)
<div class="mx-auto max-w-3xl space-y-6">
    <a href="{{ route('transparency.index') }}" class="text-sm font-semibold text-forest hover:underline">&larr; Dana Donasi</a>
    <div>
        <h1 class="text-2xl font-bold text-forest">{{ $site->name }}</h1>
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
        <form method="POST" action="{{ route('transparency.store', $site) }}" enctype="multipart/form-data" class="space-y-4 rounded-2xl bg-mint p-6 text-sm">
            @csrf
            <h2 class="text-lg font-semibold text-forest">Tambah laporan penggunaan dana</h2>
            <label class="block font-semibold">Dana yang dipakai (Rp)
                <input name="amount_used" type="number" min="1" max="{{ $left }}" step="1" required value="{{ old('amount_used') }}" class="mt-1 w-full rounded-xl bg-white p-3 font-normal outline-none focus:ring-2 focus:ring-forest">
            </label>
            <label class="block font-semibold">Dipakai untuk apa
                <textarea name="description" rows="4" minlength="10" maxlength="1000" required class="mt-1 w-full rounded-xl bg-white p-3 font-normal outline-none focus:ring-2 focus:ring-forest">{{ old('description') }}</textarea>
            </label>
            <label class="block font-semibold">Bukti (JPG, PNG, atau PDF, maksimal 2 MB)
                <input name="evidence" type="file" accept=".jpg,.jpeg,.png,.pdf" required class="mt-1 block w-full rounded-xl bg-white p-3 font-normal">
            </label>
            <p class="text-xs">Laporan dan bukti ini bisa dilihat semua orang, dan tidak bisa diubah setelah disimpan.</p>
            <button type="submit" class="rounded-lg bg-forest px-5 py-3 font-semibold text-white hover:bg-forest-700">Simpan Laporan</button>
        </form>
    @else
        <p class="rounded-2xl bg-mint p-6 text-sm">Semua dana sudah dilaporkan penggunaannya.</p>
    @endif

    <section>
        <h2 class="text-lg font-semibold text-forest">Riwayat penggunaan dana</h2>
        @include('transparency.history', ['uses' => $site->transparencyReports()->latest()->latest('id')->get()])
    </section>
</div>
@endsection
