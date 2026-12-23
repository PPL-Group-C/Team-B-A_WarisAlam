@extends('layouts.app')

@section('title', 'Notifikasi — WarisAlam')

@section('content')
<div class="mx-auto max-w-3xl space-y-6">
    <div>
        <h1 class="wa-title">Notifikasi</h1>
        <p class="wa-lead">Kabar tentang laporan yang Anda buat dan situs yang Anda adopsi.</p>
    </div>

    <ul class="space-y-3">
        @forelse ($notifications as $notification)
            <li>
                <a href="{{ $notification->data['url'] }}" class="wa-card block {{ $notification->read_at ? '' : 'border-l-4 border-l-forest' }}">
                    <span class="wa-h2 flex flex-wrap items-center gap-2">
                        {{ $notification->data['title'] }}
                        @unless ($notification->read_at)
                            <span class="wa-badge bg-forest text-white">Baru</span>
                        @endunless
                    </span>
                    <span class="mt-1 block">{{ $notification->data['body'] }}</span>
                    <span class="wa-meta mt-2 block">{{ $notification->created_at->locale('id')->translatedFormat('j F Y, H:i') }} WIB</span>
                </a>
            </li>
        @empty
            <li class="wa-empty">Belum ada notifikasi.</li>
        @endforelse
    </ul>

    {{ $notifications->links() }}
</div>
@endsection
