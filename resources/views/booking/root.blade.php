{{-- The guest website's document (legacy booking_head()): fonts, theme and the site styles; the page is React (layouts/guest-layout.tsx). --}}
@php($site = \App\Core1\Booking\BookingSite::class)
@php($verify = $page['component'] === 'booking/verify-document')
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="{{ asset('picture/logo2.png') }}">
    @unless ($verify)
        <meta name="theme-color" content="#16110c">
        <link rel="preload" href="{{ asset('assets/site/fonts/fraunces.woff2') }}" as="font" type="font/woff2" crossorigin>
        <script src="{{ $site::asset('assets/js/theme.js') }}"></script>
        <link rel="stylesheet" href="{{ $site::asset('assets/css/components.css') }}">
        <link rel="stylesheet" href="{{ $site::asset('assets/css/site.css') }}">
    @endunless
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @viteReactRefresh
    @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
    <x-inertia::head><title>ATIÉRA Hotel &amp; Restaurant</title></x-inertia::head>
</head>
<body class="{{ $verify ? 'verify-page' : 'site' }}">
    <x-inertia::app />
</body>
</html>
