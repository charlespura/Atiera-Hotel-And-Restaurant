<?php

use App\Http\Controllers\Core2\Restaurant\BanquetsController;
use App\Http\Controllers\Core2\Restaurant\KitchenController;
use App\Http\Controllers\Core2\Restaurant\MenuController;
use App\Http\Controllers\Core2\Restaurant\PosController;
use App\Http\Controllers\Core2\Restaurant\QrController;
use App\Http\Controllers\Core2\Restaurant\TablesController;
use Illuminate\Support\Facades\Route;

Route::get('/core2/restaurant/menu.php', [MenuController::class, 'legacy'])->name('core2.menu.legacy');

Route::middleware(['auth', 'session.checks', 'permission:menu.manage'])
    ->prefix('core2/restaurant/menu')->name('core2.menu.')
    ->controller(MenuController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/items', 'saveItem')->name('items.save');
        Route::post('/items/{item}/toggle', 'toggle')->name('items.toggle');
        Route::post('/items/{item}/recipe', 'addRecipe')->name('recipe.add');
        Route::delete('/items/{item}/recipe/{stockItem}', 'removeRecipe')->name('recipe.remove');
        Route::post('/outlets', 'saveOutlet')->name('outlets.save');
        Route::post('/photos/{ownerType}/{ownerId}', 'uploadPhoto')->whereIn('ownerType', ['menu_item', 'outlet'])->name('photos.upload');
        Route::post('/photos/{ownerType}/{ownerId}/{photo}/first', 'showFirst')->whereIn('ownerType', ['menu_item', 'outlet'])->name('photos.first');
        Route::delete('/photos/{ownerType}/{ownerId}/{photo}', 'removePhoto')->whereIn('ownerType', ['menu_item', 'outlet'])->name('photos.remove');
    });

Route::get('/core2/restaurant/tables.php', [TablesController::class, 'legacy'])->name('core2.tables.legacy');

Route::middleware(['auth', 'session.checks', 'permission:table.manage'])
    ->prefix('core2/restaurant/tables')->name('core2.tables.')
    ->controller(TablesController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'book')->name('book');
        Route::post('/setup', 'saveTable')->name('setup');
        Route::post('/{booking}/confirm', 'confirm')->name('confirm');
        Route::post('/{booking}/decline', 'decline')->name('decline');
        Route::post('/{booking}/seat', 'seat')->name('seat');
        Route::post('/{booking}/close', 'close')->name('close');
    });

Route::get('/core2/restaurant/pos.php', [PosController::class, 'legacy'])->name('core2.pos.legacy');

Route::middleware(['auth', 'session.checks', 'permission:pos.use,pos.supervise'])
    ->prefix('core2/restaurant/pos')->name('core2.pos.')
    ->controller(PosController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/{order}/print', 'printPaper')->name('print');
        Route::middleware('permission:pos.use')->group(function (): void {
            Route::post('/open', 'open')->name('open');
            Route::post('/{order}/lines', 'add')->name('lines.add');
            Route::post('/{order}/lines/{line}', 'changeLine')->name('lines.change');
            Route::delete('/{order}/lines/{line}', 'remove')->name('lines.remove');
            Route::post('/{order}/send', 'send')->name('send');
            Route::post('/{order}/served', 'served')->name('served');
            Route::post('/{order}/lines/{line}/void', 'voidLine')->name('lines.void');
            Route::post('/{order}/discount', 'discount')->name('discount');
            Route::delete('/{order}/discount', 'removeDiscount')->name('discount.remove');
            Route::post('/{order}/senior-pwd', 'seniorPwd')->name('senior-pwd');
            Route::post('/{order}/member', 'attachMember')->name('member');
            Route::delete('/{order}/member', 'detachMember')->name('member.remove');
            Route::post('/{order}/points-code', 'pointsCode')->name('points.code');
            Route::post('/{order}/points', 'usePoints')->name('points.use');
            Route::delete('/{order}/points', 'returnPoints')->name('points.return');
            Route::post('/{order}/pay', 'pay')->name('pay');
            Route::post('/{order}/room', 'room')->name('room');
            Route::post('/{order}/void', 'voidOrder')->name('void');
        });
    });

Route::get('/core2/restaurant/kitchen.php', [KitchenController::class, 'legacy'])->name('core2.kitchen.legacy');

Route::middleware(['auth', 'session.checks', 'permission:kitchen.view'])
    ->prefix('core2/restaurant/kitchen')->name('core2.kitchen.')
    ->controller(KitchenController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'move')->name('move');
    });

Route::get('/core2/restaurant/qr.php', [QrController::class, 'legacy'])->name('core2.qr.legacy');

Route::middleware(['auth', 'session.checks', 'permission:pos.use,table.manage,pos.supervise'])
    ->prefix('core2/restaurant/qr')->name('core2.qr.')
    ->controller(QrController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/{qrOrder}/accept', 'accept')->name('accept');
        Route::post('/{qrOrder}/reject', 'reject')->name('reject');
        Route::post('/codes', 'newCode')->name('codes');
        Route::post('/toggle', 'toggle')->name('toggle');
        Route::post('/kiosks', 'saveKiosk')->name('kiosks.save');
        Route::post('/kiosks/settings', 'kioskSetting')->name('kiosks.settings');
        Route::post('/kiosks/{kiosk}/key', 'kioskKey')->name('kiosks.key');
        Route::post('/kiosks/{kiosk}/active', 'kioskActive')->name('kiosks.active');
    });

Route::get('/core2/restaurant/banquets.php', [BanquetsController::class, 'legacy'])->name('core2.banquets.legacy');

Route::middleware(['auth', 'session.checks', 'permission:banquet.manage'])
    ->prefix('core2/restaurant/banquets')->name('core2.banquets.')
    ->controller(BanquetsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/{event}/update', 'update')->name('update');
        Route::post('/{event}/confirm', 'confirm')->name('confirm');
        Route::post('/{event}/deposit', 'deposit')->name('deposit');
        Route::post('/{event}/complete', 'complete')->name('complete');
        Route::post('/{event}/cancel', 'cancel')->name('cancel');
    });
