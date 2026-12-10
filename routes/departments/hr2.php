<?php

use App\Http\Controllers\Hr2\Competency\AssessmentsController;
use App\Http\Controllers\Hr2\Competency\LibraryController;
use App\Http\Controllers\Hr2\Ess\DocumentsController;
use App\Http\Controllers\Hr2\Ess\HomeController;
use App\Http\Controllers\Hr2\Ess\PayslipsController;
use App\Http\Controllers\Hr2\Ess\ProfileRequestsController;
use App\Http\Controllers\Hr2\Ess\ResignController;
use App\Http\Controllers\Hr2\Learning\CourseController;
use App\Http\Controllers\Hr2\Learning\CoursesController;
use App\Http\Controllers\Hr2\Learning\MyLearningController;
use App\Http\Controllers\Hr2\Succession\PlansController;
use App\Http\Controllers\Hr2\Training\SessionsController;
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

Route::middleware(['auth', 'session.checks', 'permission:learning.course.enroll'])
    ->match(['get', 'post'], '/hr2/learning/my-learning', [MyLearningController::class, 'index'])
    ->name('hr2.learning.my-learning');

Route::middleware(['auth', 'session.checks', 'permission:learning.course.enroll,learning.course.manage'])
    ->get('/hr2/learning/courses', [CoursesController::class, 'index'])
    ->name('hr2.learning.courses');
Route::middleware(['auth', 'session.checks', 'permission:learning.course.enroll,learning.course.manage'])
    ->post('/hr2/learning/courses', [CoursesController::class, 'act'])
    ->name('hr2.learning.courses.actions');

Route::middleware(['auth', 'session.checks', 'permission:learning.course.enroll,learning.course.manage'])
    ->match(['get', 'post'], '/hr2/learning/course', [CourseController::class, 'show'])
    ->name('hr2.learning.course');

Route::middleware(['auth', 'session.checks', 'permission:ess.profile.update'])
    ->get('/hr2/ess/home', [HomeController::class, 'index'])
    ->name('hr2.ess.home');

Route::middleware(['auth', 'session.checks', 'permission:payslip.view'])
    ->get('/hr2/ess/payslips', [PayslipsController::class, 'index'])
    ->name('hr2.ess.payslips');

Route::middleware(['auth', 'session.checks', 'permission:training.session.manage,training.attendance.mark'])
    ->match(['get', 'post'], '/hr2/training/sessions', [SessionsController::class, 'show'])
    ->name('hr2.training.sessions');

Route::middleware(['auth', 'session.checks', 'permission:document.request,document.manage'])
    ->match(['get', 'post'], '/hr2/ess/documents', [DocumentsController::class, 'index'])
    ->name('hr2.ess.documents');

Route::middleware(['auth', 'session.checks', 'permission:ess.profile.update,ess.request.approve'])
    ->match(['get', 'post'], '/hr2/ess/profile-requests', [ProfileRequestsController::class, 'index'])
    ->name('hr2.ess.profile-requests');

Route::middleware(['auth', 'session.checks', 'permission:separation.request'])
    ->match(['get', 'post'], '/hr2/ess/resign', [ResignController::class, 'index'])
    ->name('hr2.ess.resign');

Route::middleware(['auth', 'session.checks', 'permission:succession.plan.view'])
    ->get('/hr2/succession/plans', [PlansController::class, 'index'])
    ->name('hr2.succession.plans');
Route::middleware(['auth', 'session.checks', 'permission:succession.plan.manage'])
    ->post('/hr2/succession/plans', [PlansController::class, 'act'])
    ->name('hr2.succession.plans.actions');
