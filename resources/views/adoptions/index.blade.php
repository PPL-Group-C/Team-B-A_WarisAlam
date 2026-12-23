@extends('layouts.app')

@section('title', 'Adopsi & Check-in Saya — WarisAlam')

@section('content')
<header class="mb-6">
    <h1 class="text-2xl font-bold text-forest md:text-3xl">Adopsi &amp; Check-in Saya</h1>
    <p class="mt-1 text-sm">Situs yang kamu adopsi, catatan kunjunganmu, dan badge Site Guardian yang sudah kamu raih.</p>
</header>

@if (session('adoption_status'))
    <p role="status" data-testid="adoption-status" class="mb-4 flex items-center gap-2 rounded-lg bg-mint px-4 py-2.5 text-sm text-forest">
        <i data-lucide="circle-check" class="h-4 w-4"></i>{{ session('adoption_status') }}
    </p>
@endif

<dl class="mb-6 grid grid-cols-3 gap-3 text-center">
    @foreach ([
        ['Situs Diadopsi', $adoptions->count(), 'adopted-count'],
        ['Total Check-in', $totalCheckIns, 'checkin-total'],
        ['Badge Site Guardian', $badges->count(), 'badge-count'],
    ] as [$label, $value, $testid])
        <div class="rounded-2xl bg-white px-3 py-4 shadow-sm ring-1 ring-forest/10">
            <dt class="text-[11px] uppercase tracking-wide">{{ $label }}</dt>
            <dd class="text-2xl font-bold text-forest" data-testid="{{ $testid }}">{{ $value }}</dd>
        </div>
    @endforeach
</dl>

<div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
    {{-- PBI-37: situs yang diikuti --}}
    <section aria-labelledby="adopted-title" class="min-w-0">
        <h2 id="adopted-title" class="mb-3 flex items-center gap-2 text-lg font-semibold text-forest">
            <i data-lucide="heart-handshake" class="h-5 w-5"></i>Situs yang Kamu Adopsi
        </h2>

        <div class="space-y-3">
            @forelse ($adoptions as $adoption)
                @php
                    $site = $adoption->site;
                    $status = \App\Enums\SiteStatus::tryFrom((string) $site->status) ?? \App\Enums\SiteStatus::fromScore((float) $site->threat_score);
                    $visits = $checkIns->get($site->id);
                    $siteProgress = $progress[$site->id];
                @endphp
                <article data-testid="adopted-site" class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-forest/10">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="font-semibold text-forest">
                                <a href="{{ route('sites.show', $site) }}" class="hover:underline">{{ $site->name }}</a>
                            </h3>
                            <p class="text-xs">{{ collect([$site->city, $site->province])->filter()->implode(', ') }}</p>
                            <p class="mt-1 text-[11px]">Diadopsi sejak {{ $adoption->created_at->locale('id')->translatedFormat('j F Y') }}</p>
                        </div>
                        <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold {{ $status->badgeClasses() }}">
                            <span class="h-2 w-2 rounded-full" style="background: {{ $status->color() }}"></span>
                            {{ $status->label() }} &middot; Skor {{ number_format((float) $site->threat_score, 1, ',', '.') }}
                        </span>
                    </div>

                    <dl class="mt-3 grid grid-cols-3 gap-2 text-center text-xs">
                        <div class="rounded-lg bg-mint px-2 py-2">
                            <dt class="text-[10px] uppercase tracking-wide">Check-in</dt>
                            <dd class="text-base font-bold text-forest">{{ (int) ($visits->total ?? 0) }}</dd>
                        </div>
                        <div class="rounded-lg bg-mint px-2 py-2">
                            <dt class="text-[10px] uppercase tracking-wide">Terakhir</dt>
                            <dd class="pt-1 font-semibold text-forest">
                                {{ $visits?->last_at ? \Illuminate\Support\Carbon::parse($visits->last_at)->locale('id')->diffForHumans(['options' => \Carbon\CarbonInterface::JUST_NOW]) : 'Belum pernah' }}
                            </dd>
                        </div>
                        <div class="rounded-lg bg-mint px-2 py-2">
                            <dt class="text-[10px] uppercase tracking-wide">Site Guardian</dt>
                            <dd class="pt-1 font-semibold text-forest">
                                @if ($siteProgress['earned'])
                                    <span class="inline-flex items-center gap-1 text-amber-700"><i data-lucide="shield-check" class="h-3.5 w-3.5"></i>Diraih</span>
                                @else
                                    {{ min($siteProgress['checkins'], $siteProgress['min_checkins']) }}/{{ $siteProgress['min_checkins'] }} check-in
                                @endif
                            </dd>
                        </div>
                    </dl>

                    <div class="mt-3 flex items-center justify-between gap-2 text-xs">
                        <a href="{{ route('sites.show', $site) }}#adopsi" class="font-semibold text-forest hover:underline">Buka situs &amp; check-in &rarr;</a>
                        <form method="POST" action="{{ route('sites.unadopt', $site) }}"
                              onsubmit="return confirm('Berhenti mengadopsi {{ addslashes($site->name) }}?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-700 hover:underline">Berhenti Adopsi</button>
                        </form>
                    </div>
                </article>
            @empty
                <div class="grid place-items-center rounded-2xl border border-dashed border-forest/20 bg-white px-6 py-12 text-center text-sm" data-testid="adoptions-empty">
                    <i data-lucide="heart-handshake" class="mb-2 h-8 w-8 text-forest/50"></i>
                    <p class="font-semibold">Kamu belum mengadopsi situs.</p>
                    <p class="mt-1 text-xs">Pilih situs di peta, buka detailnya, lalu tekan "Adopsi Situs Ini".</p>
                    <a href="{{ url('/map') }}" class="mt-3 rounded-lg bg-forest px-4 py-2 text-xs font-semibold text-white">Jelajahi Peta</a>
                </div>
            @endforelse
        </div>
    </section>

    {{-- PBI-39: badge yang sudah diraih --}}
    <aside>
        <section aria-labelledby="badges-title" class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-forest/10">
            <h2 id="badges-title" class="mb-3 flex items-center gap-2 text-sm font-semibold text-forest">
                <i data-lucide="shield-check" class="h-4 w-4"></i>Badge Site Guardian
            </h2>

            @forelse ($badges as $badge)
                <p class="flex items-center gap-3 py-1.5 text-xs" data-testid="my-badge">
                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-amber-100 text-amber-700"><i data-lucide="shield" class="h-4 w-4"></i></span>
                    <span class="min-w-0">
                        <span class="block font-semibold">{{ $badge->label() }} &middot; {{ $badge->site?->name }}</span>
                        <span class="block text-[11px]">{{ $badge->reasonLabel() }} &middot; {{ $badge->awarded_at->locale('id')->translatedFormat('j F Y') }}</span>
                    </span>
                </p>
            @empty
                <p class="text-xs leading-relaxed">
                    Belum ada badge. Raih Site Guardian di sebuah situs dengan
                    {{ config('adoption.guardian.min_checkins') }} kali check-in atau
                    {{ config('adoption.guardian.min_verified_reports') }} laporan terverifikasi di situs tersebut.
                </p>
            @endforelse
        </section>
    </aside>
</div>
@endsection
