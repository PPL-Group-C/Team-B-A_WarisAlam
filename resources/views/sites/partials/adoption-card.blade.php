{{-- Sprint 2 (Raihan): PBI-37 adopsi, PBI-38 check-in GPS, PBI-39 Site Guardian --}}
@php
    $user = $adoption['user'];
    $adopted = $adoption['adopted'];
    $progress = $adoption['progress'];
    $radius = \App\Support\Geo::formatDistance($adoption['radius']);
    $guardians = $adoption['guardians'];
    $lastCheckIn = $adoption['lastCheckIn'];
    $adoptionErrors = $errors->getBag('adoption');
@endphp

<section id="adopsi" aria-labelledby="adopsi-title" data-testid="adoption-card"
         class="scroll-mt-4 rounded-2xl bg-white p-5 shadow-sm ring-1 ring-forest/10">
    <h2 id="adopsi-title" class="mb-3 flex items-center gap-2 text-sm font-semibold text-forest">
        <i data-lucide="heart-handshake" class="h-4 w-4"></i>Adopsi &amp; Check-in
    </h2>

    @if (session('badge_awarded'))
        <p role="status" data-testid="badge-awarded"
           class="mb-3 flex items-start gap-2 rounded-lg bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">
            <i data-lucide="shield-check" class="mt-0.5 h-4 w-4 shrink-0"></i>{{ session('badge_awarded') }}
        </p>
    @endif
    @if (session('adoption_status'))
        <p role="status" data-testid="adoption-status"
           class="mb-3 flex items-start gap-2 rounded-lg bg-mint px-3 py-2 text-xs text-forest">
            <i data-lucide="circle-check" class="mt-0.5 h-4 w-4 shrink-0"></i>{{ session('adoption_status') }}
        </p>
    @endif
    @if ($adoptionErrors->any())
        <p role="alert" data-testid="adoption-error"
           class="mb-3 flex items-start gap-2 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700 ring-1 ring-red-200">
            <i data-lucide="circle-alert" class="mt-0.5 h-4 w-4 shrink-0"></i>{{ $adoptionErrors->first() }}
        </p>
    @endif

    @if (! $user)
        {{-- Tamu --}}
        <p class="text-xs leading-relaxed">
            Adopsi situs ini untuk mengikuti kondisinya, lalu check-in dengan GPS setiap kali berkunjung.
        </p>
        @if ($adoption['signInUrl'])
            <a href="{{ $adoption['signInUrl'] }}"
               class="mt-3 flex w-full items-center justify-center gap-2 rounded-lg border border-forest px-4 py-2.5 text-sm font-semibold text-forest hover:bg-mint">
                <i data-lucide="log-in" class="h-4 w-4"></i>Masuk untuk Mengadopsi
            </a>
        @endif
    @elseif (! $adopted)
        {{-- PBI-37: belum mengadopsi --}}
        <p class="text-xs leading-relaxed">
            Adopsi situs ini untuk mengikuti kondisinya. Setelah mengadopsi, kamu bisa check-in dengan GPS saat berkunjung.
        </p>
        <form method="POST" action="{{ route('sites.adopt', $site) }}" class="mt-3">
            @csrf
            <button type="submit" data-testid="adopt-button"
                    class="flex w-full items-center justify-center gap-2 rounded-lg border border-forest px-4 py-2.5 text-sm font-semibold text-forest hover:bg-mint">
                <i data-lucide="heart-handshake" class="h-4 w-4"></i>Adopsi Situs Ini
            </button>
        </form>
    @else
        {{-- PBI-37: sudah mengadopsi --}}
        <p class="flex items-center gap-2 rounded-lg bg-mint px-3 py-2 text-xs text-forest" data-testid="adopted-since">
            <i data-lucide="heart" class="h-4 w-4 fill-current"></i>
            <span><b>Kamu mengadopsi situs ini</b> sejak {{ $adopted->created_at->locale('id')->translatedFormat('j F Y') }}</span>
        </p>

        {{-- PBI-38: check-in GPS --}}
        <div class="mt-4" x-data="siteCheckIn(@js($adoption['checkedInToday']))">
            <form x-ref="form" method="POST" action="{{ route('sites.check-in', $site) }}" @submit.prevent="locate">
                @csrf
                <input type="hidden" name="latitude" x-ref="latitude">
                <input type="hidden" name="longitude" x-ref="longitude">
                <input type="hidden" name="accuracy" x-ref="accuracy">
                <button type="submit" data-testid="check-in-button" :disabled="busy || done" @disabled($adoption['checkedInToday'])
                        class="flex w-full items-center justify-center gap-2 rounded-lg bg-forest px-4 py-2.5 text-sm font-semibold text-white hover:bg-forest-700 disabled:cursor-not-allowed disabled:opacity-60">
                    <i data-lucide="map-pin-check" class="h-4 w-4"></i>
                    <span x-text="busy ? 'Membaca lokasi GPS…' : (done ? 'Sudah Check-in Hari Ini' : 'Check-in di Lokasi')">
                        {{ $adoption['checkedInToday'] ? 'Sudah Check-in Hari Ini' : 'Check-in di Lokasi' }}
                    </span>
                </button>
            </form>
            <p x-show="error" x-text="error" x-cloak role="alert" class="mt-2 text-xs text-red-700"></p>
            <p class="mt-2 text-[11px] leading-relaxed">
                Check-in hanya sah dalam radius <b data-testid="checkin-radius">{{ $radius }}</b> dari titik situs, sekali per hari.
            </p>

            <dl class="mt-3 grid grid-cols-2 gap-2 text-center">
                <div class="rounded-lg bg-mint px-2 py-2">
                    <dt class="text-[10px] uppercase tracking-wide">Check-in Kamu</dt>
                    <dd class="text-lg font-bold text-forest" data-testid="my-checkins">{{ $adoption['checkInCount'] }}</dd>
                </div>
                <div class="rounded-lg bg-mint px-2 py-2">
                    <dt class="text-[10px] uppercase tracking-wide">Terakhir</dt>
                    <dd class="pt-1 text-xs font-semibold text-forest">
                        {{ $lastCheckIn ? $lastCheckIn->created_at->locale('id')->diffForHumans(['options' => \Carbon\CarbonInterface::JUST_NOW]) : 'Belum pernah' }}
                    </dd>
                </div>
            </dl>
        </div>
    @endif

    {{-- PBI-39: progres Site Guardian untuk warga yang masuk --}}
    @if ($progress)
        <div class="mt-4 border-t border-forest/10 pt-4" data-testid="guardian-progress">
            @if ($progress['earned'])
                <p class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">
                    <i data-lucide="shield-check" class="h-4 w-4"></i>Kamu adalah Site Guardian situs ini
                </p>
            @else
                <p class="text-xs font-semibold text-forest">Menuju badge Site Guardian</p>
                <p class="mt-0.5 text-[11px]">Penuhi salah satu syarat di bawah ini.</p>
                @foreach ([
                    ['Check-in', $progress['checkins'], $progress['min_checkins']],
                    ['Laporan terverifikasi', $progress['reports'], $progress['min_reports']],
                ] as [$label, $value, $target])
                    <div class="mt-2">
                        <div class="flex justify-between text-[11px]">
                            <span>{{ $label }}</span>
                            <span class="font-semibold">{{ min($value, $target) }}/{{ $target }}</span>
                        </div>
                        <div class="mt-1 h-1.5 rounded-full bg-mint">
                            <div class="h-1.5 rounded-full bg-amber-500" style="width: {{ min(100, $value / $target * 100) }}%"></div>
                        </div>
                    </div>
                @endforeach
            @endif
        </div>
    @endif

    @if ($adopted)
        <div class="mt-4 flex items-center justify-between gap-2 border-t border-forest/10 pt-3 text-xs">
            <a href="{{ route('adoptions.index') }}" class="font-semibold text-forest hover:underline">Situs adopsiku &rarr;</a>
            <form method="POST" action="{{ route('sites.unadopt', $site) }}"
                  onsubmit="return confirm('Berhenti mengadopsi situs ini? Riwayat check-in dan badge tetap tersimpan.')">
                @csrf
                @method('DELETE')
                <input type="hidden" name="redirect" value="site">
                <button type="submit" data-testid="unadopt-button" class="text-red-700 hover:underline">Berhenti Adopsi</button>
            </form>
        </div>
    @endif
