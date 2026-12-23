{{-- Layout panel kerja: dasbor Moderasi dan dasbor Instansi (PBI-26). Lebih lebar dari layouts/app karena memakai dua kolom. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Moderasi') - WarisAlam</title>
    @include('layouts.partials.head')
</head>
<body class="flex min-h-screen flex-col bg-[#f6f8f6] font-sans text-base text-ink antialiased">

<x-site-header />

<div id="isi" class="flex-1">
    @yield('content')
</div>

<x-site-footer />

@stack('scripts')
<script>document.addEventListener('DOMContentLoaded', () => lucide.createIcons());</script>
</body>
</html>
