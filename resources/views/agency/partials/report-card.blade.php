@php
    use App\Enums\ReportStatus;
    use App\Support\ReportPresenter;
    use App\Support\ReportPriority;

    $thumb = $report->photos->first();
    $status = $report->statusEnum();
    $isOpen = $status !== ReportStatus::Resolved;
    $priority = ReportPriority::level($report->priority_score);
@endphp

<a href="{{ request()->fullUrlWithQuery(['report' => $report->id]) }}"
   data-agency-card="{{ $report->id }}"
   @if ($active) aria-current="true" @endif
   class="block rounded-xl border p-4 transition hover:border-forest
          {{ $active ? 'border-forest bg-mint ring-1 ring-forest' : 'border-line bg-white' }}">

    <div class="flex items-start justify-between gap-3">
        <div class="flex min-w-0 flex-wrap items-center gap-1.5">
            <span class="text-xs font-semibold text-forest">{{ ReportPresenter::code($report->id) }}</span>
            @if ($report->category)
                <span class="text-xs text-ink-muted">{{ $report->category->label() }}</span>
            @endif
            @if ($status)
                <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $status->badgeClasses() }}" data-testid="status-badge">{{ $status->label() }}</span>
            @endif
        </div>
        <div class="flex shrink-0 flex-col items-end gap-1">
            @if ($isOpen)
                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-bold {{ ReportPriority::badge($priority) }}"
                      data-testid="priority-badge" data-priority="{{ $priority }}" title="{{ ReportPriority::explanation() }}">
                    @if ($priority === ReportPriority::HIGH)<i data-lucide="siren" class="h-3 w-3"></i>@endif
                    {{ ReportPriority::label($priority) }}
                </span>
            @endif
            <span class="inline-flex items-center gap-1 rounded px-2 py-0.5 text-xs font-bold {{ ReportPresenter::severityBadge($report->severity) }}">
                {{ ReportPresenter::severityLabel($report->severity) }}
            </span>
        </div>
    </div>

    <div class="mt-1 flex gap-3">
        <div class="min-w-0 flex-1">
            <p class="font-semibold leading-snug">{{ $report->site?->name ?? 'Situs tidak diketahui' }}</p>
            <p class="text-xs text-ink-muted">
                {{ collect([$report->site?->city, $report->forwarded_province])->filter()->join(', ') }}
            </p>
            <p class="mt-0.5 line-clamp-2 text-xs text-ink-soft">{{ $report->description ?: 'Tanpa deskripsi.' }}</p>
        </div>
        @if ($thumb)
            <img src="{{ Storage::disk('public')->url($thumb->path) }}" alt="Foto {{ ReportPresenter::code($report->id) }}"
                 loading="lazy" onerror="this.style.visibility='hidden'"
                 class="h-14 w-14 shrink-0 rounded-lg bg-mint object-cover">
        @endif
    </div>

    <p class="mt-3 flex items-center gap-1 text-xs text-ink-muted" title="{{ $report->forwarded_at?->translatedFormat('d M Y, H:i') }}">
        <i data-lucide="send" class="h-3 w-3"></i>
        Diteruskan {{ $report->forwarded_at?->diffForHumans() ?? '-' }}
    </p>
</a>
