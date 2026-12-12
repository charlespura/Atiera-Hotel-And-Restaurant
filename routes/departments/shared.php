<?php

use App\Http\Controllers\Shared\Employee\ContractTypeController;
use Illuminate\Support\Facades\Route;

// Shared pages (employee, RBAC, approvals, announcements, helpdesk, executive, settings, user). Each page keeps its
// .php address as a 308 redirect for old links; forms already open on a legacy page still post there.

Route::middleware(['auth', 'session.checks', 'permission:employee.edit'])
    ->match(['get', 'post'], '/shared/employee/contract-type', [ContractTypeController::class, 'index'])
    ->name('shared.employee.contract-type');
Route::get('/shared/employee/contract-type.php', [ContractTypeController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('shared.employee.contract-type.legacy');
