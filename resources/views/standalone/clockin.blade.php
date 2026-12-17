{{-- The HR3 time clock document (legacy public/hr3/time-check/clockin-python.php); pages/hr3/time-check/clockin-python.tsx draws it. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="{{ asset('picture/logo2.png') }}" />
    @include('partials.page-assets')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @viteReactRefresh
    @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
    <x-inertia::head><title>Time Clock · ATIERA</title></x-inertia::head>
</head>
<body class="fk-body">
    <x-inertia::app />
</body>
</html>
