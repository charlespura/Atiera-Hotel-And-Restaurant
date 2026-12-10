<?php

use App\Http\Controllers\Core1\Hotel\GuestsController;
use Illuminate\Support\Facades\Route;

Route::get('/core1/hotel/guests.php', [GuestsController::class, 'legacy'])->name('core1.guests.legacy');

Route::middleware(['auth', 'session.checks', 'permission:guest.manage'])
    ->prefix('core1/hotel/guests')->name('core1.guests.')
    ->controller(GuestsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/{guest}', 'update')->name('update');
        Route::post('/{guest}/feedback', 'feedback')->name('feedback');
    });
