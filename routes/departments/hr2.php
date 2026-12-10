<?php

use App\Http\Controllers\Hr2\Competency\AssessmentsController;
use App\Http\Controllers\Hr2\Competency\LibraryController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'session.checks', 'permission:competency.manage,competency.assess'])
    ->prefix('hr2/competency/library')->name('hr2.competency.library.')
    ->controller(LibraryController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'act')->middleware('permission:competency.manage')->name('actions');
    });

Route::middleware(['auth', 'session.checks', 'permission:competency.assess'])
    ->match(['get', 'post'], '/hr2/competency/assessments', [AssessmentsController::class, 'index'])
    ->name('hr2.competency.assessments');
