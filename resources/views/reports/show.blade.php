@extends('layouts.app')

@section('title', 'Laporan #'.$report->id.' — WarisAlam')

@section('content')
@php
    $me = auth()->user();
    $isOwner = $me && $me->id === $report->user_id;
    [$voteLabel, $voteClass] = [
        'verified' => ['Terverifikasi warga', 'bg-forest text-white'],
        'disputed' => ['Diperdebatkan', 'bg-amber-100 text-amber-900'],
        'unverified' => ['Belum cukup suara warga', 'wa-badge--plain'],
    ][$report->verificationStatus()];
@endphp

<article class="mx-auto max-w-4xl space-y-6">
    @if (session('status'))
        <div class="rounded-lg bg-forest px-5 py-3 text-sm text-white" role="status">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800" role="alert">
            <ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <header class="wa-card">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="wa-meta">Laporan #{{ $report->id }}</p>
                <h1 class="wa-title">{{ $report->site->name }}</h1>
                <p class="wa-lead">{{ $report->category?->label() }}, Keparahan {{ $report->severity }}/5</p>
            </div>
            <span class="wa-badge {{ $report->statusEnum()?->badgeClasses() ?? 'wa-badge--plain' }}">{{ $report->statusEnum()?->label() ?? 'Draf' }}</span>
        </div>
        <p class="mt-4 whitespace-pre-line leading-relaxed">{{ $report->description }}</p>
        <p class="wa-meta mt-4">
            Dilaporkan oleh {{ $report->reporterNameFor($me) }}
            @unless ($report->is_anonymous)
                <span class="wa-badge wa-badge--plain">{{ \App\Support\Reputation::tier((int) $report->user->reputation_points) }}</span>
            @endunless
            @if ($report->latitude)<br>Lokasi {{ $report->latitude }}, {{ $report->longitude }}@endif
        </p>
    </header>

    @if ($isOwner && $report->status === 'draft')
        <a href="{{ route('reports.edit', $report) }}"
           class="wa-btn">Lanjutkan Draf</a>
    @endif

    @includeWhen($isOwner, 'reports.partials.timeline')

    @if ($report->photos->isNotEmpty())
        <div class="grid gap-3 md:grid-cols-2">
            @foreach ($report->photos as $photo)
                <img src="{{ asset('storage/'.$photo->path) }}" alt="Foto bukti {{ $loop->iteration }}"
                     class="h-64 w-full rounded-2xl bg-mint object-cover">
            @endforeach
        </div>
    @endif

    <section class="wa-card" id="verifikasi">
        <h2 class="wa-h2 flex flex-wrap items-center gap-2">Verifikasi Warga <span class="wa-badge {{ $voteClass }}">{{ $voteLabel }}</span></h2>
        <p class="mt-1 text-sm font-medium">
            <span>{{ $report->confirms_count }} Dikonfirmasi</span>,
            <span>{{ $report->disputes_count }} Disanggah</span>
        </p>

        @if (! $me)
            <p class="mt-4 text-sm"><a href="{{ route('filament.admin.auth.login') }}" class="font-semibold text-forest underline">Masuk</a> untuk memverifikasi laporan ini.</p>
        @elseif ($isOwner)
            <p class="mt-4 text-sm">Ini laporan Anda. Warga lain yang akan memverifikasinya.</p>
        @elseif (! $isOpen)
            <p class="mt-4 text-sm">Laporan ini tidak bisa diverifikasi warga karena tidak lolos moderasi.</p>
        @else
            <form method="POST" action="{{ route('reports.verify', $report) }}" class="mt-4 space-y-3">
                @csrf
                @if ($myVote)
                    <p class="text-sm font-medium text-forest">
                        Pilihan Anda: {{ $myVote->verdict === 'confirm' ? 'Konfirmasi' : 'Sanggah' }}
                        (Anda bisa mengubahnya di bawah)
                    </p>
                @endif
                <label for="comment" class="wa-label">Alasan <span class="font-normal text-ink-muted">(wajib jika menyanggah, minimal 10 karakter)</span></label>
                <textarea id="comment" name="comment" rows="3" maxlength="500"
                          class="wa-field">{{ old('comment') }}</textarea>
                <div class="flex flex-wrap gap-3">
                    <button type="submit" name="verdict" value="confirm"
                            class="wa-btn">Konfirmasi Laporan</button>
                    <button type="submit" name="verdict" value="dispute"
                            class="wa-btn wa-btn--danger">Sanggah Laporan</button>
                </div>
            </form>

            @if ($myVote)
                <form method="POST" action="{{ route('reports.unverify', $report) }}" class="mt-3">
                    @csrf @method('DELETE')
                    <button type="submit" dusk="withdraw-vote" class="min-h-11 text-sm font-semibold text-forest underline">Tarik Suara</button>
                </form>
            @endif
        @endif

        @if ($comments->isNotEmpty())
            <ul class="mt-5 space-y-2 border-t border-forest/10 pt-4 text-sm">
                @foreach ($comments as $c)
                    <li class="rounded-xl bg-[#f6f8f6] p-4">
                        <span class="text-xs font-semibold {{ $c->verdict === 'confirm' ? 'text-forest' : 'text-red-700' }}">
                            Warga: {{ $c->verdict === 'confirm' ? 'Konfirmasi' : 'Sanggah' }}
                        </span>
                        <p class="mt-1 whitespace-pre-line">{{ $c->comment }}</p>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</article>
@endsection
