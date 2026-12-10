<?php

use App\Http\Controllers\Core1\Hotel\GuestsController;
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
