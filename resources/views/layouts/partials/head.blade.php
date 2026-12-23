{{-- Shared by layouts/app and moderation/layout: fonts, colors, text sizes and icons. --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/ui.css') }}?v={{ filemtime(public_path('css/ui.css')) }}">

{{-- Prototype setup (CDN). For production, move Tailwind to Vite and port this config. --}}
<script src="https://cdn.tailwindcss.com/3.4.17"></script>
<script>
    tailwind.config = {
        darkMode: 'class', // the site has no dark mode; otherwise the pagination turns dark on dark-mode phones
        theme: { extend: {
            colors: {
                forest: { DEFAULT: '#05452b', 700: '#0a5a38' },
                mint: { DEFAULT: '#e8f4ec', 100: '#e2f2e7', 200: '#d6ebdd' },
                leaf: { DEFAULT: '#cdebc5', ink: '#344d31' },
                sage: '#516b4d',
                jade: { DEFAULT: '#b5f0cf', ink: '#002113' },
                danger: { DEFAULT: '#b42318', bg: '#ffdad6', ink: '#93000a' },
                ink: { DEFAULT: '#16261d', soft: '#3b4a41', muted: '#55645b' },
                line: '#dbe4dd',
            },
            fontFamily: { sans: ['Inter', 'system-ui', 'sans-serif'] },
            fontSize: { xs: ['0.8125rem', '1.25rem'], sm: ['0.9375rem', '1.5rem'] },
        } },
    };
</script>
<script src="https://cdn.jsdelivr.net/npm/lucide@0.469.0/dist/umd/lucide.min.js"></script>
@stack('head')
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
<style>[x-cloak]{display:none!important}</style>
