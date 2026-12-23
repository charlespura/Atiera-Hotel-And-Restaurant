<?php

use App\Http\Controllers\Fin\Financials\BudgetsController;
use App\Http\Controllers\Fin\Financials\ClosingController;
use App\Http\Controllers\Fin\Financials\LedgerController;
use App\Http\Controllers\Fin\Financials\PayablesController;
use App\Http\Controllers\Fin\Financials\ReceivablesController;
use App\Http\Controllers\Fin\Financials\ReportsController;
use Illuminate\Support\Facades\Route;

Route::get('/fin/financials/budgets.php', [BudgetsController::class, 'legacy'])->name('fin.budgets.legacy');

Route::middleware(['auth', 'session.checks', 'permission:budget.view,budget.manage'])
    ->prefix('fin/financials/budgets')->name('fin.budgets.')
    ->controller(BudgetsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/copy', 'copy')->name('copy');
    });

Route::get('/fin/financials/reports.php', [ReportsController::class, 'legacy'])->name('fin.reports.legacy');
Route::get('/fin/financials/reports', [ReportsController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:fin.reports.view'])->name('fin.reports.index');

Route::get('/fin/financials/ledger.php', [LedgerController::class, 'legacy'])->name('fin.ledger.legacy');

Route::middleware(['auth', 'session.checks', 'permission:ledger.view,ledger.post'])
    ->prefix('fin/financials/ledger')->name('fin.ledger.')
    ->controller(LedgerController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/accounts', 'saveAccount')->name('accounts');
        Route::post('/{entry}/post', 'post')->middleware(['permission:ledger.approve', 'step-up:post a journal entry'])->name('post');
        Route::post('/{entry}/reverse', 'reverse')->middleware(['permission:ledger.approve', 'step-up:reverse a journal entry'])->name('reverse');
        Route::post('/{entry}/delete', 'destroy')->name('destroy');
    });

Route::middleware(['auth', 'session.checks', 'permission:ledger.view,ledger.post'])
    ->prefix('fin/financials/closing')->name('fin.closing.')
    ->controller(ClosingController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/close', 'close')->middleware(['permission:ledger.approve', 'step-up:close a month'])->name('close');
        Route::post('/reopen', 'reopen')->middleware(['permission:ledger.approve', 'step-up:open a closed month again'])->name('reopen');
        Route::middleware('permission:ledger.post')->group(function (): void {
            Route::post('/statements', 'storeStatement')->name('statements.store');
            Route::post('/statements/{statement}/auto', 'auto')->name('statements.auto');
            Route::post('/statements/{statement}/match', 'match')->name('statements.match');
            Route::post('/statements/{statement}/unmatch', 'unmatch')->name('statements.unmatch');
            Route::post('/statements/{statement}/record', 'record')->name('statements.record');
            Route::post('/statements/{statement}/finish', 'finish')->name('statements.finish');
            Route::post('/statements/{statement}/reopen', 'reopenStatement')->name('statements.reopen');
            Route::delete('/statements/{statement}', 'deleteStatement')->name('statements.delete');
        });
    });

Route::get('/fin/financials/payables.php', [PayablesController::class, 'legacy'])->name('fin.payables.legacy');

Route::middleware(['auth', 'session.checks', 'permission:payables.manage,disbursement.approve,disbursement.release'])
    ->prefix('fin/financials/payables')->name('fin.payables.')
    ->controller(PayablesController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/bills/po', 'billPurchaseOrder')->name('bills.po');
        Route::post('/bills/direct', 'billDirect')->name('bills.direct');
        Route::post('/bills/{bill}/void', 'voidBill')->name('bills.void');
        Route::post('/vouchers/{voucher}/approve', 'approve')->middleware(['permission:disbursement.approve', 'step-up:approve this payment'])->name('approve');
        Route::post('/vouchers/{voucher}/reject', 'reject')->middleware(['permission:disbursement.approve', 'step-up:reject this payment'])->name('reject');
        Route::post('/vouchers/{voucher}/resubmit', 'resubmit')->name('resubmit');
        Route::post('/vouchers/{voucher}/release', 'release')->middleware(['permission:disbursement.release', 'step-up:release this payment'])->name('release');
    });

Route::get('/fin/financials/receivables.php', [ReceivablesController::class, 'legacy'])->name('fin.receivables.legacy');

Route::middleware(['auth', 'session.checks', 'permission:receivables.manage'])
    ->prefix('fin/financials/receivables')->name('fin.receivables.')
    ->controller(ReceivablesController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/customers', 'saveCustomer')->name('customers');
        Route::post('/invoices', 'storeInvoice')->name('invoices');
        Route::post('/invoices/{invoice}/void', 'voidInvoice')->name('invoices.void');
        Route::post('/collections', 'collect')->name('collect');
    });
