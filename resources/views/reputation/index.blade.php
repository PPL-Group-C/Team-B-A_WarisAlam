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

<div class="space-y-6">
    <section class="rounded-2xl bg-mint p-6">
        <p class="text-sm">Poin Reputasi Saya</p>
        <p class="mt-1 text-4xl font-bold text-forest">{{ number_format($score) }} Poin</p>
        <p class="mt-1 inline-block rounded-full bg-forest px-3 py-1 text-xs font-semibold text-white">{{ $tier }}</p>

        @if ($next)
            <div class="mt-4">
                <div class="h-2 rounded-full bg-white">
                    <div class="h-2 rounded-full bg-forest" style="width: {{ $next['percent'] }}%"></div>
                </div>
                <p class="mt-1.5 text-xs">{{ $next['remaining'] }} poin lagi menuju {{ $next['label'] }}</p>
            </div>
        @else
            <p class="mt-3 text-xs">Anda sudah berada di tingkat tertinggi.</p>
        @endif
    </section>

    <section>
        <h2 class="mb-3 text-lg font-semibold text-forest">Riwayat Poin</h2>

        @forelse ($events as $e)
            <a href="{{ route('reports.show', $e->damage_report_id) }}"
               class="mb-2 flex items-center justify-between gap-3 rounded-xl bg-mint px-4 py-3 text-sm hover:bg-mint-200">
                <span>
                    <span class="block font-semibold">{{ $e->reason }}</span>
                    <span class="block text-xs">
                        Laporan #{{ $e->damage_report_id }} &bull; {{ $e->report?->site?->name }}
                        &bull; {{ $e->updated_at->format('d/m/Y H:i') }}
                    </span>
                </span>
                <span class="shrink-0 text-base font-bold {{ $e->points >= 0 ? 'text-forest' : 'text-red-700' }}">
                    {{ $e->points > 0 ? '+' : '' }}{{ $e->points }}
                </span>
            </a>
        @empty
            <p class="rounded-xl bg-mint px-4 py-3 text-sm">Belum ada riwayat poin.</p>
        @endforelse

        {{ $events->links() }}
    </section>

    <section class="rounded-2xl bg-mint p-6">
        <h2 class="mb-2 text-lg font-semibold text-forest">Cara Poin Dihitung</h2>
        <ul class="space-y-1 text-sm">
            @foreach ($rules as [$outcome, $pts, $label])
                <li class="flex justify-between gap-3">
                    <span>{{ $label }}</span>
                    <span class="font-semibold {{ $pts >= 0 ? 'text-forest' : 'text-red-700' }}">{{ $pts > 0 ? '+' : '' }}{{ $pts }}</span>
                </li>
            @endforeach
        </ul>
        <p class="mt-3 text-xs">Jika keputusan berubah, poin laporan tersebut ikut berubah. Poin tidak pernah ditumpuk dua kali untuk laporan yang sama.</p>
    </section>
</div>
@endsection
