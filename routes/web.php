<?php

use Illuminate\Support\Facades\Route;

require __DIR__.'/careers.php';
require __DIR__.'/booking.php';
require __DIR__.'/kiosk.php';

foreach (['adm', 'core1', 'core2', 'fin', 'hr1', 'hr2', 'hr3', 'hr4', 'log1', 'log2', 'shared'] as $department) {
    $routeFile = __DIR__.'/departments/'.$department.'.php';
    if (is_file($routeFile)) {
        require $routeFile;
    }
}

Route::get('/login', fn () => redirect('/index.php'))->name('login');
Route::get('/settings', fn () => redirect('/shared/user/profile.php'));
Route::get('/settings/profile', fn () => redirect('/shared/user/profile.php'));
Route::get('/settings/security', fn () => redirect('/shared/user/security.php'));
Route::get('/settings/appearance', fn () => redirect('/shared/user/profile.php'));

if (app()->environment(['local', 'testing'])) {
    Route::inertia('/_migration/preview', 'migration-preview')->name('migration.preview');
}
