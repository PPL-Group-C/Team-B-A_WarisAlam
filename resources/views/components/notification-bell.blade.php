{{-- PBI-34: used by layouts/app and moderation/layout, inside @auth. --}}
@php($unread = auth()->user()->unreadNotifications()->count())
<a href="{{ route('notifications.index') }}" class="relative grid h-9 w-9 shrink-0 place-items-center rounded-full text-forest hover:bg-mint"
   aria-label="Notifikasi{{ $unread ? ", {$unread} belum dibaca" : '' }}">
    <i data-lucide="bell" class="h-5 w-5"></i>
    @if ($unread)
        <span class="absolute -right-0.5 -top-0.5 grid h-4 min-w-4 place-items-center rounded-full bg-red-700 px-1 text-[10px] font-bold text-white" data-testid="unread-count">{{ $unread > 99 ? '99+' : $unread }}</span>
    @endif
</a>
