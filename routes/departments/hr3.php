<?php

use App\Http\Controllers\Hr3\Leave\LeaveTypeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'session.checks', 'permission:leave.approve'])
    ->match(['get', 'post'], '/hr3/leave/leave-type', [LeaveTypeController::class, 'index'])
    ->name('hr3.leave.types');

Route::get('/hr3/leave/leave-type.php', [LeaveTypeController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.leave.types.legacy');
