@props(['icon', 'title'])
<div class="mb-4 flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
    <h2 class="wa-h2 flex items-center gap-2">
        <i data-lucide="{{ $icon }}" class="h-5 w-5 text-forest"></i>{{ $title }}
    </h2>
    <span class="wa-meta">{{ $slot }}</span>
</div>
