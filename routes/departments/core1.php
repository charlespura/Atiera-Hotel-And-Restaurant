<?php

use App\Http\Controllers\Core1\Hotel\FrontdeskController;
use App\Http\Controllers\Core1\Hotel\GuestsController;
use App\Http\Controllers\Core1\Hotel\ReservationsController;
use App\Http\Controllers\Core1\Hotel\RoomsController;
use Illuminate\Support\Facades\Route;

Route::get('/core1/hotel/guests.php', [GuestsController::class, 'legacy'])->name('core1.guests.legacy');

Route::middleware(['auth', 'session.checks', 'permission:guest.manage'])
    ->prefix('core1/hotel/guests')->name('core1.guests.')
    ->controller(GuestsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/{guest}', 'update')->name('update');
        Route::post('/{guest}/feedback', 'feedback')->name('feedback');
    });

Route::get('/core1/hotel/rooms.php', [RoomsController::class, 'legacy'])->name('core1.rooms.legacy');

Route::middleware(['auth', 'session.checks', 'permission:room.view,room.manage'])
    ->prefix('core1/hotel/rooms')->name('core1.rooms.')
    ->controller(RoomsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::middleware('permission:room.manage')->group(function (): void {
            Route::post('/types/{type?}', 'saveType')->name('types.save');
            Route::post('/register/{room?}', 'saveRoom')->name('register.save');
            Route::post('/rates', 'saveRate')->name('rates.save');
            Route::delete('/rates/{rate}', 'removeRate')->name('rates.remove');
            Route::post('/revenue-department', 'revenueDepartment')->name('department');
            Route::post('/types/{type}/photos', 'uploadPhoto')->name('photos.upload');
            Route::post('/types/{type}/photos/{photo}/first', 'showFirst')->name('photos.first');
            Route::delete('/types/{type}/photos/{photo}', 'removePhoto')->name('photos.remove');
        });
    });

Route::get('/core1/hotel/reservations.php', [ReservationsController::class, 'legacy'])->name('core1.reservations.legacy');

Route::middleware(['auth', 'session.checks', 'permission:reservation.manage'])
    ->prefix('core1/hotel/reservations')->name('core1.reservations.')
    ->controller(ReservationsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/{reservation}/confirm', 'confirm')->name('confirm');
        Route::post('/{reservation}/decline', 'decline')->name('decline');
        Route::post('/{reservation}/assign', 'assign')->name('assign');
        Route::post('/{reservation}/modify', 'modify')->name('modify');
        Route::post('/{reservation}/deposit', 'deposit')->name('deposit');
        Route::post('/{reservation}/cancel', 'cancel')->name('cancel');
    });

Route::get('/core1/hotel/frontdesk.php', [FrontdeskController::class, 'legacy'])->name('core1.frontdesk.legacy');

Route::middleware(['auth', 'session.checks', 'permission:frontdesk.manage'])
    ->prefix('core1/hotel/frontdesk')->name('core1.frontdesk.')
    ->controller(FrontdeskController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/night-audit', 'nightAudit')->name('night-audit');
        Route::post('/{reservation}/checkin', 'checkIn')->name('checkin');
        Route::post('/{reservation}/charge', 'postCharge')->name('charge');
        Route::post('/{reservation}/payment', 'payment')->name('payment');
        Route::post('/{reservation}/city-ledger', 'cityLedger')->name('city-ledger');
        Route::post('/{reservation}/checkout', 'checkOut')->name('checkout');
        Route::post('/{reservation}/refund', 'refundBalance')->name('refund');
    });
