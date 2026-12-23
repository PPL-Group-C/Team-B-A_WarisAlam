{{-- Left half of the sign-in pages, on wide screens only. --}}
<aside class="wa-auth" aria-label="Tentang WarisAlam">
    <x-brand />
    <div>
        <h2>Jaga warisan budaya dan alam Indonesia</h2>
        <ul>
            @foreach ([
                'Laporkan kerusakan dengan foto dan lokasi.',
                'Pantau penanganannya sampai selesai.',
                'Adopsi situs yang Anda pedulikan.',
            ] as $point)
                <li>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                    {{ $point }}
                </li>
            @endforeach
        </ul>
    </div>
    <span></span>
</aside>
