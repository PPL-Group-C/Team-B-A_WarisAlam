@extends('layouts.app')

@section('title', 'Poin Reputasi — WarisAlam')

@section('content')
@php
    $score = \App\Support\Reputation::score($points);
    $tier = \App\Support\Reputation::tier($points);
    $next = \App\Support\Reputation::next($points);
    $rules = [
        config('reputation.moderation.approved'),
        config('reputation.community.verified'),
        config('reputation.community.disputed'),
        config('reputation.duplicate'),
        config('reputation.moderation.rejected'),
    ];
@endphp

<div class="mx-auto max-w-3xl space-y-6">
    <section class="wa-card">
        <h1 class="wa-lead mt-0">Poin Reputasi Saya</h1>
        <p class="mt-1 text-4xl font-bold text-forest">{{ number_format($score) }} Poin</p>
        <p class="mt-1 inline-block rounded-full bg-forest px-3 py-1 text-xs font-semibold text-white">{{ $tier }}</p>

        @if ($next)
            <div class="mt-4">
                <div class="h-2 rounded-full bg-mint-200">
                    <div class="h-2 rounded-full bg-forest" style="width: {{ $next['percent'] }}%"></div>
                </div>
                <p class="wa-meta mt-1.5">{{ $next['remaining'] }} poin lagi menuju {{ $next['label'] }}</p>
            </div>
        @else
            <p class="wa-meta mt-3">Anda sudah berada di tingkat tertinggi.</p>
        @endif
    </section>

    <section>
        <h2 class="mb-3 wa-h2">Riwayat Poin</h2>

        @forelse ($events as $e)
            <a href="{{ route('reports.show', $e->damage_report_id) }}"
               class="wa-card mb-2 flex items-center justify-between gap-3">
                <span>
                    <span class="block font-semibold">{{ $e->reason }}</span>
                    <span class="wa-meta block">
                        Laporan #{{ $e->damage_report_id }}, {{ $e->report?->site?->name }}<br>
                        {{ $e->updated_at->format('d/m/Y H:i') }}
                    </span>
                </span>
                <span class="shrink-0 text-base font-bold {{ $e->points >= 0 ? 'text-forest' : 'text-red-700' }}">
                    {{ $e->points > 0 ? '+' : '' }}{{ $e->points }}
                </span>
            </a>
        @empty
            <p class="wa-empty">Belum ada riwayat poin.</p>
        @endforelse

        {{ $events->links() }}
    </section>

    <section class="wa-card">
        <h2 class="mb-2 wa-h2">Cara Poin Dihitung</h2>
        <ul class="space-y-1 text-sm">
            @foreach ($rules as [$outcome, $pts, $label])
                <li class="flex justify-between gap-3">
                    <span>{{ $label }}</span>
                    <span class="font-semibold {{ $pts >= 0 ? 'text-forest' : 'text-red-700' }}">{{ $pts > 0 ? '+' : '' }}{{ $pts }}</span>
                </li>
            @endforeach
        </ul>
        <p class="wa-meta mt-3">Jika keputusan berubah, poin laporan tersebut ikut berubah. Poin tidak pernah ditumpuk dua kali untuk laporan yang sama.</p>
    </section>
</div>
@endsection
