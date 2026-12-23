<footer class="wa-footer">
    <div>
        <p>&copy; {{ date('Y') }} WarisAlam. Bersama menjaga warisan budaya dan alam Indonesia.</p>
        <nav aria-label="Tautan bawah">
            <a href="{{ route('map.index') }}">Peta Situs</a>
            <a href="{{ route('reports.index') }}">Laporan Warga</a>
            <a href="{{ route('reports.create') }}">Lapor Kerusakan</a>
        </nav>
    </div>
</footer>
