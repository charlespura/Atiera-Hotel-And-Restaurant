<?php

use App\Http\Controllers\Kiosk\GuestKioskController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

// The self-service kiosk (legacy public/kiosk/). Kiosk screens open these exact addresses. api.php checks the kiosk
// session's token itself, so an expired screen gets the {code: token} answer the kiosk script expects.
Route::get('/kiosk', [GuestKioskController::class, 'page'])->name('kiosk.page');
Route::get('/kiosk/index.php', [GuestKioskController::class, 'page'])->name('kiosk.index');
Route::get('/kiosk/status.php', [GuestKioskController::class, 'status'])->name('kiosk.status');
Route::match(['get', 'post'], '/kiosk/api.php', [GuestKioskController::class, 'api'])
    ->withoutMiddleware(PreventRequestForgery::class)->name('kiosk.api');
