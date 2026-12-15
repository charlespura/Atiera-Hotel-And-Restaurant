<?php

use App\Http\Controllers\Booking\AccountController;
use App\Http\Controllers\Booking\FeedbackController;
use App\Http\Controllers\Booking\HomeController;
use App\Http\Controllers\Booking\LostFoundController;
use App\Http\Controllers\Booking\OrderController;
use App\Http\Controllers\Booking\PhotoController;
use Illuminate\Support\Facades\Route;

// The public guest website (legacy public/booking/). No staff sign-in; the old addresses are kept (printed links,
// emails and bookmarks point at them).
Route::get('/booking/photo.php', PhotoController::class)->name('booking.photo');
Route::match(['get', 'post'], '/booking/feedback.php', FeedbackController::class)->name('booking.feedback');
Route::match(['get', 'post'], '/booking/lost-found.php', LostFoundController::class)->name('booking.lost-found');
Route::match(['get', 'post'], '/booking/order.php', OrderController::class)->name('booking.order');
Route::match(['get', 'post'], '/booking/account.php', AccountController::class)->name('booking.account');
Route::match(['get', 'post'], '/booking/index.php', HomeController::class)->name('booking.home');
Route::match(['get', 'post'], '/booking', HomeController::class)->name('booking.root');
