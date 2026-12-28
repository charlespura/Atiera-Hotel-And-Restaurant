<?php

use App\Http\Controllers\Core1\Hotel\FrontdeskController;
use App\Http\Controllers\Core1\Hotel\GuestsController;
use App\Http\Controllers\Core1\Hotel\HousekeepingController;
use App\Http\Controllers\Core1\Hotel\LostFoundController;
use App\Http\Controllers\Core1\Hotel\LoyaltyController;
use App\Http\Controllers\Core1\Hotel\PaymentSlipsController;
use App\Http\Controllers\Core1\Hotel\ReservationsController;
use App\Http\Controllers\Core1\Hotel\RoomsController;
use App\Http\Controllers\Core1\Hotel\WebsiteController;
use Illuminate\Support\Facades\Route;

Route::get('/core1/hotel/guests.php', [GuestsController::class, 'legacy'])->name('core1.guests.legacy');

Route::middleware(['auth', 'session.checks', 'permission:guest.manage'])
    ->prefix('core1/hotel/guests')->name('core1.guests.')
    ->controller(GuestsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/{guest}', 'update')->name('update');
        Route::post('/{guest}/feedback', 'feedback')->name('feedback');
    });

Route::get('/core1/hotel/loyalty.php', [LoyaltyController::class, 'legacy'])->name('core1.loyalty.legacy');

Route::middleware(['auth', 'session.checks', 'permission:loyalty.enroll,loyalty.manage'])
    ->prefix('core1/hotel/loyalty')->name('core1.loyalty.')
    ->controller(LoyaltyController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'enroll')->middleware('permission:loyalty.enroll')->name('enroll');
        Route::post('/rules', 'saveRules')->middleware(['permission:loyalty.manage', 'step-up:change the loyalty rules'])->name('rules');
        Route::post('/{member}/points', 'adjust')->name('points'); // a different manager's PIN approves these two
        Route::post('/{member}/email', 'changeEmail')->name('email');
        Route::post('/{member}/birthday', 'birthday')->name('birthday');
        Route::post('/{member}/status', 'status')->middleware('permission:loyalty.manage')->name('status');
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
        Route::post('/{reservation}/bill', 'printBill')->name('bill.print');
        Route::get('/{reservation}/bill/{print}', 'bill')->name('bill');
        Route::post('/{reservation}/bill-email', 'emailBill')->name('bill.email');
        Route::post('/{reservation}/city-ledger', 'cityLedger')->name('city-ledger');
        Route::post('/{reservation}/checkout', 'checkOut')->name('checkout');
        Route::post('/{reservation}/settle', 'settle')->name('settle');
        Route::post('/{reservation}/move', 'move')->name('move');
        Route::post('/{reservation}/senior-pwd', 'seniorPwd')->name('senior-pwd');
        Route::post('/{reservation}/items/{item}/own-use', 'ownUse')->name('own-use');
        Route::post('/{reservation}/refund', 'refundBalance')->name('refund');
        Route::post('/{reservation}/points-code', 'pointsCode')->name('points.code');
        Route::post('/{reservation}/points', 'usePoints')->name('points.use');
        Route::delete('/{reservation}/points', 'returnPoints')->name('points.return');
    });

// The slip of a deposit (taken on the reservation) or a payment (taken at the front desk).
Route::middleware(['auth', 'session.checks', 'permission:frontdesk.manage,reservation.manage'])
    ->prefix('core1/hotel/payment-slips')->name('core1.payment-slips.')
    ->controller(PaymentSlipsController::class)->group(function (): void {
        Route::post('/{item}', 'print')->name('print');
        Route::get('/{item}/{print}', 'show')->name('show');
    });

Route::get('/core1/hotel/housekeeping.php', [HousekeepingController::class, 'legacy'])->name('core1.housekeeping.legacy');

Route::middleware(['auth', 'session.checks', 'permission:housekeeping.view,housekeeping.manage'])
    ->prefix('core1/hotel/housekeeping')->name('core1.housekeeping.')
    ->controller(HousekeepingController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/report', 'reportProblem')->name('report');
        Route::post('/{task}/start', 'start')->name('start');
        Route::post('/{task}/finish', 'finish')->name('finish');
        Route::middleware('permission:housekeeping.manage')->group(function (): void {
            Route::post('/plan', 'plan')->name('plan');
            Route::post('/rooms/{room}/status', 'roomStatus')->name('rooms.status');
            Route::post('/{task}/assign', 'assign')->name('assign');
            Route::post('/{task}/inspect', 'inspect')->name('inspect');
        });
    });

Route::get('/core1/hotel/website.php', [WebsiteController::class, 'legacy'])->name('core1.website.legacy');

Route::middleware(['auth', 'session.checks', 'permission:room.manage'])
    ->prefix('core1/hotel/website')->name('core1.website.')
    ->controller(WebsiteController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'saveDetails')->name('save');
        Route::post('/photos/{slot}', 'uploadPhoto')->name('photos.upload');
        Route::post('/photos/{slot}/{photo}/first', 'showFirst')->name('photos.first');
        Route::delete('/photos/{slot}/{photo}', 'removePhoto')->name('photos.remove');
    });

Route::get('/core1/hotel/lost-found.php', [LostFoundController::class, 'legacy'])->name('core1.lostfound.legacy');

Route::middleware(['auth', 'session.checks', 'permission:lostfound.report,lostfound.manage,lostfound.dispose'])
    ->prefix('core1/hotel/lost-found')->name('core1.lostfound.')
    ->controller(LostFoundController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/{item}/file/{kind}', 'file')->whereIn('kind', ['photo', 'letter'])->name('file');
        Route::post('/report', 'report')->middleware('permission:lostfound.report')->name('report');
        Route::middleware('permission:lostfound.manage')->group(function (): void {
            Route::post('/inquiries', 'inquiryCreate')->name('inquiries.create');
            Route::post('/inquiries/{inquiry}/close', 'inquiryClose')->name('inquiries.close');
            Route::post('/{item}/receive', 'receive')->name('receive');
            Route::post('/{item}/move', 'move')->name('move');
            Route::post('/{item}/inquiry-from-stay', 'inquiryFromStay')->name('inquiry-from-stay');
            Route::post('/{item}/match', 'match')->name('match');
            Route::post('/{item}/unmatch', 'unmatch')->name('unmatch');
            Route::post('/{item}/resend-code', 'resendCode')->name('resend-code');
            Route::post('/{item}/release', 'release')->name('release');
            Route::post('/{item}/propose-disposal', 'proposeDisposal')->name('propose-disposal');
        });
        Route::post('/{item}/dispose', 'decideDisposal')->middleware('permission:lostfound.dispose')->name('dispose');
    });
