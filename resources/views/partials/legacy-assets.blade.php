{{--
    legacy resources/views/partials/assets.php for the standalone pages Laravel serves during the move (kiosk, guest
    pages): the PWA tags, this session's form token (assets/js/csrf.js adds it to every POST as X-CSRF-Token, which
    Laravel's CSRF check accepts) and the shared stylesheets and scripts of legacy/config/assets.php. The files are
    the old public folders, linked into public/ (Laravel13.md §7.1), with ?v=<modified time> like before.
--}}
@php
    $legacyPublic = base_path('legacy/public');
    $versioned = static function (string $relative) use ($legacyPublic): string {
        $file = $legacyPublic.'/'.$relative;

        return asset($relative).(is_file($file) ? '?v='.filemtime($file) : '');
    };
@endphp
<meta name="theme-color" content="#16110c">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="ATIERA">
<link rel="manifest" href="{{ $versioned('manifest.webmanifest') }}">
<link rel="apple-touch-icon" href="{{ $versioned('assets/pwa/apple-touch-icon.png') }}">
<script src="{{ $versioned('assets/js/pwa.js') }}" defer></script>
<meta name="csrf-token" content="{{ csrf_token() }}">
@foreach (require base_path('legacy/config/assets.php') as $asset)
    @if (str_ends_with($asset, '.js'))
        @if (in_array($asset, ['assets/js/theme.js', 'assets/js/csrf.js'], true) || str_starts_with($asset, 'assets/vendor/'))
<script src="{{ $versioned($asset) }}"></script>
        @else
<script src="{{ $versioned($asset) }}" defer></script>
        @endif
    @else
<link rel="stylesheet" href="{{ $versioned($asset) }}">
    @endif
@endforeach
