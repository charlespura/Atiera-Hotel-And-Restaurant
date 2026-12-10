<?php

use App\Http\Controllers\Core2\Restaurant\MenuController;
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
