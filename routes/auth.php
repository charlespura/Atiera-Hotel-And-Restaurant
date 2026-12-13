<?php

use App\Http\Controllers\Auth\AccountController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\SecurityController;
use App\Http\Controllers\Auth\SignInLinkController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Sign-in (legacy index.php and public/shared/user/*.php). Rules: App\Support\Auth\LoginSecurity, docs/login-security.md.
Route::get('/', [LoginController::class, 'show'])->name('home');
Route::get('/index.php', [LoginController::class, 'show'])->name('auth.login');
Route::post('/index.php', [LoginController::class, 'submit'])->name('auth.login.submit');
// The web server runs public/index.php for /index.php, so Laravel sees the form's POST to index.php as a POST to /.
Route::post('/', [LoginController::class, 'submit'])->name('auth.login.submit.root');
Route::match(['get', 'post'], '/logout.php', [AccountController::class, 'logout'])->name('auth.logout');

Route::prefix('/shared/user')->group(function (): void {
    Route::match(['get', 'post'], '/forgot-password.php', [AccountController::class, 'forgot'])->name('auth.forgot');
    Route::match(['get', 'post'], '/reset-password.php', [AccountController::class, 'reset'])->name('auth.reset');
    Route::get('/verify-email.php', [AccountController::class, 'verifyEmail'])->name('auth.verify-email');
    Route::match(['get', 'post'], '/not-me.php', [AccountController::class, 'notMe'])->name('auth.not-me');
    Route::get('/terms.php', [AccountController::class, 'terms'])->name('auth.terms');
    Route::get('/privacy-policy.php', [AccountController::class, 'privacy'])->name('auth.privacy');

    Route::post('/passkey-login.php', [SignInLinkController::class, 'passkeyLogin'])->name('auth.passkey.login');
    Route::post('/generate-quick-code.php', [SignInLinkController::class, 'generate'])->defaults('kind', 'code')->name('auth.quick.generate');
    Route::get('/check-code-status.php', [SignInLinkController::class, 'status'])->defaults('kind', 'code')->name('auth.quick.status');
    Route::get('/quick-login-redirect.php', [SignInLinkController::class, 'redeem'])->defaults('kind', 'code')->name('auth.quick.redeem');
    Route::post('/generate-qr-login.php', [SignInLinkController::class, 'generate'])->defaults('kind', 'qr')->name('auth.qr.generate');
    Route::get('/check-qr-login-status.php', [SignInLinkController::class, 'status'])->defaults('kind', 'qr')->name('auth.qr.status');
    Route::get('/qr-login-redirect.php', [SignInLinkController::class, 'redeem'])->defaults('kind', 'qr')->name('auth.qr.redeem');

    Route::middleware(['auth', 'session.checks'])->group(function (): void {
        Route::post('/keepalive.php', [AccountController::class, 'keepalive'])->name('auth.keepalive');
        Route::post('/passkey-register.php', [SignInLinkController::class, 'passkeyRegister'])->name('auth.passkey.register');
        Route::get('/security', [SecurityController::class, 'index'])->name('shared.user.security');
        Route::post('/security', [SecurityController::class, 'act'])->name('shared.user.security.act');
        Route::get('/quick-signin', [SignInLinkController::class, 'approvePage'])->name('shared.user.quick-signin');
        Route::post('/quick-signin', [SignInLinkController::class, 'approve'])->name('shared.user.quick-signin.act');
    });
    // Old addresses of the two signed-in pages (308, query kept).
    foreach (['security', 'quick-signin'] as $page) {
        Route::get("/$page.php", fn (Request $request) => redirect("/shared/user/$page".($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308));
    }
});
