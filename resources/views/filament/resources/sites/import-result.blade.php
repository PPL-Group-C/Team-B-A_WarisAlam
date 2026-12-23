<div class="space-y-3 text-sm">
    <p><strong>{{ $saved }}</strong> situs tersimpan, <strong>{{ count($failed) }}</strong> baris gagal.</p>

    @if ($failed)
        <p>Perbaiki baris berikut di berkas Anda, lalu impor lagi baris itu saja.</p>
        <ul style="max-height: 50vh; overflow-y: auto; display: grid; gap: .75rem;" tabindex="0" aria-label="Baris yang gagal">
            @foreach ($failed as $row)
                <li>
                    <strong>Baris {{ $row['row'] }}{{ $row['name'] !== '' ? ': '.$row['name'] : '' }}</strong>
                    @foreach ($row['reasons'] as $reason)
                        <br>{{ $reason }}
                    @endforeach
                </li>
            @endforeach
        </ul>
    @endif
</div>
