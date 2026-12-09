<?php

use App\Http\Controllers\Fin\Financials\BudgetsController;
use Illuminate\Support\Facades\Route;

Route::get('/fin/financials/budgets.php', [BudgetsController::class, 'legacy'])->name('fin.budgets.legacy');

Route::middleware(['auth', 'session.checks', 'permission:budget.view,budget.manage'])
    ->prefix('fin/financials/budgets')->name('fin.budgets.')
    ->controller(BudgetsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/copy', 'copy')->name('copy');
    });
