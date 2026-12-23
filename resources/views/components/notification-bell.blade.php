{{-- PBI-34: used by the site header, inside @auth. --}}
@php($unread = auth()->user()->unreadNotifications()->count())
<a href="{{ route('notifications.index') }}" class="wa-icon-btn" title="Notifikasi"
   aria-label="Notifikasi{{ $unread ? ", {$unread} belum dibaca" : '' }}">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
    @if ($unread)
        <span class="wa-count" data-testid="unread-count">{{ $unread > 99 ? '99+' : $unread }}</span>
    @endif
</a>
