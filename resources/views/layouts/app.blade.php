<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'WarisAlam')</title>
    @include('layouts.partials.head')
</head>
<body class="flex min-h-screen flex-col bg-[#f6f8f6] font-sans text-base text-ink antialiased">

<x-site-header />

<main id="isi" class="mx-auto w-full max-w-6xl flex-1 px-4 py-6 sm:px-6 sm:py-8">
    @yield('content')
</main>

<x-site-footer />

@stack('scripts')
<script>document.addEventListener('DOMContentLoaded', () => lucide.createIcons());</script>
</body>
</html>
