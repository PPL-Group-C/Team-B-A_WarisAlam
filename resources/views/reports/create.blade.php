@extends('layouts.app')

@section('title', 'Lapor Kerusakan — WarisAlam')

@push('head')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/exifr@7.1.3/dist/lite.umd.js"></script>
@endpush

@section('content')
<form method="POST" action="{{ $draft ? route('reports.update', $draft) : route('reports.store') }}" enctype="multipart/form-data"
      x-data="reportForm(@js($initial))"
      @keydown.enter="if ($event.target.tagName === 'INPUT') $event.preventDefault()"
      class="mx-auto max-w-3xl space-y-6">
    @csrf
    @if ($draft)
        @method('PUT')
    @endif
    <template x-for="id in removed" :key="id">
        <input type="hidden" name="remove_photos[]" :value="id">
    </template>
        <input type="hidden" name="latitude" :value="lat">
        <input type="hidden" name="longitude" :value="lng">
        <input type="hidden" name="gps_accuracy_m" :value="accuracy">
        <input type="hidden" name="location_source" :value="locationSource">
    @if (session('status'))
        <div class="rounded-lg bg-forest px-5 py-3 text-sm text-white" role="status">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800" role="alert">
            <p class="mb-1 font-semibold">Laporan belum bisa disimpan:</p>
            <ul class="list-disc pl-5">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div>
        <h1 class="wa-title">Lapor Kerusakan</h1>
        <p class="wa-lead">Isi empat bagian di bawah. Belum selesai? Simpan sebagai draf dan lanjutkan nanti.</p>
    </div>

    {{-- Progress: each step jumps to its section. --}}
    <nav aria-label="Langkah laporan" class="sticky top-16 z-[1100] -mx-1 rounded-xl border border-line bg-white p-1.5 shadow-sm">
        <ol class="grid grid-cols-4 gap-1">
            <template x-for="(s, i) in steps" :key="i">
                <li>
                    <a :href="`#bagian-${i + 1}`" :aria-current="s.state === 'current' ? 'step' : null"
                       class="flex min-h-11 items-center justify-center gap-2 rounded-lg px-2 hover:bg-mint sm:justify-start"
                       :class="s.state === 'current' && 'bg-mint'">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full text-sm font-semibold"
                              :class="s.state === 'todo' ? 'bg-mint-200 text-forest' : 'bg-forest text-white'"
                              x-text="s.state === 'done' ? '✓' : i + 1"></span>
                        <span class="sr-only text-sm font-semibold sm:not-sr-only" x-text="s.title"></span>
                    </a>
                </li>
            </template>
        </ol>
    </nav>

    {{-- Bagian 1 --}}
    <section id="bagian-1" class="wa-card scroll-mt-36">
        <x-section-bar icon="map-pin" title="1. Situs dan lokasi"></x-section-bar>

        <label for="site-search" class="wa-label">Situs yang rusak <span class="text-red-600">*</span></label>
        <div class="relative" @click.outside="siteOpen = false">
            <i data-lucide="search" class="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-forest"></i>
            <input id="site-search" type="text" x-model="siteQuery" autocomplete="off"
                   @focus="siteOpen = true" @input="siteOpen = true; siteId = null"
                   placeholder="Ketik nama situs…"
                   class="wa-field !pl-11">
            <input type="hidden" name="heritage_site_id" :value="siteId">
            <ul x-show="siteOpen && filteredSites.length" x-cloak
                class="absolute z-20 mt-1 w-full overflow-hidden rounded-lg bg-white shadow-lg ring-1 ring-forest/10">
                <template x-for="s in filteredSites" :key="s.id">
                    <li><button type="button" @click="pickSite(s)" class="block w-full px-4 py-3 text-left hover:bg-mint" x-text="s.name"></button></li>
                </template>
            </ul>
        </div>
        <p class="wa-meta mt-1.5" x-show="site" x-cloak>
            Nomor registrasi: <span class="text-forest" x-text="site?.registration_id"></span>
            <span x-text="site?.heritage_note ? `(${site.heritage_note})` : ''"></span>
        </p>

        <div class="mt-5 space-y-3">
            <p class="wa-label !mb-0">Titik kerusakan</p>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <button type="button" @click="locate()"
                        class="wa-btn wa-btn--outline">
                    <i data-lucide="locate-fixed" class="h-4 w-4"></i>Pakai Lokasi Saya
                </button>
                <p class="flex items-center gap-2 text-sm">
                    <span class="h-2 w-2 rounded-full" :class="gps.dot"></span><span x-text="gps.text"></span>
                </p>
            </div>

            <div class="relative isolate overflow-hidden rounded-lg">
                <div x-ref="map" class="h-72 w-full bg-white"></div>
                <div class="absolute left-3 top-3 z-[1000] flex gap-1 rounded-md bg-white p-1 text-xs shadow">
                    <button type="button" @click="basemap = 'sat'" class="rounded px-2.5 py-1.5 font-medium"
                            :class="basemap === 'sat' ? 'bg-forest text-white' : ''">Satelit</button>
                    <button type="button" @click="basemap = 'topo'" class="rounded px-2.5 py-1.5 font-medium"
                            :class="basemap === 'topo' ? 'bg-forest text-white' : ''">Peta</button>
                </div>
                <div class="absolute right-3 top-3 z-[1000] flex flex-col gap-1">
                    <button type="button" @click="zoom(1)" aria-label="Perbesar" class="grid h-9 w-9 place-items-center rounded-md bg-white shadow"><i data-lucide="plus" class="h-4 w-4"></i></button>
                    <button type="button" @click="zoom(-1)" aria-label="Perkecil" class="grid h-9 w-9 place-items-center rounded-md bg-white shadow"><i data-lucide="minus" class="h-4 w-4"></i></button>
                </div>
                <p class="absolute inset-x-3 bottom-3 z-[1000] flex justify-between rounded bg-white/90 px-3 py-1.5 text-xs">
                    <span x-text="site ? `Situs: ${site.name}` : 'Pilih situs untuk memusatkan peta'" class="truncate"></span>
                    <span class="shrink-0 font-semibold text-forest">Ketuk peta untuk menandai</span>
                </p>
            </div>

            <p class="wa-meta">Koordinat: <span class="font-semibold text-ink" x-text="coordLabel"></span><span x-show="accuracy" x-text="`, akurasi ±${accuracy} meter`"></span></p>
        </div>
    </section>

    {{-- Bagian 2 --}}
    <section id="bagian-2" class="wa-card scroll-mt-36">
        <x-section-bar icon="images" title="2. Foto kerusakan">
            <span x-text="`${photos.length} dari 5 foto`"></span>
        </x-section-bar>

        <label class="flex cursor-pointer flex-col items-center gap-2 rounded-2xl border-2 border-dashed border-[#b9c7bd] bg-[#f6f8f6] px-6 py-8 text-center hover:border-forest transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-forest"
               :class="dragging && 'ring-2 ring-forest'"
               @dragover.prevent="dragging = true" @dragleave="dragging = false"
               @drop.prevent="dragging = false; addFiles($event.dataTransfer.files)">
            <span class="grid h-12 w-12 place-items-center rounded-full bg-mint-200 text-forest"><i data-lucide="camera" class="h-6 w-6"></i></span>
            <span class="text-base font-semibold text-forest">Pilih atau ambil foto</span>
            <span class="wa-meta">JPG atau PNG, maksimal 5 foto, masing-masing 10 MB. Lokasi di dalam foto membantu moderator memeriksa laporan.</span>
            <input x-ref="picker" type="file" name="photos[]" multiple accept="image/jpeg,image/png" class="sr-only"
                   @change="addFiles($event.target.files)">
        </label>
        <p class="mt-2 text-sm text-red-700" x-show="photoError" x-text="photoError" x-cloak></p>

        <div class="mt-4 grid gap-4 md:grid-cols-2">
            <template x-for="(p, i) in photos" :key="p.key">
                <figure class="rounded-2xl border border-line bg-white p-2">
                    <div class="relative overflow-hidden rounded-xl">
                        <img :src="p.url" :alt="p.name" class="h-52 w-full object-cover">
                        <span class="absolute left-2 top-2 flex items-center gap-1.5 rounded-full bg-white/90 px-2.5 py-1 text-xs font-semibold"
                              :class="photoState(p).ok ? 'text-forest' : 'text-red-700'">
                            <span class="h-1.5 w-1.5 rounded-full" :class="photoState(p).ok ? 'bg-forest' : 'bg-red-600'"></span>
                            <span x-text="photoState(p).label"></span>
                        </span>
                        <button type="button" @click="removePhoto(i)" aria-label="Hapus foto"
                                class="absolute right-2 top-2 grid h-11 w-11 place-items-center rounded-full bg-white text-xl text-red-700 shadow">&times;</button>
                        <span class="absolute inset-x-2 bottom-2 rounded bg-black/50 px-2 py-1 text-xs text-white"
                              x-text="p.gps ? `GPS: ${p.gps.latitude.toFixed(6)}, ${p.gps.longitude.toFixed(6)}` : 'GPS: tidak ditemukan di metadata'"></span>
                    </div>
                    <figcaption class="px-1 pb-1 pt-2 text-xs">
                        <span class="flex justify-between gap-2 text-sm font-semibold"><span class="truncate" x-text="p.name"></span><span class="shrink-0 font-normal" x-text="`${p.size} MB`"></span></span>
                        <span class="text-forest" x-text="p.takenAt"></span>
                        <button type="button" x-show="p.gps && !photoState(p).ok" x-cloak
                        @click="setPin(p.gps.latitude, p.gps.longitude, 19, 'exif')"
                        class="mt-1 text-xs font-semibold text-forest underline">Pakai lokasi foto ini</button>
                    </figcaption>
                </figure>
            </template>
        </div>
    </section>

    {{-- Bagian 3 --}}
    <section id="bagian-3" class="wa-card scroll-mt-36">
        <x-section-bar icon="shield-alert" title="3. Jenis dan tingkat kerusakan"></x-section-bar>

        <p class="wa-label">Jenis kerusakan <span class="text-red-600">*</span></p>
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach ($categories as $c)
                <label class="cursor-pointer rounded-xl border p-3.5 transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-forest has-[:focus-visible]:ring-offset-2"
                       :class="category === '{{ $c['value'] }}' ? 'border-forest bg-mint ring-1 ring-forest' : 'border-line bg-white hover:border-forest'">
                    <input type="radio" name="category" value="{{ $c['value'] }}" x-model="category" class="sr-only">
                    <span class="flex items-center gap-2 font-semibold">
                        <span class="grid h-3.5 w-3.5 place-items-center rounded-full border border-current">
                            <span class="h-1.5 w-1.5 rounded-full bg-current" x-show="category === '{{ $c['value'] }}'"></span>
                        </span>
                        <i data-lucide="{{ $c['icon'] }}" class="h-4 w-4"></i>{{ $c['label'] }}
                    </span>
                    <span class="mt-1 block pl-[22px] text-sm text-ink-muted">{{ $c['description'] }}</span>
                </label>
            @endforeach
        </div>

        <div class="mt-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 class="wa-label !mb-0">Seberapa parah?</h3>
                    <p class="wa-meta">Geser dari 1 (ringan) sampai 5 (kritis).</p>
                </div>
                <span class="rounded-full bg-forest px-3 py-1 text-xs font-semibold text-white"
                      x-text="`Skala ${severity}: ${level.name}`"></span>
            </div>

            <input type="range" name="severity" min="1" max="5" step="1" x-model.number="severity"
                   aria-label="Tingkat keparahan" class="mt-5 h-2 w-full cursor-pointer accent-forest">
            <div class="mt-2 hidden grid-cols-5 text-sm sm:grid">
                <template x-for="l in levels" :key="l.value">
                    <span :class="[l.value === severity ? 'font-bold text-forest' : '', l.value === 1 ? 'text-left' : l.value === 5 ? 'text-right' : 'text-center']"
                          x-text="`${l.value} (${l.name})`"></span>
                </template>
            </div>

            <div class="mt-4 flex gap-3 rounded-xl bg-[#f6f8f6] p-4">
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-md bg-mint text-forest"><i data-lucide="triangle-alert" class="h-5 w-5"></i></span>
                <div class="text-sm">
                    <p class="font-semibold" x-text="`Level ${level.value}: ${level.name} (${level.title})`"></p>
                    <p class="mt-1 text-ink-muted" x-text="level.description"></p>
                </div>
            </div>
        </div>
    </section>

    {{-- Bagian 4 --}}
    <section id="bagian-4" class="wa-card scroll-mt-36">
        <x-section-bar icon="notebook-pen" title="4. Cerita dan kirim"></x-section-bar>

        <div class="flex items-baseline justify-between gap-3">
            <label for="description" class="wa-label">Apa yang Anda lihat? <span class="text-red-600">*</span></label>
            <span class="wa-meta" x-text="`${description.length} / 1000`"></span>
        </div>
        <textarea id="description" name="description" x-model="description" rows="4" maxlength="1000"
                  class="wa-field"
                  placeholder="Contoh: Ditemukan coretan spidol permanen pada relief bagian selatan. Terindikasi dilakukan oleh pengunjung pada pagi hari ini."></textarea>
        <p class="wa-meta mt-1.5">Minimal 20 karakter. Saran: tulis bentuk kerusakan, letaknya, dan kapan Anda melihatnya.</p>

        <div class="mt-5 space-y-4 border-t border-line pt-5">
            <label class="flex gap-3">
                <input type="hidden" name="is_anonymous" value="0">
                <input type="checkbox" name="is_anonymous" value="1" x-model="anonymous" class="mt-0.5 h-5 w-5 shrink-0 accent-forest">
                <span><b class="block">Kirim sebagai Laporan Anonim</b>
                    <span class="wa-meta">Nama Anda tidak tampil untuk umum. Moderator, petugas instansi terkait, dan admin tetap bisa melihatnya.</span></span>
            </label>
            <label class="flex gap-3">
                <input type="checkbox" name="declaration" value="1" x-model="declared" class="mt-0.5 h-5 w-5 shrink-0 accent-forest">
                <span><b class="block">Laporan ini benar <span class="text-red-600">*</span></b>
                    <span class="wa-meta">Saya menyatakan isi laporan sesuai dengan yang saya lihat. Laporan yang ditolak mengurangi poin reputasi.</span></span>
            </label>
        </div>
    </section>

    <div class="flex flex-wrap items-center justify-between gap-4 pb-4">
        <button type="submit" name="intent" value="draft"
                class="wa-btn wa-btn--outline">
            <i data-lucide="bookmark" class="h-4 w-4"></i>Simpan Draf
        </button>
        <button type="submit" name="intent" value="submit"
                class="wa-btn">
            Kirim Laporan<i data-lucide="send" class="h-4 w-4"></i>
        </button>
    </div>
