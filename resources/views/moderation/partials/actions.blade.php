@php
    use App\Enums\ReportStatus;
    use App\Support\ReportPresenter;

    // Laporan milik moderator sendiri harus diperiksa moderator lain.
    $isOwnReport = $isOwnReport ?? false;
    $canApprove = ! $isOwnReport && in_array(ReportStatus::Verified, $allowedTransitions, true);
    $canReject = ! $isOwnReport && in_array(ReportStatus::Rejected, $allowedTransitions, true);
    $canResolve = in_array(ReportStatus::Resolved, $allowedTransitions, true);
    $code = ReportPresenter::code($report->id);
    $titles = collect(ReportPresenter::SEVERITY_TITLES)->map(fn ($t, $l) => "Level {$l}: {$t}");
@endphp

{{-- ===== Penilaian moderator + Setujui / Tolak ===== --}}
<section aria-labelledby="review-title"
         x-data="{
            severity: {{ (int) old('severity', $report->severity ?? 0) }},
            titles: @js($titles),
            reason: @js(old('rejection_reason', '')),
            confirmApprove: false,
            rejectOpen: @js($errors->has('rejection_reason')),
         }">
    <form method="POST" action="{{ route('moderation.approve', $report) }}" data-testid="review-form">
        @csrf
        <input type="hidden" name="return_query" value="{{ $returnQuery }}">

        <h3 id="review-title" class="mb-3 flex items-center gap-2 font-bold">
            <i data-lucide="sliders-horizontal" class="h-5 w-5 text-forest"></i> Penilaian Moderator
        </h3>

        <fieldset @disabled(! $canApprove) class="disabled:opacity-60">
            <legend class="sr-only">Tingkat Kerusakan Menurut Moderator</legend>
            <div class="grid gap-4 sm:grid-cols-2">
                {{-- Kiri: pilihan tingkat kerusakan (Figma "Severity Adjustment Pills") --}}
                <div>
                    <p class="mb-1.5 text-[13px] font-bold text-ink">Tingkat Kerusakan Menurut Moderator:</p>
                    <div class="inline-flex gap-1 rounded-lg bg-mint p-1">
                        @foreach (range(1, 5) as $level)
                            <label class="cursor-pointer">
                                <input type="radio" name="severity" value="{{ $level }}" x-model.number="severity" class="peer sr-only"
                                       @checked((int) old('severity', $report->severity) === $level)>
                                <span class="block min-w-[3.25rem] rounded px-2.5 pb-2 pt-1.5 text-center font-semibold transition peer-checked:bg-forest peer-checked:font-bold peer-checked:text-white peer-checked:shadow peer-focus-visible:ring-2 peer-focus-visible:ring-forest
                                             {{ $level === 5 ? 'font-bold text-danger' : 'text-ink-soft' }}">
                                    <span class="block text-[11px] leading-[14px]">L{{ $level }}</span>
                                    <span class="block text-[10px] leading-[14px]">{{ ReportPresenter::severityShort($level) }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-1.5 text-xs text-ink-muted" x-text="titles[severity] ?? ''">{{ $titles[$report->severity] ?? '' }}</p>
                    @error('severity') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                </div>

                {{-- Kanan: tingkat kerusakan asli dari pelapor. --}}
                <div>
                    <p class="mb-1.5 text-[13px] font-bold text-ink">Tingkat Kerusakan Menurut Pelapor:</p>
                    @php $submitted = $report->severity_original ?? $report->severity; @endphp
                    <div class="rounded-lg bg-mint px-4 py-2.5 text-xs text-ink" data-testid="submitted-severity">
                        {{ ReportPresenter::severityLabel($submitted) }}
                    </div>
                    <p class="mt-1.5 text-xs text-ink-muted">
                        @if ($report->severity_original !== null && $report->severity_original !== $report->severity)
                            Telah diubah oleh moderator menjadi Level {{ $report->severity }}.
                        @else
                            Nilai dari pelapor tetap disimpan apabila moderator mengubah tingkat kerusakan.
                        @endif
                    </p>
                </div>
            </div>

            <label for="moderator_note" class="mb-1.5 mt-4 block text-[13px] font-bold text-ink">Catatan untuk Instansi Penanggung Jawab: <span class="font-normal text-ink-muted">(opsional)</span></label>
            <textarea id="moderator_note" name="moderator_note" rows="4" maxlength="2000"
                      placeholder="Contoh: coretan cat semprot ditemukan pada arca; disarankan pembersihan dengan pelarut yang tidak merusak batu."
                      class="w-full rounded-xl border-0 bg-mint p-3 text-xs leading-relaxed text-ink shadow-sm outline-none focus:ring-2 focus:ring-forest">{{ old('moderator_note') }}</textarea>
            @error('moderator_note') <p class="mt-1 text-xs text-red-700">{{ $message }}</p> @enderror
        </fieldset>

        {{-- Tombol keputusan (Figma: "Decision Action Console") --}}
        <div class="mt-4 flex flex-col gap-2 rounded-xl bg-mint p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <button type="button" @click="rejectOpen = true" @disabled(! $canReject) data-action="reject"
                    class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-mint-100 px-4 py-2.5 text-[13px] font-bold text-danger hover:bg-danger-bg disabled:cursor-not-allowed disabled:opacity-50">
                <i data-lucide="ban" class="h-4 w-4"></i> Tolak Laporan
            </button>
            <div class="flex flex-col gap-1 sm:flex-row sm:items-center">
                @if ($canReject)
                    <a href="#tandai-duplikat" @click.prevent="$dispatch('open-duplicate')"
                       class="inline-flex items-center justify-center gap-2 rounded-lg bg-leaf px-4 py-2.5 text-[13px] font-bold text-sage hover:bg-leaf/70">
                        <i data-lucide="copy" class="h-4 w-4"></i> Tandai Duplikat{{ $candidates->isNotEmpty() ? ' '.ReportPresenter::code($candidates->first()['report']->id) : '' }}
                    </a>
                @endif
                <button type="button" @click="confirmApprove = true" @disabled(! $canApprove) data-action="approve"
                        class="inline-flex items-center justify-center gap-2 rounded-lg bg-forest px-5 py-2.5 text-[13px] font-bold text-white shadow-md hover:bg-forest-700 disabled:cursor-not-allowed disabled:opacity-50">
                    <i data-lucide="send" class="h-4 w-4"></i> Setujui Laporan
                </button>
            </div>
        </div>
        @if ($isOwnReport)
            <p class="mt-2 flex items-start gap-1.5 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800" role="note" data-testid="own-report-notice">
                <i data-lucide="user-x" class="mt-0.5 h-3.5 w-3.5 shrink-0"></i>
                Ini laporan Anda sendiri. Laporan harus diperiksa moderator lain.
            </p>
        @elseif (! ($canApprove || $canReject))
            <p class="mt-2 text-xs text-[#0f2a1d]/60">Tombol Setujui dan Tolak hanya tersedia untuk laporan berstatus "Menunggu Verifikasi".</p>
        @endif

        {{-- Modal konfirmasi setujui --}}
        <div x-cloak x-show="confirmApprove" x-transition.opacity @keydown.escape.window="confirmApprove = false"
             class="fixed inset-0 z-40 grid place-items-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="approve-title">
            <div @click.outside="confirmApprove = false" class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
                <h4 id="approve-title" class="text-lg font-bold text-forest">Setujui laporan {{ $code }}?</h4>
                <p class="mt-2 text-sm">Status akan berubah menjadi <strong>Terverifikasi</strong> dengan tingkat kerusakan
                    <strong x-text="'Level ' + severity"></strong>. Laporan selanjutnya diteruskan ke instansi.</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="confirmApprove = false" class="rounded-lg px-4 py-2 text-sm hover:bg-mint">Batal</button>
                    <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest-700">Ya, Setujui</button>
                </div>
            </div>
        </div>

        {{-- Modal alasan penolakan (memakai catatan moderator di atas) --}}
        <div x-cloak x-show="rejectOpen" x-transition.opacity @keydown.escape.window="rejectOpen = false"
             class="fixed inset-0 z-40 grid place-items-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="reject-title">
            <div @click.outside="rejectOpen = false" class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
                <h4 id="reject-title" class="text-lg font-bold text-red-700">Tolak laporan {{ $code }}</h4>
                <label for="rejection_reason" class="mb-1 mt-3 block text-sm font-semibold">Alasan penolakan <span class="text-red-700">*</span></label>
                <textarea id="rejection_reason" name="rejection_reason" rows="4" maxlength="1000" x-model="reason"
                          placeholder="Jelaskan alasan penolakan. Alasan ini akan dibaca oleh pelapor."
                          class="w-full rounded-xl border border-red-200 p-3 text-sm outline-none focus:ring-2 focus:ring-red-500"></textarea>
                <div class="mt-1 flex justify-between text-xs">
                    <span class="text-red-700">@error('rejection_reason'){{ $message }}@enderror</span>
                    <span :class="reason.trim().length < 10 ? 'text-red-700' : 'text-[#0f2a1d]/60'"
                          x-text="reason.trim().length + ' karakter (minimal 10)'"></span>
                </div>
                <p class="mt-2 text-xs text-[#0f2a1d]/60">Alasan akan disimpan dan ditampilkan kepada pelapor. Catatan moderator (jika diisi) juga disimpan.</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="rejectOpen = false" class="rounded-lg px-4 py-2 text-sm hover:bg-mint">Batal</button>
                    <button type="submit" formaction="{{ route('moderation.reject', $report) }}" :disabled="reason.trim().length < 10"
                            class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50">
                        Tolak Laporan
                    </button>
                </div>
            </div>
        </div>
    </form>
</section>

{{-- ===== Konfirmasi Selesai (hanya status in_progress) ===== --}}
@if ($canResolve)
    <section x-data="{ confirmResolve: false, files: [] }" class="rounded-xl border border-forest/15 p-4" aria-labelledby="resolve-title">
        <form method="POST" action="{{ route('moderation.resolve', $report) }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="return_query" value="{{ $returnQuery }}">
            <h3 id="resolve-title" class="flex items-center gap-2 font-bold"><i data-lucide="flag" class="h-5 w-5 text-forest"></i> Konfirmasi Penyelesaian</h3>
            <p class="mt-1 text-xs text-[#0f2a1d]/60">Instansi sedang menangani laporan ini. Lakukan konfirmasi apabila tindak lanjut telah terbukti selesai. Aturannya sama dengan instansi: wajib catatan dan foto bukti.</p>
            <label for="resolution_note" class="mb-1 mt-3 block text-sm font-semibold">Catatan penyelesaian <span class="text-red-700">*</span></label>
            <textarea id="resolution_note" name="resolution_note" rows="3" maxlength="2000"
                      aria-describedby="resolution_note_public"
                      placeholder="Contoh: foto setelah penanganan dari BPK menunjukkan coretan telah dibersihkan."
                      class="w-full rounded-xl border border-forest/15 p-3 text-sm outline-none focus:ring-2 focus:ring-forest">{{ old('resolution_note') }}</textarea>
            <p id="resolution_note_public" class="mt-1 text-xs text-[#0f2a1d]/60">Catatan ini akan tampil di halaman publik laporan. Jangan isi informasi internal.</p>
            @error('resolution_note') <p class="mt-1 text-xs text-red-700">{{ $message }}</p> @enderror

            <label for="resolve_evidence_photos" class="mb-1 mt-3 block text-sm font-semibold">Foto bukti penyelesaian <span class="text-red-700">*</span></label>
            <input id="resolve_evidence_photos" name="evidence_photos[]" type="file" multiple accept="image/jpeg,image/png"
                   @change="files = Array.from($event.target.files).map(f => f.name)"
                   class="block w-full cursor-pointer rounded-xl border border-dashed border-forest/30 bg-white px-3 py-2.5 text-xs file:mr-3 file:rounded-lg file:border-0 file:bg-mint file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-forest">
            <p class="mt-1 text-xs text-[#0f2a1d]/60">Format JPG atau PNG, maksimal 5 foto, masing-masing maksimal 10 MB.</p>
            <template x-if="files.length > 0">
                <ul class="mt-2 flex flex-wrap gap-1.5 text-[11px]" data-testid="resolve-selected-files">
                    <template x-for="(name, index) in files" :key="index + '-' + name">
                        <li class="rounded-full bg-mint px-2.5 py-0.5 font-medium text-forest" x-text="name"></li>
                    </template>
                </ul>
            </template>
            @error('evidence_photos') <p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p> @enderror
            @error('evidence_photos.*') <p class="mt-1 text-xs text-red-700" role="alert">{{ $message }}</p> @enderror
            <div class="mt-3 flex justify-end">
                <button type="button" @click="confirmResolve = true" data-action="resolve"
                        class="inline-flex items-center gap-2 rounded-lg bg-forest px-5 py-2.5 text-sm font-semibold text-white hover:bg-forest-700">
                    <i data-lucide="check-check" class="h-4 w-4"></i> Konfirmasi Selesai
                </button>
            </div>

            <div x-cloak x-show="confirmResolve" x-transition.opacity @keydown.escape.window="confirmResolve = false"
                 class="fixed inset-0 z-40 grid place-items-center bg-black/50 p-4" role="dialog" aria-modal="true">
                <div @click.outside="confirmResolve = false" class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
                    <h4 class="text-lg font-bold text-forest">Konfirmasi penyelesaian laporan {{ $code }}?</h4>
                    <p class="mt-2 text-sm">Status akan berubah menjadi <strong>Selesai</strong> dan tidak dapat diubah lagi.</p>
                    <div class="mt-5 flex justify-end gap-2">
                        <button type="button" @click="confirmResolve = false" class="rounded-lg px-4 py-2 text-sm hover:bg-mint">Batal</button>
                        <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-semibold text-white">Ya, Selesai</button>
                    </div>
                </div>
            </div>
        </form>
    </section>
@endif
