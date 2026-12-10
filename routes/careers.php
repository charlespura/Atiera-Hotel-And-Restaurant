<?php

use App\Http\Controllers\Careers\CareersController;
use Illuminate\Support\Facades\Route;

Route::middleware('applicant.session')->prefix('careers')->group(function (): void {
    Route::get('/', [CareersController::class, 'index'])->name('careers.index');
    Route::get('/index.php', [CareersController::class, 'index']);
    Route::get('/account', [CareersController::class, 'account'])->name('careers.account');
    Route::get('/account.php', [CareersController::class, 'account']);
    Route::post('/account', [CareersController::class, 'accountAction']);
    Route::post('/account.php', [CareersController::class, 'accountAction']);
    Route::match(['get', 'post'], '/apply', [CareersController::class, 'apply'])->middleware('applicant.verified');
    Route::match(['get', 'post'], '/apply.php', [CareersController::class, 'apply'])->middleware('applicant.verified');
    Route::get('/my-applications', [CareersController::class, 'myApplications'])->middleware('applicant.verified');
    Route::get('/my-applications.php', [CareersController::class, 'myApplications'])->middleware('applicant.verified');
    Route::post('/my-applications', [CareersController::class, 'applicationAction'])->middleware('applicant.verified');
    Route::post('/my-applications.php', [CareersController::class, 'applicationAction'])->middleware('applicant.verified');
    Route::match(['get', 'post'], '/profile', [CareersController::class, 'profile'])->middleware('applicant.verified');
    Route::match(['get', 'post'], '/profile.php', [CareersController::class, 'profile'])->middleware('applicant.verified');
    Route::get('/file', [CareersController::class, 'file'])->middleware('applicant.verified');
    Route::get('/file.php', [CareersController::class, 'file'])->middleware('applicant.verified');
});
