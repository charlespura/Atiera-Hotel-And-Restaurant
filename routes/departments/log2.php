<?php

use App\Http\Controllers\Log2\Fleet\CostsController;
use Illuminate\Support\Facades\Route;

Route::get('/log2/fleet/costs.php', [CostsController::class, 'legacy'])->name('log2.costs.legacy');

Route::middleware(['auth', 'session.checks', 'permission:fuel.manage,fleet.reports'])
    ->prefix('log2/fleet/costs')->name('log2.costs.')
    ->controller(CostsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
    });
