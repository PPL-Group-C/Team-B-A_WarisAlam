{{-- List of fund uses, for the public site page and the staff page. --}}
<ul class="mt-2 max-h-96 space-y-3 overflow-y-auto">
    @forelse ($uses as $use)
        <li class="rounded-lg bg-mint p-3 text-sm">
            <p class="font-semibold text-forest">Rp {{ number_format($use->amount_used, 0, ',', '.') }}</p>
            <p class="mt-1 whitespace-pre-line break-words">{{ $use->description }}</p>
            <p class="mt-2 flex flex-wrap justify-between gap-2 text-xs">
                <span>{{ $use->created_at->locale('id')->translatedFormat('j F Y') }}</span>
                <a href="{{ $use->evidenceUrl() }}" target="_blank" rel="noopener" class="font-semibold text-forest underline">Lihat bukti</a>
            </p>
        </li>
    @empty
        <li class="text-sm">Belum ada laporan penggunaan dana.</li>
    @endforelse
</ul>
