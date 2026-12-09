<?php

use App\Http\Controllers\Log1\Logistics\RequestsController;
use App\Http\Controllers\Shared\StepUpController;
use Illuminate\Support\Facades\Route;

Route::get('/log1/logistics/requests.php', [RequestsController::class, 'legacy'])->name('log1.logistics.requests.legacy');

Route::middleware(['auth', 'session.checks'])->group(function (): void {
    Route::get('/shared/user/step-up', [StepUpController::class, 'create'])->name('shared.user.step-up.create');
    Route::post('/shared/user/step-up', [StepUpController::class, 'store'])->name('shared.user.step-up.store');

    Route::prefix('log1/logistics')->name('log1.logistics.')->group(function (): void {
        Route::middleware('permission:purchase.request,purchase.approve,budget.check,purchase.order')->prefix('requests')->name('requests.')->controller(RequestsController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{pr}', 'show')->name('show');
            Route::post('/{pr}/review', 'review')->middleware('permission:purchase.approve')->name('review');
            Route::post('/{pr}/budget', 'budget')->middleware('permission:budget.check')->name('budget');
            Route::post('/{pr}/override', [RequestsController::class, 'override'])->middleware(['permission:budget.override', 'step-up'])->name('override');
            Route::post('/{pr}/cancel', 'cancel')->name('cancel');
        });
    });
});