</section>

{{-- PBI-39: daftar Site Guardian situs ini --}}
<section aria-labelledby="guardian-title" data-testid="guardian-list"
         class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-forest/10">
    <h2 id="guardian-title" class="mb-3 flex items-center justify-between gap-2 text-sm font-semibold text-forest">
        <span class="flex items-center gap-2"><i data-lucide="shield-check" class="h-4 w-4"></i>Site Guardian</span>
        <span class="rounded-full bg-mint px-2 py-0.5 text-xs">{{ $guardians->count() }}</span>
    </h2>

    @forelse ($guardians as $badge)
        <p class="flex items-center gap-2 py-1 text-xs">
            <span class="grid h-7 w-7 place-items-center rounded-full bg-amber-100 text-amber-700"><i data-lucide="shield" class="h-3.5 w-3.5"></i></span>
            <span class="min-w-0">
                <span class="block truncate font-semibold">{{ $badge->user?->name ?? 'Warga' }}</span>
                <span class="block text-[11px]">{{ $badge->reasonLabel() }} &middot; sejak {{ $badge->awarded_at->locale('id')->translatedFormat('j M Y') }}</span>
            </span>
        </p>
    @empty
        <p class="text-xs leading-relaxed">
            Belum ada Site Guardian di situs ini. Badge diberikan setelah
            {{ config('adoption.guardian.min_checkins') }} kali check-in atau
            {{ config('adoption.guardian.min_verified_reports') }} laporan terverifikasi di situs ini.
        </p>
    @endforelse
</section>

@push('scripts')
<script>
    // PBI-38: ambil posisi GPS dari browser, lalu kirim ke server untuk dicek radiusnya.
    function siteCheckIn(done) {
        const messages = {
            1: 'Izin lokasi ditolak. Izinkan akses lokasi di browser lalu coba lagi.',
            2: 'Lokasi tidak dapat dibaca. Pastikan GPS aktif.',
            3: 'Waktu membaca lokasi habis. Coba lagi di tempat terbuka.',
        };

        return {
            busy: false,
            done,
            error: '',
            locate() {
                if (this.busy || this.done) return;
                if (!('geolocation' in navigator)) {
                    this.error = 'Browser ini tidak mendukung GPS.';
                    return;
                }

                this.busy = true;
                this.error = '';
                navigator.geolocation.getCurrentPosition((position) => {
                    this.$refs.latitude.value = position.coords.latitude;
                    this.$refs.longitude.value = position.coords.longitude;
                    this.$refs.accuracy.value = Math.round(position.coords.accuracy ?? 0);
                    this.$refs.form.submit();
                }, (failure) => {
                    this.busy = false;
                    this.error = messages[failure.code] ?? 'Lokasi tidak dapat dibaca.';
                }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
            },
        };
    }
</script>
@endpush
