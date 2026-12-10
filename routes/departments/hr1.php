<?php

use App\Http\Controllers\Hr1\Recruitment\RequisitionsController;
use App\Http\Controllers\Hr1\Applicants\ApplicationController;
use App\Http\Controllers\Hr1\Applicants\InterviewsController;
use App\Http\Controllers\Hr1\Applicants\OffersController;
use App\Http\Controllers\Hr1\Applicants\PipelineController;
use App\Http\Controllers\Hr1\Onboarding\RequirementsController;
use App\Http\Controllers\Hr1\Recruitment\PostingsController;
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
Route::middleware(['auth', 'session.checks', 'permission:onboarding.document.verify'])
    ->prefix('hr1/onboarding/requirements')->name('hr1.onboarding.requirements.')
    ->controller(RequirementsController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/review', 'review')->name('review');
    });
