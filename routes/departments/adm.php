<?php

use App\Http\Controllers\Adm\Administrative\FacilitiesController;
use Illuminate\Support\Facades\Route;

Route::get('/adm/administrative/facilities.php', [FacilitiesController::class, 'legacy'])->name('adm.facilities.legacy');

Route::middleware(['auth', 'session.checks', 'permission:facility.reserve,facility.manage'])
    ->prefix('adm/administrative/facilities')->name('adm.facilities.')
    ->controller(FacilitiesController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/bookings', 'reserve')->name('reserve');
        Route::post('/bookings/{booking}/cancel', 'cancel')->name('cancel');
        Route::post('/bookings/{booking}/review', 'review')->name('review');
        Route::post('/rooms', 'save')->name('save');
    });
