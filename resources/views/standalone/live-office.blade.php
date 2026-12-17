<!DOCTYPE html>
@php($appearance = $appearance ?? 'system')
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => $appearance === 'dark']) @if ($appearance === 'dark') data-theme="dark" @endif>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="icon" href="/favicon.ico" sizes="any">
<script>
  (function () {
    var appearance = @json($appearance);
    if (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches) {
      document.documentElement.classList.add('dark');
      document.documentElement.setAttribute('data-theme', 'dark');
    }
  })();
</script>
@viteReactRefresh
@vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
<x-inertia::head><title>Live Office · ATIERA</title></x-inertia::head>
</head>
<body>
<x-inertia::app />
</body>
</html>
