<?php

use App\Http\Controllers\Hr4\Benefits\MyBenefitsController;
use App\Http\Controllers\Hr4\Benefits\PlansController as BenefitPlansController;
use App\Http\Controllers\Hr4\Benefits\TypesController as BenefitTypesController;
use Illuminate\Support\Facades\Route;

// HR4 Compensation and HCM. Each page keeps a .php address that redirects (308) for old links;
// forms already open on a legacy page still post to the legacy page (public/legacy.php lets POST through).

Route::middleware(['auth', 'session.checks', 'permission:benefits.manage'])
    ->match(['get', 'post'], '/hr4/benefits/types', [BenefitTypesController::class, 'index'])
    ->name('hr4.benefits.types');
Route::get('/hr4/benefits/types.php', [BenefitTypesController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr4.benefits.types.legacy');

Route::middleware(['auth', 'session.checks', 'permission:benefits.manage'])
    ->match(['get', 'post'], '/hr4/benefits/plans', [BenefitPlansController::class, 'index'])
    ->name('hr4.benefits.plans');
Route::get('/hr4/benefits/plans.php', [BenefitPlansController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr4.benefits.plans.legacy');

Route::middleware(['auth', 'session.checks', 'permission:benefits.enroll'])
    ->match(['get', 'post'], '/hr4/benefits/my-benefits', [MyBenefitsController::class, 'index'])
    ->name('hr4.benefits.my-benefits');
Route::get('/hr4/benefits/my-benefits.php', [MyBenefitsController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr4.benefits.my-benefits.legacy');
