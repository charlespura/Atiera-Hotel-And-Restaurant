<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
<meta name="csrf-token" content="{{ csrf_token() }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <link rel="icon" href="/picture/logo2.png">
    @php($login = $page['component'] === 'auth/login')
    @php($legal = in_array($page['component'], ['auth/terms', 'auth/privacy-policy'], true))
    @include('partials.page-assets')
    @if ($login)
        <script>
            if (window.top !== window.self) window.top.location = window.location.href;
        </script>
        <link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/auth.css') }}">
        <link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/system-demo.css') }}">
        <script src="/assets/vendor/qrcode/qrcode-generator.js"></script>
    @endif
    @if ($legal)
        <link rel="stylesheet" href="{{ \App\Support\Asset::v('assets/css/legal.css') }}">
    @endif
    @viteReactRefresh
    @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
    <x-inertia::head><title>ATIERA</title></x-inertia::head>
</head>
<body @class(['auth-page' => $login, 'legal-page' => $legal])>
    <x-inertia::app />
</body>
</html>
