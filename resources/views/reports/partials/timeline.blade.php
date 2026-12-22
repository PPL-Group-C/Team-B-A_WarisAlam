{{-- PBI-20/21: progress of the report, shown to its owner only. --}}
@use('App\Enums\ReportStatus')
<section class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-forest/10" aria-labelledby="timeline-title">
    <h2 id="timeline-title" class="text-lg font-semibold text-forest">Perkembangan Laporan</h2>

    @if ($report->rejection_reason)
        <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-semibold">Alasan penolakan</p>
            <p class="mt-1 whitespace-pre-line">{{ $report->rejection_reason }}</p>
        </div>
    @endif

    @if ($report->submitted_at)
        <ol class="mt-4 space-y-5 border-l-2 border-mint pl-5">
            <li>
                <p class="text-sm font-semibold">Laporan dikirim</p>
                <p class="text-xs">{{ $report->submitted_at->locale('id')->translatedFormat('j F Y, H:i') }} WIB</p>
            </li>
            @foreach ($report->statusHistories->reverse() as $history)
                <li>
                    <p class="text-sm font-semibold">{{ $history->to_status->label() }}</p>
                    <p class="text-xs">{{ $history->created_at->locale('id')->translatedFormat('j F Y, H:i') }} WIB</p>
                    {{-- The note on "Terverifikasi" is written for the agency, so it stays hidden here. --}}
                    @if (filled($history->note) && in_array($history->to_status, [ReportStatus::InProgress, ReportStatus::Resolved], true))
                        <p class="mt-1 whitespace-pre-line rounded-lg bg-mint px-3 py-2 text-sm">{{ $history->note }}</p>
                    @endif
                </li>
            @endforeach
            @if ($report->statusEnum() === ReportStatus::Pending)
                <li class="text-sm">Menunggu diperiksa moderator.</li>
            @endif
        </ol>
    @else
        <p class="mt-3 text-sm">Laporan ini masih draf dan belum dikirim.</p>
    @endif
</section>
