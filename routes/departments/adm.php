<?php

use App\Http\Controllers\Adm\Administrative\FacilitiesController;
use App\Http\Controllers\Adm\Administrative\LegalController;
use App\Http\Controllers\Adm\Administrative\RecordsController;
use App\Http\Controllers\Adm\Administrative\VisitorsController;
use Illuminate\Support\Facades\Route;

Route::get('/adm/administrative/facilities.php', [FacilitiesController::class, 'legacy'])->name('adm.facilities.legacy');
Route::get('/adm/administrative/legal.php', [LegalController::class, 'legacy'])->name('adm.legal.legacy');
Route::get('/adm/administrative/visitors.php', [VisitorsController::class, 'legacy'])->name('adm.visitors.legacy');
Route::get('/adm/administrative/records.php', [RecordsController::class, 'legacy'])->name('adm.records.legacy');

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

Route::middleware(['auth', 'session.checks', 'permission:visitor.register,visitor.manage'])
    ->prefix('adm/administrative/visitors')->name('adm.visitors.')
    ->controller(VisitorsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'register')->name('register');
        Route::post('/{visit}/cancel', 'cancel')->name('cancel');
        Route::post('/{visit}/check-in', 'checkIn')->name('check-in');
        Route::post('/{visit}/check-out', 'checkOut')->name('check-out');
    });

Route::middleware(['auth', 'session.checks', 'permission:records.view,records.manage'])
    ->prefix('adm/administrative/records')->name('adm.records.')
    ->controller(RecordsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/downloads/{version}', 'download')->name('download');
        Route::post('/', 'upload')->name('upload');
        Route::post('/{document}/versions', 'version')->name('version');
        Route::post('/{document}/archive', 'archive')->name('archive');
        Route::post('/{document}/dispose', 'dispose')->name('dispose');
    });
