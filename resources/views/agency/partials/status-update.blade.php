@php
    use App\Enums\ReportStatus;
    use App\Support\ReportPresenter;

    $targetStatus = collect([ReportStatus::InProgress, ReportStatus::Resolved])
        ->first(fn (ReportStatus $s) => in_array($s, $allowedTransitions, true));
    $currentStatus = $report->statusEnum();
    $code = ReportPresenter::code($report->id);
    $isResolving = $targetStatus === ReportStatus::Resolved;
@endphp

@if ($targetStatus)
    <section class="rounded-xl border border-forest/15 bg-mint/40 p-4 sm:p-5"
             aria-labelledby="agency-status-title"
             x-data="{
                note: @js(old('note', '')),
                files: [],
                confirmOpen: false,
             }">
        <form method="POST"
              action="{{ route('agency.status.update', $report) }}"
              enctype="multipart/form-data"
              data-testid="agency-status-form">
            @csrf
            <input type="hidden" name="return_query" value="{{ $returnQuery }}">
            <input type="hidden" name="status" value="{{ $targetStatus->value }}">

            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 id="agency-status-title" class="flex items-center gap-2 font-bold text-forest">
                    <i data-lucide="clipboard-check" class="h-5 w-5"></i> Perbarui Status Laporan
                </h3>
                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $targetStatus->badgeClasses() }}" data-testid="next-status-badge">
                    {{ $currentStatus?->label() ?? '-' }} → {{ $targetStatus->label() }}
                </span>
            </div>

            <p class="mt-1 text-xs text-ink-soft">
                @if ($isResolving)
                    Catat hasil penanganan dan unggah minimal 1 foto bukti kondisi terbaru sebelum menutup laporan.
                @else
                    Dokumentasikan langkah awal atau progres lapangan sebelum status laporan diubah menjadi Dalam Penanganan.
                @endif
            </p>

            @error('status')
                <p class="mt-2 text-xs text-danger" role="alert">{{ $message }}</p>
            @enderror

            <div class="mt-4">
                <label for="agency_note" class="mb-1 block text-[13px] font-bold text-ink">
                    Catatan Tindak Lanjut <span class="text-danger">*</span>
                </label>
                <textarea id="agency_note"
                          name="note"
                          rows="3"
                          maxlength="2000"
                          x-model="note"
                          placeholder="{{ $isResolving ? 'Contoh: pembersihan coretan telah selesai dilakukan oleh tim konservasi BPK.' : 'Contoh: tim lapangan telah dijadwalkan untuk inspeksi dan pengamanan awal situs.' }}"
                          aria-describedby="agency_note_public"
                          class="w-full rounded-xl border border-forest/15 bg-white p-3 text-sm outline-none focus:ring-2 focus:ring-forest">{{ old('note') }}</textarea>
                <p id="agency_note_public" data-testid="note-public-hint" class="mt-1 text-xs text-ink-muted">
                    Catatan ini akan tampil di halaman publik laporan. Jangan isi informasi internal.
                </p>
                <div class="mt-1 flex flex-wrap justify-between gap-2 text-xs">
                    <span class="text-danger">@error('note'){{ $message }}@enderror</span>
                    <span :class="note.trim().length < 10 ? 'text-danger' : 'text-ink-muted'"
                          x-text="note.trim().length + ' karakter (minimal 10)'"></span>
                </div>
            </div>

            <div class="mt-4">
                <label for="evidence_photos" class="mb-1 block text-[13px] font-bold text-ink">
                    Foto Bukti {{ $isResolving ? 'Penyelesaian' : 'Penanganan' }}
                    @if ($isResolving)
                        <span class="text-danger">*</span>
                    @else
                        <span class="font-normal text-ink-muted">(opsional)</span>
                    @endif
                </label>
                <input id="evidence_photos"
                       name="evidence_photos[]"
                       type="file"
                       multiple
                       accept="image/jpeg,image/png"
                       @change="files = Array.from($event.target.files).map(f => f.name)"
                       class="block w-full cursor-pointer rounded-xl border border-dashed border-forest/30 bg-white px-3 py-2.5 text-xs text-ink file:mr-3 file:rounded-lg file:border-0 file:bg-mint file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-forest hover:file:bg-mint-200">
                <p class="mt-1 text-xs text-ink-muted">
                    Format JPG atau PNG, maksimal 5 foto, masing-masing maksimal 10 MB.
                </p>
                <template x-if="files.length > 0">
                    <ul class="mt-2 flex flex-wrap gap-1.5 text-[11px]" data-testid="selected-evidence-files">
                        <template x-for="(name, index) in files" :key="index + '-' + name">
                            <li class="rounded-full bg-white px-2.5 py-0.5 font-medium text-forest ring-1 ring-forest/15" x-text="name"></li>
                        </template>
                    </ul>
                </template>
                @error('evidence_photos')
                    <p class="mt-1 text-xs text-danger" role="alert">{{ $message }}</p>
                @enderror
                @error('evidence_photos.*')
                    <p class="mt-1 text-xs text-danger" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="mt-4 flex justify-end">
                <button type="button"
                        @click="confirmOpen = true"
                        data-action="update-status"
                        class="inline-flex items-center gap-2 rounded-lg bg-forest px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-forest-700">
                    <i data-lucide="{{ $isResolving ? 'check-check' : 'hammer' }}" class="h-4 w-4"></i>
                    {{ $isResolving ? 'Tandai Selesai' : 'Tandai Dalam Penanganan' }}
                </button>
            </div>

            {{-- Modal konfirmasi perubahan status --}}
            <div x-cloak
                 x-show="confirmOpen"
                 x-transition.opacity
                 @keydown.escape.window="confirmOpen = false"
                 class="fixed inset-0 z-40 grid place-items-center bg-black/50 p-4"
                 role="dialog"
                 aria-modal="true"
                 aria-labelledby="agency-status-confirm-title"
                 data-testid="status-confirm-modal">
                <div @click.outside="confirmOpen = false" class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
                    <h4 id="agency-status-confirm-title" class="text-lg font-bold text-forest">
                        Ubah status laporan {{ $code }}?
                    </h4>
                    <p class="mt-2 text-sm">
                        Status akan berubah menjadi <strong>{{ $targetStatus->label() }}</strong>{{ $isResolving ? ' dan tidak dapat diubah lagi' : '' }}.
                    </p>
                    <div class="mt-5 flex justify-end gap-2">
                        <button type="button" @click="confirmOpen = false" class="rounded-lg px-4 py-2 text-sm hover:bg-mint">Batal</button>
                        <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest-700">
                            Ya, Perbarui Status
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </section>
@elseif ($currentStatus === ReportStatus::Resolved)
    <section class="rounded-xl border border-forest/15 bg-mint/50 p-4 text-sm text-forest" data-testid="status-completed-notice">
        <p class="flex items-center gap-2 font-semibold">
            <i data-lucide="circle-check" class="h-4 w-4"></i> Penanganan laporan ini telah selesai dan tidak dapat diubah lagi.
        </p>
    </section>
@endif
