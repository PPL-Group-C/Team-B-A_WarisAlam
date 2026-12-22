@extends('layouts.app')

@section('title', 'Notifikasi — WarisAlam')

@section('content')
<div class="mx-auto max-w-3xl space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-forest">Notifikasi</h1>
        <p class="text-sm">Kabar tentang laporan yang Anda buat dan situs yang Anda adopsi.</p>
    </div>

    <ul class="space-y-3">
        @forelse ($notifications as $notification)
            <li>
                <a href="{{ $notification->data['url'] }}"
                   class="block rounded-2xl p-5 ring-1 ring-forest/10 hover:ring-forest {{ $notification->read_at ? 'bg-white' : 'bg-mint' }}">
                    <span class="flex flex-wrap items-center gap-2 text-sm font-semibold text-forest">
                        {{ $notification->data['title'] }}
                        @unless ($notification->read_at)
                            <span class="rounded-full bg-forest px-2 py-0.5 text-[11px] text-white">Baru</span>
                        @endunless
                    </span>
                    <span class="mt-1 block text-sm">{{ $notification->data['body'] }}</span>
                    <span class="mt-2 block text-xs">{{ $notification->created_at->locale('id')->translatedFormat('j F Y, H:i') }} WIB</span>
                </a>
            </li>
        @empty
            <li class="text-sm">Belum ada notifikasi.</li>
        @endforelse
    </ul>

    {{ $notifications->links() }}
</div>
@endsection
