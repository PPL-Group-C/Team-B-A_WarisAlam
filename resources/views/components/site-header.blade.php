{{-- The one header for every page outside the admin panel. Each role sees its own work first; personal pages are in the account menu. --}}
@php
    $user = auth()->user();
    $isAdmin = (bool) $user?->isAdmin();
    $canModerate = Gate::allows('moderate-reports');
    $canHandle = Gate::allows('handle-agency-reports');
    $isStaff = $canModerate || $canHandle;
    $isCitizen = $user && ! $isStaff && Gate::allows('use-citizen-features');

    $menu = array_filter([
        $isAdmin && $canModerate ? ['Admin', route('filament.admin.resources.users.index'), false] : null,
        $canModerate ? ['Moderasi', route('moderation.index'), request()->routeIs('moderation.*') && ! request()->routeIs('moderation.confirmations')] : null,
        $canModerate && ! $isAdmin ? ['Suara Warga', route('moderation.confirmations'), request()->routeIs('moderation.confirmations')] : null,
        $canHandle ? ['Laporan Instansi', route('agency.index'), request()->routeIs('agency.*')] : null,
        $canHandle ? ['Dana Donasi', route('transparency.index'), request()->routeIs('transparency.*')] : null,
        Gate::allows('view-report-statistics') ? ['Statistik', route('filament.admin.pages.dashboard'), false] : null,
        ['Peta Situs', route('map.index'), request()->routeIs('map.*', 'sites.*')],
        $isAdmin ? null : ['Laporan Warga', route('reports.index'), request()->routeIs('reports.index', 'reports.show')],
        $isCitizen ? ['Laporan Saya', route('reports.mine'), request()->routeIs('reports.mine')] : null,
        $isCitizen ? ['Adopsi Saya', route('adoptions.index'), request()->routeIs('adoptions.*')] : null,
    ]);

    $points = (int) $user?->reputation_points;
    $role = match (true) {
        ! $user => null,
        $user->hasRole('superadmin') => 'Superadmin',
        $isAdmin => 'Admin',
        $canModerate => 'Moderator',
        $canHandle => 'Petugas Instansi',
        default => number_format(\App\Support\Reputation::score($points)).' Poin, '.\App\Support\Reputation::tier($points),
    };
@endphp
<header class="wa-header">
    <a href="#isi" class="wa-skip">Langsung ke isi</a>
    <div class="wa-header__bar">
        <a href="{{ url('/') }}" aria-label="WarisAlam, halaman depan"><x-brand /></a>

        <nav class="wa-nav" id="menu-utama" aria-label="Menu utama">
            <ul>
                @foreach ($menu as [$label, $href, $active])
                    <li><a href="{{ $href }}" @if ($active) aria-current="page" @endif>{{ $label }}</a></li>
                @endforeach
            </ul>
        </nav>

        <div class="wa-actions">
            @unless ($isStaff)
                <a href="{{ route('reports.create') }}" class="wa-btn wa-hide-sm">Lapor Kerusakan</a>
            @endunless

            @auth
                <x-notification-bell />
                <details class="wa-account">
                    <summary aria-label="Menu akun">
                        <span class="wa-avatar" aria-hidden="true">{{ str($user->name)->substr(0, 1)->upper() }}</span>
                        <span class="wa-hide-sm">
                            <span class="wa-account__name">{{ $user->name }}</span>
                            <small class="wa-account__role">{{ $role }}</small>
                        </span>
                    </summary>
                    <div class="wa-account__menu">
                        @can('use-citizen-features')
                            <a href="{{ route('filament.admin.auth.profile') }}">Profil</a>
                            @if (! $isStaff)
                                <a href="{{ route('reputation.index') }}">Poin Saya</a>
                            @else
                                <a href="{{ route('reports.create') }}">Lapor Kerusakan</a>
                                <a href="{{ route('reports.mine') }}">Laporan Saya</a>
                                <a href="{{ route('adoptions.index') }}">Adopsi Saya</a>
                            @endif
                        @endcan
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit">Keluar</button>
                        </form>
                    </div>
                </details>
            @else
                <a href="{{ route('filament.admin.auth.login') }}" class="wa-btn wa-btn--outline">Masuk</a>
                <a href="{{ route('filament.admin.auth.register') }}" class="wa-btn wa-btn--outline wa-hide-sm">Daftar</a>
            @endauth

            <button type="button" class="wa-icon-btn wa-menu-btn" aria-label="Buka menu" aria-controls="menu-utama" aria-expanded="false"
                    onclick="this.setAttribute('aria-expanded', document.getElementById('menu-utama').classList.toggle('is-open'))">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
        </div>
    </div>
    <script>
        document.addEventListener('click', (e) => {
            const menu = document.querySelector('.wa-account[open]');
            if (menu && !menu.contains(e.target)) menu.open = false;
        });
        document.addEventListener('keydown', (e) => {
            const menu = document.querySelector('.wa-account[open]');
            if (e.key === 'Escape' && menu) { menu.open = false; menu.querySelector('summary').focus(); }
        });
    </script>
</header>
