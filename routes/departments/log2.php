<?php

use App\Http\Controllers\Log2\Fleet\CostsController;
use App\Http\Controllers\Log2\Fleet\TripsController;
use App\Http\Controllers\Log2\Fleet\VehiclesController;
use Illuminate\Support\Facades\Route;

Route::get('/log2/fleet/costs.php', [CostsController::class, 'legacy'])->name('log2.costs.legacy');

Route::middleware(['auth', 'session.checks', 'permission:fuel.manage,fleet.reports'])
    ->prefix('log2/fleet/costs')->name('log2.costs.')
    ->controller(CostsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
    });

Route::get('/log2/fleet/vehicles.php', [VehiclesController::class, 'legacy'])->name('log2.vehicles.legacy');

Route::middleware(['auth', 'session.checks', 'permission:vehicle.manage'])
    ->prefix('log2/fleet/vehicles')->name('log2.vehicles.')
    ->controller(VehiclesController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/maintenance', 'maintenance')->name('maintenance');
        Route::post('/drivers', 'driver')->name('driver');
    });

Route::get('/log2/fleet/trips.php', [TripsController::class, 'legacy'])->name('log2.trips.legacy');

Route::middleware(['auth', 'session.checks', 'permission:trip.request,trip.dispatch,trip.drive'])
    ->prefix('log2/fleet/trips')->name('log2.trips.')
    ->controller(TripsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        foreach (['approve', 'reject', 'start', 'finish', 'cancel'] as $action) {
            Route::post('/{trip}/' . $action, $action)->name($action);
        }
    });
