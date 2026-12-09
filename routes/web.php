<?php

use Illuminate\Support\Facades\Route;

foreach (['adm', 'core1', 'core2', 'fin', 'hr1', 'hr2', 'hr3', 'hr4', 'log1', 'log2', 'shared'] as $department) {
    $routeFile = __DIR__ . '/departments/' . $department . '.php';
    if (is_file($routeFile)) {
        require $routeFile;
    }
}

require __DIR__ . '/settings.php';

if (app()->environment(['local', 'testing'])) {
    Route::inertia('/_migration/preview', 'migration-preview')->name('migration.preview');
}
