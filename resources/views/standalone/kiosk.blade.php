@php($site = \App\Core1\Booking\BookingSite::class)
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="dark">
<head>
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#14100c">
<link rel="icon" type="image/png" href="{{ asset('picture/logo2.png') }}">
<link rel="stylesheet" href="{{ $site::asset('assets/css/components.css') }}">
<link rel="stylesheet" href="{{ $site::asset('assets/css/kiosk.css') }}">
<script src="{{ $site::asset('assets/vendor/qrcode/qrcode-generator.js') }}"></script>
@viteReactRefresh
@vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
<x-inertia::head><title>ATIÉRA · Self-service</title></x-inertia::head>
</head>
<body class="kiosk">
<x-inertia::app />
</body>
</html>
