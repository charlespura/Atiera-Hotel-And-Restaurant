<?php

use App\Http\Controllers\Hr1\Applicants\ApplicationController;
use App\Http\Controllers\Hr1\Applicants\FileController as ApplicantFileController;
use App\Http\Controllers\Hr1\Applicants\InterviewsController;
use App\Http\Controllers\Hr1\Applicants\OffersController;
use App\Http\Controllers\Hr1\Applicants\PipelineController;
use App\Http\Controllers\Hr1\Onboarding\RequirementsController;
use App\Http\Controllers\Hr1\Onboarding\TasksController;
use App\Http\Controllers\Hr1\Onboarding\TemplatesController;
use App\Http\Controllers\Hr1\Performance\AppraisalsController;
use App\Http\Controllers\Hr1\Performance\MyAppraisalController;
use App\Http\Controllers\Hr1\Performance\ProbationController;
use App\Http\Controllers\Hr1\Recognition\WallController as RecognitionWallController;
use App\Http\Controllers\Hr1\Recruitment\PostingsController;
use App\Http\Controllers\Hr1\Recruitment\RequisitionsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'session.checks', 'permission:recruitment.requisition.create,recruitment.requisition.approve'])
    ->prefix('hr1/recruitment/requisitions')->name('hr1.recruitment.requisitions.')
    ->controller(RequisitionsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('permission:recruitment.requisition.create')->name('store');
        Route::post('/{requisition}/review', 'review')->middleware('permission:recruitment.requisition.approve')->name('review');
        Route::post('/{requisition}/review-over-budget', 'reviewOverBudget')
            ->middleware(['permission:recruitment.requisition.approve', 'step-up:approve this request over budget'])
            ->name('review-over-budget');
        Route::post('/{requisition}/cancel', 'cancel')->name('cancel');
    });

Route::middleware(['auth', 'session.checks', 'permission:recruitment.job.manage'])
    ->prefix('hr1/recruitment/postings')->name('hr1.recruitment.postings.')
    ->controller(PostingsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'save')->name('save');
        Route::post('/{posting}/transition', 'transition')->name('transition');
    });

Route::middleware(['auth', 'session.checks', 'permission:recruitment.application.view'])
    ->get('/hr1/applicants/pipeline', [PipelineController::class, 'index'])
    ->name('hr1.applicants.pipeline');

Route::middleware(['auth', 'session.checks', 'permission:recruitment.application.view'])
    ->prefix('hr1/applicants/application')->name('hr1.applicants.application.')
    ->controller(ApplicationController::class)->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::post('/actions', 'act')->name('actions');
    });

Route::middleware(['auth', 'session.checks', 'permission:recruitment.interview.schedule,recruitment.interview.feedback'])
    ->prefix('hr1/applicants/interviews')->name('hr1.applicants.interviews.')
    ->controller(InterviewsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/scorecards', 'submitScore')->middleware('permission:recruitment.interview.feedback')->name('scorecards.submit');
    });

Route::middleware(['auth', 'session.checks', 'permission:recruitment.offer.create,recruitment.offer.approve'])
    ->get('/hr1/applicants/offers', [OffersController::class, 'index'])
    ->name('hr1.applicants.offers');
Route::get('/hr1/onboarding/tasks.php', [TasksController::class, 'legacy'])->name('hr1.onboarding.tasks.legacy');
Route::get('/hr1/onboarding/templates.php', [TemplatesController::class, 'legacy'])->name('hr1.onboarding.templates.legacy');
Route::get('/hr1/performance/appraisals.php', [AppraisalsController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('hr1.performance.appraisals.legacy');
Route::get('/hr1/performance/my-appraisal.php', [MyAppraisalController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('hr1.performance.my-appraisal.legacy');
Route::get('/hr1/performance/myAppraisal.php', [MyAppraisalController::class, 'legacy'])->middleware(['auth', 'session.checks']);
Route::get('/hr1/performance/probation.php', [ProbationController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('hr1.performance.probation.legacy');
Route::get('/hr1/recognition/wall.php', [RecognitionWallController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('hr1.recognition.wall.legacy');

Route::middleware(['auth', 'session.checks', 'permission:onboarding.task.view'])
    ->prefix('hr1/onboarding/tasks')->name('hr1.onboarding.tasks.')
    ->controller(TasksController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/actions', 'act')->name('actions');
    });

Route::middleware(['auth', 'session.checks', 'permission:onboarding.template.manage'])
    ->prefix('hr1/onboarding/templates')->name('hr1.onboarding.templates.')
    ->controller(TemplatesController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'save')->name('save');
        Route::post('/delete', 'delete')->name('delete');
    });

Route::middleware(['auth', 'session.checks', 'permission:performance.review,performance.manage'])
    ->prefix('hr1/performance/appraisals')->name('hr1.performance.appraisals.')
    ->controller(AppraisalsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'index')->name('actions');
    });

Route::middleware(['auth', 'session.checks', 'permission:performance.self'])
    ->prefix('hr1/performance/my-appraisal')->name('hr1.performance.my-appraisal.')
    ->controller(MyAppraisalController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'index')->name('actions');
    });

Route::middleware(['auth', 'session.checks', 'permission:probation.review.submit,probation.review.approve'])
    ->prefix('hr1/performance/probation')->name('hr1.performance.probation.')
    ->controller(ProbationController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'index')->name('actions');
    });

Route::middleware(['auth', 'session.checks', 'permission:recognition.post'])
    ->prefix('hr1/recognition/wall')->name('hr1.recognition.wall.')
    ->controller(RecognitionWallController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'act')->name('actions');
    });

Route::middleware(['auth', 'session.checks', 'permission:onboarding.document.verify'])
    ->prefix('hr1/onboarding/requirements')->name('hr1.onboarding.requirements.')
    ->controller(RequirementsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/review', 'review')->name('review');
    });

// Private HR files (résumés, cover letters, requirements, 201-file documents); each kind checks its own permission.
Route::get('/hr1/applicants/file', [ApplicantFileController::class, 'show'])
    ->middleware(['auth', 'session.checks'])->name('hr1.applicants.file');
Route::get('/hr1/applicants/file.php', [ApplicantFileController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr1.applicants.file.legacy');
