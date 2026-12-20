<?php

use App\Http\Controllers\LegacyAddressController;
use App\Http\Controllers\Shared\LocaleController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/auth.php';
require __DIR__.'/careers.php';
require __DIR__.'/booking.php';
require __DIR__.'/kiosk.php';

foreach (['adm', 'core1', 'core2', 'fin', 'hr1', 'hr2', 'hr3', 'hr4', 'log1', 'log2', 'shared'] as $department) {
    $routeFile = __DIR__.'/departments/'.$department.'.php';
    if (is_file($routeFile)) {
        require $routeFile;
    }
}

Route::get('/demo/atiera.mp4', function () {
    $path = '/assets/media/demo/atiera.mp4';
    if (PHP_SAPI !== 'cli-server') {
        return redirect($path);
    }

    // Artisan's static server ignores byte ranges. Allow slow playback and chapter jumps.
    $limit = (int) ini_get('max_execution_time');
    if ($limit > 0 && $limit < 300) {
        set_time_limit(300);
    }

    return response()->file(public_path($path), ['Content-Type' => 'video/mp4']);
});
Route::get('/login', fn () => redirect('/index.php'))->name('login');
Route::get('/settings', fn () => redirect('/shared/user/profile'));
Route::get('/settings/profile', fn () => redirect('/shared/user/profile'));
Route::get('/settings/security', fn () => redirect('/shared/user/security'));
Route::get('/settings/appearance', fn () => redirect('/shared/user/profile'));

if (app()->environment(['local', 'testing'])) {
    Route::inertia('/_migration/preview', 'migration-preview')->name('migration.preview');
}

// Site pages outside the departments (legacy verify/document.php, app-shell.php, fullscreen.php, not-found.php,
// config/heartbeat.php, skill-and-technology.php, shared/employee/update-employee.php).
Route::get('/verify/document.php', [SiteController::class, 'verify'])->name('site.verify-document');
Route::get('/skill-and-technology.php', [SiteController::class, 'technology'])->name('site.technology');
Route::get('/config/heartbeat.php', [SiteController::class, 'heartbeat'])->name('site.heartbeat');
Route::middleware(['auth', 'session.checks'])->group(function (): void {
    Route::match(['get', 'head', 'post'], '/app-shell.php', [SiteController::class, 'appShell'])->name('site.app-shell');
    Route::get('/fullscreen.php', [SiteController::class, 'home'])->name('site.fullscreen');
    Route::get('/not-found.php', [SiteController::class, 'home'])->name('site.not-found');
    Route::get('/shared/employee/update-employee.php', fn () => redirect('/shared/employee/view-personal-details'.(request()->getQueryString() ? '?'.request()->getQueryString() : ''), 308))
        ->name('site.update-employee');
});

// Old page addresses: renamed pages and the .php address of pages that moved to Laravel (308, query kept).
foreach (require resource_path('data/legacy-addresses.php') as $from => $to) {
    Route::match(['get', 'head', 'post'], '/'.$from, LegacyAddressController::class)->defaults('to', $to);
}

// English / Filipino switch, for guests and staff alike (App\Support\Locale).
Route::post('/locale', [LocaleController::class, 'update'])
    ->middleware('throttle:30,1')
    ->name('locale.update');
