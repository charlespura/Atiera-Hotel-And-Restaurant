<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if (($appearance ?? 'system') !== 'system') data-theme="{{ $appearance }}" @endif @class(['dark theme-dark' => ($appearance ?? 'system') === 'dark', 'theme-light' => ($appearance ?? 'system') === 'light'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        {{-- Set main's theme switch (data-theme, .dark, .theme-*) before the first paint; hooks/use-appearance.tsx takes over after. --}}
        <script>
            (function () {
                var saved = null;
                try { saved = localStorage.getItem('theme'); } catch (e) {}
                if (saved !== 'light' && saved !== 'dark' && saved !== 'system') saved = '{{ $appearance ?? "system" }}';
                var dark = saved === 'dark' || (saved === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                var root = document.documentElement;
                root.setAttribute('data-theme', dark ? 'dark' : 'light');
                root.classList.toggle('dark', dark);
                root.classList.toggle('theme-dark', dark);
                root.classList.toggle('theme-light', !dark);
                root.style.colorScheme = dark ? 'dark' : 'light';
                try { root.classList.toggle('sidebar-collapsed', localStorage.getItem('sidebar_state') === 'collapsed'); } catch (e) {}
            })();
        </script>

        {{-- First-paint background: main's --app-bg. --}}
        <style>
            html {
                background-color: #f4f6fa;
            }

            html[data-theme="dark"] {
                background-color: #0c1220;
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/picture/logo2.png" type="image/png">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        {{-- Main's design (the same files main and the Blade pages use). Not in a Tailwind layer, so they win over utilities. --}}
        {{-- DataTables' stylesheet only (sort arrows, pager): the React tables print its class names; no jQuery. --}}
        <link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/vendor/datatables/css/dataTables-2.3.8.min.css') }}">
        <link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/theme.css') }}">
        <link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/app.css') }}">
        <link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/components.css') }}">
        <link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/sidebar.css') }}">
        <link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/hr-modules.css') }}">
        <link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/header.css') }}">
        {{-- main's home dashboard (only .dash… classes, so it changes no other page) --}}
        <link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/dashboard.css') }}">
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
        {{-- ATIERAbot floats on every staff page, outside the React app so it stays open between page visits. --}}
        @if (preg_match('~^(adm|core1|core2|fin|hr[1-4]|log1|log2|shared)/~', $page['component'] ?? '') && ($chatbot = \App\Services\Chatbot\ChatbotWidget::data(request())))
            @include('chatbot.widget')
        @endif
    </body>
</html>
