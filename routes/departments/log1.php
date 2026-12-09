<?php

use App\Http\Controllers\Log1\Logistics\AssetsController;
use App\Http\Controllers\Log1\Logistics\DocumentsController;
use App\Http\Controllers\Log1\Logistics\InventoryController;
use App\Http\Controllers\Log1\Logistics\OrdersController;
use App\Http\Controllers\Log1\Logistics\RequestsController;
use App\Http\Controllers\Log1\Logistics\SuppliersController;
use App\Http\Controllers\Shared\StepUpController;
use Illuminate\Support\Facades\Route;

Route::get('/log1/logistics/requests.php', [RequestsController::class, 'legacy'])->name('log1.logistics.requests.legacy');

Route::get('/log1/logistics/suppliers.php', [SuppliersController::class, 'legacy'])->name('log1.logistics.suppliers.legacy');

Route::get('/log1/logistics/documents.php', [DocumentsController::class, 'legacy'])->name('log1.logistics.documents.legacy');

Route::get('/log1/logistics/inventory.php', [InventoryController::class, 'legacy'])->name('log1.logistics.inventory.legacy');

Route::get('/log1/logistics/orders.php', [OrdersController::class, 'legacy'])->name('log1.logistics.orders.legacy');

Route::get('/log1/logistics/assets.php', [AssetsController::class, 'legacy'])->name('log1.logistics.assets.legacy');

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

        Route::middleware('permission:purchase.order,purchase.po.approve,inventory.manage,logistics.documents.view,payables.manage')->prefix('orders')->name('orders.')->controller(OrdersController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/requests/{pr}/quotes', 'saveQuote')->middleware('permission:purchase.order')->name('quotes.store');
            Route::post('/requests/{pr}/quotes/{quote}/delete', 'deleteQuote')->middleware('permission:purchase.order')->name('quotes.destroy');
            Route::post('/requests/{pr}/order', 'store')->middleware('permission:purchase.order')->name('store');
            Route::post('/{po}/review', 'review')->middleware('permission:purchase.po.approve')->name('review');
            Route::post('/{po}/cancel', 'cancel')->middleware('permission:purchase.order')->name('cancel');
            Route::post('/{po}/receive', 'receive')->middleware('permission:inventory.manage')->name('receive');
        });

        Route::middleware('permission:inventory.view,inventory.request,inventory.manage')->prefix('inventory')->name('inventory.')->controller(InventoryController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/requests', 'request')->middleware('permission:inventory.request')->name('request');
            Route::post('/requests/{stockRequest}/cancel', 'cancel')->name('cancel');
            Route::post('/requests/{stockRequest}/reject', 'reject')->middleware('permission:inventory.manage')->name('reject');
            Route::post('/requests/{stockRequest}/issue', 'issue')->middleware('permission:inventory.manage')->name('issue');
            Route::post('/items', 'saveItem')->middleware('permission:inventory.manage')->name('items');
            Route::post('/adjust', 'adjust')->middleware('permission:inventory.manage')->name('adjust');
        });

        Route::middleware('permission:asset.view,asset.manage,maintenance.request,maintenance.manage')->prefix('assets')->name('assets.')->controller(AssetsController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'save')->middleware('permission:asset.manage')->name('save');
            Route::post('/{asset}/issue', 'issue')->middleware('permission:asset.manage')->name('issue');
            Route::post('/{asset}/return', 'takeBack')->middleware('permission:asset.manage')->name('return');
            Route::post('/work-orders', 'report')->middleware('permission:maintenance.request')->name('report');
            Route::post('/work-orders/{workOrder}/assign', 'assign')->middleware('permission:maintenance.manage')->name('assign');
            Route::post('/work-orders/{workOrder}/parts', 'parts')->middleware('permission:maintenance.manage')->name('parts');
            Route::post('/work-orders/{workOrder}/close', 'close')->middleware('permission:maintenance.manage')->name('close');
        });

        Route::middleware('permission:logistics.documents.view')->prefix('documents')->name('documents.')->controller(DocumentsController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'attach')->name('attach');
            Route::get('/files/{attachment}', 'download')->name('download');
        });

        Route::middleware('permission:supplier.manage,purchase.order,payables.manage,logistics.documents.view')->prefix('suppliers')->name('suppliers.')->controller(SuppliersController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('permission:supplier.manage')->name('store');
            Route::post('/{supplier}/review', 'review')->middleware('permission:supplier.manage')->name('review');
        });
    });
});
