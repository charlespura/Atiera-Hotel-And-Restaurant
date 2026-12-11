<?php

use App\Http\Controllers\Hr4\Analytics\OverviewController as AnalyticsOverviewController;
use App\Http\Controllers\Hr4\Benefits\MyBenefitsController;
use App\Http\Controllers\Hr4\Benefits\PlansController as BenefitPlansController;
use App\Http\Controllers\Hr4\Benefits\TypesController as BenefitTypesController;
use App\Http\Controllers\Hr4\Compensation\AdjustmentsController;
use App\Http\Controllers\Hr4\Compensation\GradesController;
use App\Http\Controllers\Hr4\Loans\MyLoansController;
use App\Http\Controllers\Hr4\Loans\RequestsController as LoanRequestsController;
use App\Http\Controllers\Hr4\Loans\TypesController as LoanTypesController;
use App\Http\Controllers\Hr4\Payroll\ContributionsController;
use App\Http\Controllers\Hr4\Payroll\PeriodsController as PayrollPeriodsController;
use App\Http\Controllers\Hr4\Payroll\RemittancesController;
use App\Http\Controllers\Hr4\Payroll\ServiceChargeController;
use App\Http\Controllers\Hr4\Separation\TypesController as SeparationTypesController;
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

Route::middleware(['auth', 'session.checks', 'permission:compensation.manage,compensation.approve'])
    ->match(['get', 'post'], '/hr4/compensation/grades', [GradesController::class, 'index'])
    ->name('hr4.compensation.grades');
Route::get('/hr4/compensation/grades.php', [GradesController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr4.compensation.grades.legacy');

Route::middleware(['auth', 'session.checks', 'permission:compensation.manage,compensation.approve'])
    ->match(['get', 'post'], '/hr4/compensation/adjustments', [AdjustmentsController::class, 'index'])
    ->name('hr4.compensation.adjustments');
Route::get('/hr4/compensation/adjustments.php', [AdjustmentsController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr4.compensation.adjustments.legacy');

Route::middleware(['auth', 'session.checks', 'permission:separation.approve'])
    ->match(['get', 'post'], '/hr4/separation/types', [SeparationTypesController::class, 'index'])
    ->name('hr4.separation.types');
Route::get('/hr4/separation/types.php', [SeparationTypesController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr4.separation.types.legacy');

Route::middleware(['auth', 'session.checks', 'permission:loan.manage'])
    ->match(['get', 'post'], '/hr4/loans/types', [LoanTypesController::class, 'index'])
    ->name('hr4.loans.types');
Route::get('/hr4/loans/types.php', [LoanTypesController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr4.loans.types.legacy');

Route::middleware(['auth', 'session.checks', 'permission:loan.request'])
    ->match(['get', 'post'], '/hr4/loans/my-loans', [MyLoansController::class, 'index'])
    ->name('hr4.loans.my-loans');
Route::get('/hr4/loans/my-loans.php', [MyLoansController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr4.loans.my-loans.legacy');

Route::middleware(['auth', 'session.checks', 'permission:loan.approve,loan.manage'])
    ->match(['get', 'post'], '/hr4/loans/requests', [LoanRequestsController::class, 'index'])
    ->name('hr4.loans.requests');
Route::get('/hr4/loans/requests.php', [LoanRequestsController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr4.loans.requests.legacy');

Route::middleware(['auth', 'session.checks', 'permission:analytics.view'])
    ->get('/hr4/analytics/overview', [AnalyticsOverviewController::class, 'index'])
    ->name('hr4.analytics.overview');
Route::get('/hr4/analytics/overview.php', [AnalyticsOverviewController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr4.analytics.overview.legacy');

Route::middleware(['auth', 'session.checks', 'permission:payroll.run,payroll.approve'])
    ->match(['get', 'post'], '/hr4/payroll/contributions', [ContributionsController::class, 'index'])
    ->name('hr4.payroll.contributions');
Route::get('/hr4/payroll/contributions.php', [ContributionsController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr4.payroll.contributions.legacy');

Route::middleware(['auth', 'session.checks', 'permission:payroll.run,payroll.approve,fin.reports.view'])
    ->match(['get', 'post'], '/hr4/payroll/remittances', [RemittancesController::class, 'index'])
    ->name('hr4.payroll.remittances');
Route::get('/hr4/payroll/remittances.php', [RemittancesController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr4.payroll.remittances.legacy');

Route::middleware(['auth', 'session.checks', 'permission:payroll.run,payroll.approve'])
    ->match(['get', 'post'], '/hr4/payroll/service-charge', [ServiceChargeController::class, 'index'])
    ->name('hr4.payroll.service-charge');
Route::get('/hr4/payroll/service-charge.php', [ServiceChargeController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr4.payroll.service-charge.legacy');

Route::middleware(['auth', 'session.checks', 'permission:payroll.run,payroll.approve,payroll.release'])
    ->match(['get', 'post'], '/hr4/payroll/periods', [PayrollPeriodsController::class, 'index'])
    ->name('hr4.payroll.periods');
Route::post('/hr4/payroll/periods/approve', [PayrollPeriodsController::class, 'approve'])
    ->middleware(['auth', 'session.checks', 'permission:payroll.approve', 'step-up:approve payroll'])->name('hr4.payroll.periods.approve');
Route::post('/hr4/payroll/periods/reopen', [PayrollPeriodsController::class, 'reopen'])
    ->middleware(['auth', 'session.checks', 'permission:payroll.approve', 'step-up:send payroll back'])->name('hr4.payroll.periods.reopen');
Route::get('/hr4/payroll/periods.php', [PayrollPeriodsController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr4.payroll.periods.legacy');