</form>
@endsection

@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('reportForm', (cfg) => {
        // Leaflet objects live outside Alpine state: reactive proxies break them.
        let map, marker;
        const tiles = {};
        const rad = Math.PI / 180;
        const meters = (la1, ln1, la2, ln2) => {
            const h = Math.sin((la2 - la1) * rad / 2) ** 2
                + Math.cos(la1 * rad) * Math.cos(la2 * rad) * Math.sin((ln2 - ln1) * rad / 2) ** 2;
            return 12742000 * Math.asin(Math.sqrt(h));
        };
        const old = cfg.old ?? {};

        return {
            sites: cfg.sites,
            levels: cfg.levels,
            siteId: old.heritage_site_id ? Number(old.heritage_site_id) : null,
            siteQuery: '', siteOpen: false,
            lat: old.latitude ?? '', lng: old.longitude ?? '', accuracy: old.gps_accuracy_m ?? '',
            gpsState: 'idle', basemap: 'sat', locationSource: old.location_source ?? '',
            // Photos already saved on the draft have an id and no file.
            photos: cfg.savedPhotos.filter(p => !p.removed).map(p => ({
                key: `saved-${p.id}`, id: p.id, url: p.url, name: p.name,
                bytes: p.bytes, size: (p.bytes / 1048576).toFixed(1), takenAt: p.taken_at ?? '',
                gps: p.latitude === null ? null : { latitude: Number(p.latitude), longitude: Number(p.longitude) },
            })),
            removed: cfg.savedPhotos.filter(p => p.removed).map(p => p.id),
            photoError: '', dragging: false,
            category: old.category ?? '',
            severity: Number(old.severity ?? 3),
            description: old.description ?? '',
            anonymous: old.is_anonymous === '1',
            declared: false,

            get site() { return this.sites.find(s => s.id === this.siteId) ?? null; },
            get level() { return this.levels[this.severity - 1]; },
            get filteredSites() {
                const q = this.siteQuery.toLowerCase();
                return this.sites.filter(s => s.name.toLowerCase().includes(q)).slice(0, 8);
            },
            get coordLabel() {
                if (this.lat === '') return 'Belum dipilih';
                const la = Number(this.lat), ln = Number(this.lng);
                return `${Math.abs(la).toFixed(4)}° ${la < 0 ? 'S' : 'N'}, ${Math.abs(ln).toFixed(4)}° ${ln < 0 ? 'W' : 'E'}`;
            },
            get gps() {
                return {
                    idle: { dot: 'bg-slate-400', text: 'GPS belum diambil' },
                    wait: { dot: 'bg-amber-500', text: 'Mencari sinyal GPS…' },
                    ok: { dot: 'bg-forest', text: 'Sinyal GPS Optimal' },
                    manual: { dot: 'bg-forest', text: 'Pin diatur manual' },
                    exif: { dot: 'bg-forest', text: 'Lokasi dari EXIF foto. Seret pin untuk menyesuaikan' },
                    site: { dot: 'bg-slate-400', text: 'Pin di titik situs. Seret untuk menyesuaikan' },
                    error: { dot: 'bg-red-600', text: 'GPS gagal. Ketuk peta untuk memilih titik.' },
                }[this.gpsState];
            },
            get steps() {
                const done = [!!(this.siteId && this.lat !== ''), this.photos.length > 0, !!this.category,
                              this.description.trim().length >= 20 && this.declared];
                const current = done.indexOf(false);
                return ['Lokasi', 'Foto', 'Kerusakan', 'Kirim'].map((title, i) => ({
                    title,
                    state: done[i] ? 'done' : i === current ? 'current' : 'todo',
                }));
            },

            init() {
                this.siteQuery = this.site?.name ?? '';
                const start = this.lat !== '' ? [Number(this.lat), Number(this.lng)] : [-2.5, 118];

                map = L.map(this.$refs.map, { zoomControl: false }).setView(start, this.lat !== '' ? 17 : 5);
                tiles.sat = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
                    { maxZoom: 19, attribution: 'Tiles &copy; Esri' });
                tiles.topo = L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',
                    { maxZoom: 17, attribution: '&copy; OpenTopoMap, &copy; OpenStreetMap' });
                tiles.sat.addTo(map);

                marker = L.marker(start, { draggable: true })
                    .bindTooltip('Titik Insiden Terpilih', { permanent: true, direction: 'bottom' });
                if (this.lat !== '') marker.addTo(map);

                map.on('click', e => this.setPin(e.latlng.lat, e.latlng.lng, null, 'manual'));
                if (this.locationSource) this.gpsState = this.locationSource === 'gps' ? 'ok' : this.locationSource;
                marker.on('dragend', () => { const p = marker.getLatLng(); this.setPin(p.lat, p.lng, null, 'manual'); });

                this.$watch('basemap', v => {
                    map.removeLayer(v === 'sat' ? tiles.topo : tiles.sat);
                    tiles[v].addTo(map);
                });
                setTimeout(() => map.invalidateSize(), 200);
            },

            setPin(lat, lng, zoom = null, source = 'manual') {
                this.lat = Number(lat).toFixed(6);
                this.lng = Number(lng).toFixed(6);
                this.locationSource = source;
                this.gpsState = source;                 // idle|site|exif|gps|manual
                if (source !== 'gps') this.accuracy = '';
                marker.setLatLng([lat, lng]).addTo(map);
                if (zoom) map.setView([lat, lng], zoom);
            },
            zoom(d) { d > 0 ? map.zoomIn() : map.zoomOut(); },

            pickSite(s) {
                this.siteId = s.id;
                this.siteQuery = s.name;
                this.siteOpen = false;
                this.setPin(Number(s.latitude), Number(s.longitude), 17, 'site');
            },

            locate() {
                if (!navigator.geolocation) { this.gpsState = 'error'; return; }
                this.gpsState = 'wait';
                navigator.geolocation.getCurrentPosition(
                    p => {
                        this.setPin(p.coords.latitude, p.coords.longitude, 18, 'gps');
                        this.accuracy = Math.round(p.coords.accuracy);
                        this.gpsState = 'ok';
                    },
                    () => { this.gpsState = 'error'; },
                    { enableHighAccuracy: true, timeout: 12000 },
                );
            },

            async addFiles(list) {
                this.photoError = '';
                for (const file of Array.from(list)) {
                    if (this.photos.length >= 5) { this.photoError = 'Maksimal 5 foto bukti.'; break; }
                    if (!['image/jpeg', 'image/png'].includes(file.type)) { this.photoError = `${file.name}: format harus JPG atau PNG.`; continue; }
                    if (file.size > 10 * 1048576) { this.photoError = `${file.name}: ukuran melebihi 10 MB.`; continue; }

                    let gps = null;
                    try {
                        const g = await exifr.gps(file);
                        if (g && Number.isFinite(g.latitude) && Number.isFinite(g.longitude)) gps = g;
                    } catch (e) { /* no EXIF */ }

                    this.photos.push({ 
                        key: crypto.randomUUID(), file, gps,
                        url: URL.createObjectURL(file), name: file.name,
                        bytes: file.size, size: (file.size / 1048576).toFixed(1),
                        takenAt: new Date(file.lastModified).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }),
                    });
                    if (gps && ['', 'site'].includes(this.locationSource)) {
                     this.setPin(gps.latitude, gps.longitude, 19, 'exif');
                    }
                }
                this.syncInput();
            },
            removePhoto(i) {
                const photo = this.photos[i];
                if (photo.id) this.removed.push(photo.id);
                else URL.revokeObjectURL(photo.url);
                this.photos.splice(i, 1);
                this.syncInput();
            },
            // Keep the real <input type="file"> in sync so the browser submits exactly these files.
            syncInput() {
                const dt = new DataTransfer();
                this.photos.filter(p => !p.id).forEach(p => dt.items.add(Alpine.raw(p).file));
                this.$refs.picker.files = dt.files;
            },
            // Advisory only: the server re-validates EXIF on submit.
            photoState(p) {
                if (!p.gps) return { ok: false, label: 'Tanpa GPS' };
                if (this.lat === '') return { ok: false, label: 'Pilih titik dulu' };
                const d = meters(p.gps.latitude, p.gps.longitude, Number(this.lat), Number(this.lng));
                return d <= 200 ? { ok: true, label: 'EXIF Valid' } : { ok: false, label: `Jauh dari titik (${Math.round(d)} m)` };
            },
        };
    });
});
</script>
@endpush
