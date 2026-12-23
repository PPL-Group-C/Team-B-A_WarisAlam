@props(['width' => 'max-w-6xl px-6'])

{{-- The one menu for every public page. A null link is hidden (other roles only); false means the page does not exist yet. --}}
<nav class="border-t border-[#05452b]/10" aria-label="Menu utama">
    <div class="mx-auto flex {{ $width }} gap-6 text-sm">
        {{-- One row that scrolls sideways on phones, wraps on wider screens. --}}
        <ul class="flex min-w-0 flex-1 gap-x-6 overflow-x-auto sm:flex-wrap">
            @foreach ([
                ['Jelajahi Peta', route('map.index'), request()->routeIs('map.*')],
                ['Lapor Kerusakan', route('reports.create'), request()->routeIs('reports.create')],
                ['Laporan Warga', route('reports.index'), request()->routeIs('reports.index', 'reports.show')],
                ['Detail Situs', route('map.index'), request()->routeIs('sites.*')], // sites are picked on the map
                ['Laporan Saya', route('reports.mine'), request()->routeIs('reports.mine')],
                ['Adopsi & Check-in', route('adoptions.index'), request()->routeIs('adoptions.*')],
                ['Moderasi', Gate::allows('moderate-reports') ? route('moderation.index') : null, request()->routeIs('moderation.*')],
                ['Petugas BPK/BKSDA', Gate::allows('handle-agency-reports') ? route('agency.index') : null, request()->routeIs('agency.*')],
                ['Dana Donasi', Gate::allows('handle-agency-reports') ? route('transparency.index') : null, request()->routeIs('transparency.*')],
                ['Admin & Statistik', Gate::allows('view-report-statistics') ? route('filament.admin.pages.dashboard') : null, false],
            ] as [$label, $href, $active])
                @continue($href === null)
                <li>
                    @if ($href === false)
                        <span class="block cursor-not-allowed whitespace-nowrap border-b-2 border-transparent py-3 text-[#0f2a1d]/60" title="Segera hadir" aria-disabled="true">{{ $label }}</span>
                    @else
                        <a href="{{ $href }}" @if ($active) aria-current="page" @endif
                           class="block whitespace-nowrap border-b-2 py-3 {{ $active ? 'border-[#05452b] font-semibold text-[#05452b]' : 'border-transparent hover:text-[#05452b]' }}">{{ $label }}</a>
                    @endif
                </li>
            @endforeach
        </ul>

        {{-- Outside the list, so it stays in the top right corner when the menu wraps. --}}
        <div class="flex shrink-0 gap-6">
            @auth
                @can('use-citizen-features')
                    <a href="{{ route('filament.admin.auth.profile') }}" class="block whitespace-nowrap py-3 font-semibold text-[#05452b] hover:underline">Profil</a>
                @endcan
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="whitespace-nowrap py-3 font-semibold text-red-700 hover:underline">Keluar</button>
                </form>
            @else
                <a href="{{ route('filament.admin.auth.login') }}" class="block whitespace-nowrap py-3 font-semibold text-[#05452b] hover:underline">Masuk</a>
                <a href="{{ route('filament.admin.auth.register') }}" class="block whitespace-nowrap py-3 font-semibold text-[#05452b] hover:underline">Daftar</a>
            @endauth
        </div>
    </div>
</nav>
