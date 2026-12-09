<?php

use App\Http\Controllers\Adm\Administrative\FacilitiesController;
use App\Http\Controllers\Adm\Administrative\LegalController;
use Illuminate\Support\Facades\Route;

Route::get('/adm/administrative/facilities.php', [FacilitiesController::class, 'legacy'])->name('adm.facilities.legacy');
Route::get('/adm/administrative/legal.php', [LegalController::class, 'legacy'])->name('adm.legal.legacy');

Route::middleware(['auth', 'session.checks', 'permission:facility.reserve,facility.manage'])
    ->prefix('adm/administrative/facilities')->name('adm.facilities.')
    ->controller(FacilitiesController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/bookings', 'reserve')->name('reserve');
        Route::post('/bookings/{booking}/cancel', 'cancel')->name('cancel');
        Route::post('/bookings/{booking}/review', 'review')->name('review');
        Route::post('/rooms', 'save')->name('save');
    });

Route::middleware(['auth', 'session.checks', 'permission:legal.view,legal.manage'])
    ->prefix('adm/administrative/legal')->name('adm.legal.')
    ->controller(LegalController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/matters', 'save')->name('store');
        Route::post('/matters/{matter}', 'save')->name('update');
        Route::post('/matters/{matter}/notes', 'note')->name('note');
        Route::post('/matters/{matter}/status', 'status')->name('status');
    });
