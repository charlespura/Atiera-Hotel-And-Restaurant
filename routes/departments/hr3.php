<?php

use App\Models\User;
use App\Http\Controllers\Hr3\Claims\ClaimsController;
use App\Http\Controllers\Hr3\Claims\ClaimsSummaryController;
use App\Http\Controllers\Hr3\Claims\ClaimsViewController;
use App\Http\Controllers\Hr3\Claims\EmployeeClaimsDetailController;
use App\Http\Controllers\Hr3\Claims\EmployeeClaimsListController;
use App\Http\Controllers\Hr3\Claims\ExpensesTypeController;
use App\Http\Controllers\Hr3\Claims\ViewAssignClaimController;
use App\Http\Controllers\Hr3\Leave\EmployeeLeaveBalanceController;
use App\Http\Controllers\Hr3\Leave\LeaveBalanceController;
use App\Http\Controllers\Hr3\Leave\LeaveBlackoutController;
use App\Http\Controllers\Hr3\Leave\LeaveCalendarController;
use App\Http\Controllers\Hr3\Leave\LeaveRequestController;
use App\Http\Controllers\Hr3\Leave\LeaveTypeController;
use App\Http\Controllers\Hr3\Overtime\OfficialBusinessController;
use App\Http\Controllers\Hr3\Overtime\RequestsController;
use App\Http\Controllers\Hr3\Shift\AddShiftController;
use App\Http\Controllers\Hr3\Shift\AutoBalanceController;
use App\Http\Controllers\Hr3\Shift\CalendarController;
use App\Http\Controllers\Hr3\Shift\DiscordCallbackController;
use App\Http\Controllers\Hr3\Shift\HolidayController;
use App\Http\Controllers\Hr3\Shift\NoShiftController;
use App\Http\Controllers\Hr3\Shift\PdfreportController;
use App\Http\Controllers\Hr3\Shift\PublishController;
use App\Http\Controllers\Hr3\Shift\ReqShiftController;
use App\Http\Controllers\Hr3\Shift\RosterController;
use App\Http\Controllers\Hr3\Shift\ScheduleExportController;
use App\Http\Controllers\Hr3\Shift\StatusTypeController;
use App\Http\Controllers\Hr3\Shift\ViewShiftController;
use App\Http\Controllers\Hr3\Staffing\PlannerController;
use App\Http\Controllers\Hr3\TimeAttendance\AbsenceDetectionController;
use App\Http\Controllers\Hr3\TimeAttendance\AbsenceManagementController;
use App\Http\Controllers\Hr3\TimeAttendance\AttendanceReportController;
use App\Http\Controllers\Hr3\TimeAttendance\CorrectionsController;
use App\Http\Controllers\Hr3\TimeAttendance\ExceptionsController;
use App\Http\Controllers\Hr3\TimeAttendance\RulesController;
use App\Http\Controllers\Hr3\TimeAttendance\TimeController;
use App\Http\Controllers\Hr3\TimeCheck\KioskController;
use App\Http\Controllers\Hr3\TimeCheck\OfficeLocationController;
use App\Http\Controllers\Hr3\Timesheet\CutoffController;
use App\Http\Controllers\Hr3\Timesheet\Timesheet15dayController;
use App\Http\Controllers\Hr3\Timesheet\TimesheetController;
use App\Http\Controllers\Hr3\Timesheet\TimesheetReportController;
use App\Http\Controllers\LegacyAddressController;
use App\Http\Middleware\ClaimsSummarySession;
use App\Hr3\TimeCheck\Hr3Files;
use App\Support\Access;
use App\Shared\Navigation\Shell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'session.checks', 'permission:attendance.view'])
    ->match(['get', 'post'], '/hr3/time-attendance/time', [TimeController::class, 'index'])
    ->name('hr3.time-attendance.time');
Route::get('/hr3/time-attendance/time.php', [TimeController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.time-attendance.time.legacy');
Route::post('/hr3/time-attendance/time.php', [TimeController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:attendance.view']);

Route::middleware(['auth', 'session.checks', 'permission:attendance.view'])
    ->match(['get', 'post'], '/hr3/time-attendance/absence-management', [AbsenceManagementController::class, 'index'])
    ->name('hr3.time-attendance.absences');
Route::get('/hr3/time-attendance/absence-management.php', [AbsenceManagementController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.time-attendance.absences.legacy');
Route::post('/hr3/time-attendance/absence-management.php', [AbsenceManagementController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:attendance.view']);

Route::middleware(['auth', 'session.checks', 'permission:attendance.correction.request,attendance.correction.approve'])
    ->match(['get', 'post'], '/hr3/time-attendance/corrections', [CorrectionsController::class, 'index'])
    ->name('hr3.time-attendance.corrections');
Route::get('/hr3/time-attendance/corrections.php', [CorrectionsController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.time-attendance.corrections.legacy');
Route::post('/hr3/time-attendance/corrections.php', [CorrectionsController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:attendance.correction.request,attendance.correction.approve']);
Route::get('/hr3/time-attendance/correction-days.php', [CorrectionsController::class, 'days'])
    ->middleware(['auth', 'session.checks', 'permission:attendance.correction.request,attendance.correction.approve'])
    ->name('hr3.time-attendance.correction-days');

Route::middleware(['auth', 'session.checks', 'permission:attendance.view'])
    ->match(['get', 'post'], '/hr3/time-attendance/exceptions', [ExceptionsController::class, 'index'])
    ->name('hr3.time-attendance.exceptions');
Route::get('/hr3/time-attendance/exceptions.php', [ExceptionsController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.time-attendance.exceptions.legacy');
Route::post('/hr3/time-attendance/exceptions.php', [ExceptionsController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:attendance.view']);

Route::middleware(['auth', 'session.checks', 'permission:attendance.correction.approve'])
    ->match(['get', 'post'], '/hr3/time-attendance/rules', [RulesController::class, 'index'])
    ->name('hr3.time-attendance.rules');
Route::get('/hr3/time-attendance/rules.php', [RulesController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.time-attendance.rules.legacy');
Route::post('/hr3/time-attendance/rules.php', [RulesController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:attendance.correction.approve']);

Route::get('/hr3/time-check/set-office-location', [OfficeLocationController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:user.manage'])
    ->name('hr3.time-check.office-locations');
Route::post('/hr3/time-check/set-office-location', [OfficeLocationController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:user.manage', 'step-up:change office locations kiosks or network settings']);
Route::get('/hr3/time-check/set-office-location.php', [OfficeLocationController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.time-check.office-locations.legacy');
Route::post('/hr3/time-check/set-office-location.php', [OfficeLocationController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:user.manage', 'step-up:change office locations kiosks or network settings']);

Route::middleware(['auth', 'session.checks', 'permission:overtime.request,overtime.approve'])
    ->match(['get', 'post'], '/hr3/overtime/requests', [RequestsController::class, 'index'])
    ->name('hr3.overtime.requests');
Route::get('/hr3/overtime/requests.php', [RequestsController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.overtime.requests.legacy');
Route::post('/hr3/overtime/requests.php', [RequestsController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:overtime.request,overtime.approve']);

Route::middleware(['auth', 'session.checks', 'permission:ob.request,ob.approve'])
    ->match(['get', 'post'], '/hr3/overtime/official-business', [OfficialBusinessController::class, 'index'])
    ->name('hr3.overtime.official-business');
Route::get('/hr3/overtime/official-business.php', [OfficialBusinessController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.overtime.official-business.legacy');
Route::post('/hr3/overtime/official-business.php', [OfficialBusinessController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:ob.request,ob.approve']);

Route::middleware(['auth', 'session.checks', 'permission:claims.approve'])
    ->match(['get', 'post'], '/hr3/claims/claims-view', [ClaimsViewController::class, 'index'])
    ->name('hr3.claims.budgets');
Route::get('/hr3/claims/claims-view.php', [ClaimsViewController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.claims.budgets.legacy');
Route::any('/hr3/claims/claims-summary.php', [ClaimsSummaryController::class, 'index'])
    ->middleware(ClaimsSummarySession::class)->name('hr3.claims.budget-summary');

Route::get('/hr3/claims/employee-claims-list', [EmployeeClaimsListController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:claims.view'])->name('hr3.claims.employee-list');
Route::get('/hr3/claims/employee-claims-list.php', [EmployeeClaimsListController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.claims.employee-list.legacy');

Route::middleware(['auth', 'session.checks', 'permission:claims.view'])
    ->match(['get', 'post'], '/hr3/claims/employee-claims-detail', [EmployeeClaimsDetailController::class, 'index'])
    ->name('hr3.claims.employee-detail');
Route::get('/hr3/claims/employee-claims-detail.php', [EmployeeClaimsDetailController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.claims.employee-detail.legacy');

Route::middleware(['auth', 'session.checks', 'permission:claims.view'])
    ->match(['get', 'post'], '/hr3/claims/view-assign-claim', [ViewAssignClaimController::class, 'index'])
    ->name('hr3.claims.review');
Route::get('/hr3/claims/view-assign-claim.php', [ViewAssignClaimController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.claims.review.legacy');

Route::middleware(['auth', 'session.checks', 'permission:claims.view'])
    ->match(['get', 'post'], '/hr3/claims/claims', [ClaimsController::class, 'index'])
    ->name('hr3.claims.filing');
Route::get('/hr3/claims/claims.php', [ClaimsController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.claims.filing.legacy');
Route::get('/hr3/claims/attachments/{id}', [ClaimsController::class, 'attachment'])
    ->middleware(['auth', 'session.checks', 'permission:claims.view'])->name('hr3.claims.attachment');
Route::get('/include/hr3-file.php', function (Request $request) {
    $id = $request->string('id')->toString();
    abort_if($id === '' || strlen($id) > 64, 404);

    // kind=claim: the attachment route checks claims.view itself.
    if ($request->input('kind') === 'claim') {
        return redirect('/hr3/claims/attachments/'.rawurlencode($id), 308);
    }

    // kind=face (header and profile photos): the person, or user administrators. Anything else: 404.
    $user = User::signedIn($request);
    abort_unless($request->input('kind') === 'face'
        && ($id === (string) $user->user_id || app(Access::class)->scope($user, 'user.manage') === 'all'), 404);
    $file = Hr3Files::abs((string) DB::table('users')->where('user_id', $id)->value('reference_image'), 'faces');
    abort_if($file === null, 404);

    return response()->file($file, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
})->middleware(['auth', 'session.checks']);

Route::middleware(['auth', 'session.checks', 'permission:claims.approve'])
    ->match(['get', 'post'], '/hr3/claims/expenses-type', [ExpensesTypeController::class, 'index'])
    ->name('hr3.claims.expense-types');

Route::get('/hr3/claims/expenses-type.php', [ExpensesTypeController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.claims.expense-types.legacy');

Route::middleware(['auth', 'session.checks', 'permission:schedule.manage'])
    ->match(['get', 'post'], '/hr3/shift/holiday', [HolidayController::class, 'index'])
    ->name('hr3.shift.holidays');

Route::get('/hr3/shift/holiday.php', [HolidayController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.shift.holidays.legacy');

Route::middleware(['auth', 'session.checks', 'permission:schedule.manage'])
    ->match(['get', 'post'], '/hr3/shift/add-shift', [AddShiftController::class, 'index'])
    ->name('hr3.shift.definitions');

Route::get('/hr3/shift/add-shift.php', [AddShiftController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.shift.definitions.legacy');

Route::middleware(['auth', 'session.checks', 'permission:schedule.view,schedule.manage'])
    ->match(['get', 'post'], '/hr3/shift/assign-shift', [RosterController::class, 'index'])
    ->name('hr3.shift.roster');

Route::get('/hr3/shift/assign-shift.php', [RosterController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.shift.roster.legacy');

Route::middleware(['auth', 'session.checks', 'permission:schedule.manage'])
    ->get('/hr3/shift/no-shift', [NoShiftController::class, 'index'])
    ->name('hr3.shift.no-shift');

Route::get('/hr3/shift/no-shift.php', [NoShiftController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.shift.no-shift.legacy');

Route::middleware(['auth', 'session.checks', 'permission:schedule.manage'])
    ->get('/hr3/shift/pdfreport', [PdfreportController::class, 'index'])
    ->name('hr3.shift.pdfreport');

Route::get('/hr3/shift/pdfreport.php', [PdfreportController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.shift.pdfreport.legacy');

Route::get('/hr3/shift/shift-schedulereport.php', ScheduleExportController::class)
    ->middleware(['auth', 'session.checks', 'permission:schedule.view,schedule.manage'])
    ->name('hr3.shift.schedule-report');

Route::middleware(['auth', 'session.checks', 'permission:schedule.manage'])
    ->post('/hr3/shift/exportpdf', [PdfreportController::class, 'export'])
    ->name('hr3.shift.exportpdf');

Route::get('/hr3/shift/exportpdf.php', [PdfreportController::class, 'legacyExport'])
    ->middleware(['auth', 'session.checks'])->name('hr3.shift.exportpdf.legacy');

Route::middleware(['auth', 'session.checks', 'permission:schedule.manage'])
    ->match(['get', 'post'], '/hr3/shift/publish', [PublishController::class, 'index'])
    ->name('hr3.shift.publish');

Route::get('/hr3/shift/publish.php', [PublishController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.shift.publish.legacy');

Route::middleware(['auth', 'session.checks', 'permission:schedule.request,schedule.manage'])
    ->match(['get', 'post'], '/hr3/shift/req-shift', [ReqShiftController::class, 'index'])
    ->name('hr3.shift.requests');

Route::get('/hr3/shift/req-shift.php', [ReqShiftController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.shift.requests.legacy');

Route::middleware(['auth', 'session.checks', 'permission:schedule.manage'])
    ->match(['get', 'post'], '/hr3/shift/shift-auto-balance', [AutoBalanceController::class, 'index'])
    ->name('hr3.shift.auto-balance');

Route::get('/hr3/shift/shift-auto-balance.php', [AutoBalanceController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.shift.auto-balance.legacy');

Route::middleware(['auth', 'session.checks', 'permission:schedule.manage'])
    ->match(['get', 'post'], '/hr3/shift/status-type', [StatusTypeController::class, 'index'])
    ->name('hr3.shift.status-types');

Route::get('/hr3/shift/status-type.php', [StatusTypeController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.shift.status-types.legacy');

Route::middleware(['auth', 'session.checks', 'permission:schedule.manage'])
    ->get('/hr3/shift/view-shift', [ViewShiftController::class, 'index'])
    ->name('hr3.shift.view');

Route::get('/hr3/shift/view-shift.php', [ViewShiftController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.shift.view.legacy');

Route::get('/hr3/shift/calendar-feed.php', [CalendarController::class, 'feed'])
    ->name('hr3.shift.calendar-feed');

Route::middleware(['auth', 'session.checks', 'permission:schedule.view,schedule.manage'])
    ->get('/hr3/shift/download-calendar.php', [CalendarController::class, 'download'])
    ->name('hr3.shift.download-calendar');

Route::get('/hr3/shift/discord-connect', [RosterController::class, 'discordConnect'])
    ->middleware(['auth', 'session.checks', 'permission:schedule.view,schedule.manage'])
    ->name('hr3.shift.discord-connect');

Route::get('/hr3/shift/discord-callback.php', DiscordCallbackController::class)
    ->middleware(['auth', 'session.checks'])
    ->name('hr3.shift.discord-callback');

Route::middleware(['auth', 'session.checks', 'permission:schedule.manage'])
    ->match(['get', 'post'], '/hr3/staffing/planner', [PlannerController::class, 'index'])
    ->name('hr3.staffing.planner');

Route::get('/hr3/staffing/planner.php', [PlannerController::class, 'legacy'])
    ->middleware(['auth', 'session.checks', 'permission:schedule.manage'])->name('hr3.staffing.planner.legacy');
Route::post('/hr3/staffing/planner.php', [PlannerController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:schedule.manage']);

Route::middleware(['auth', 'session.checks', 'permission:leave.request,leave.approve'])
    ->match(['get', 'post'], '/hr3/leave/assign-leave', [LeaveRequestController::class, 'index'])
    ->name('hr3.leave.requests');

Route::get('/hr3/leave/assign-leave.php', [LeaveRequestController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.leave.requests.legacy');

Route::middleware(['auth', 'session.checks', 'permission:leave.approve'])
    ->match(['get', 'post'], '/hr3/leave/blackouts', [LeaveBlackoutController::class, 'index'])
    ->name('hr3.leave.blackouts');

Route::get('/hr3/leave/blackouts.php', [LeaveBlackoutController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.leave.blackouts.legacy');

Route::get('/hr3/leave/calendar', [LeaveCalendarController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:leave.view,leave.approve'])->name('hr3.leave.calendar');

Route::get('/hr3/leave/calendar.php', [LeaveCalendarController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.leave.calendar.legacy');

Route::middleware(['auth', 'session.checks', 'permission:leave.view,leave.request,leave.balance.manage'])
    ->match(['get', 'post'], '/hr3/leave/leave-balance', [LeaveBalanceController::class, 'index'])
    ->name('hr3.leave.balance');

Route::get('/hr3/leave/leave-balance.php', [LeaveBalanceController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.leave.balance.legacy');

Route::middleware(['auth', 'session.checks', 'permission:leave.view'])
    ->match(['get', 'post'], '/hr3/leave/employee-leave-balance', [EmployeeLeaveBalanceController::class, 'index'])
    ->name('hr3.leave.employee-balances');

Route::get('/hr3/leave/employee-leave-balance.php', [EmployeeLeaveBalanceController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.leave.employee-balances.legacy');

Route::get('/hr3/leave/attachment/{id}', [LeaveRequestController::class, 'attachment'])
    ->whereNumber('id')->middleware(['auth', 'session.checks', 'permission:leave.request,leave.approve'])
    ->name('hr3.leave.attachment');

Route::middleware(['auth', 'session.checks', 'permission:leave.approve'])
    ->match(['get', 'post'], '/hr3/leave/leave-type', [LeaveTypeController::class, 'index'])
    ->name('hr3.leave.types');

Route::get('/hr3/leave/leave-type.php', [LeaveTypeController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.leave.types.legacy');

Route::middleware(['auth', 'session.checks', 'permission:timesheet.view'])
    ->match(['get', 'post'], '/hr3/timesheet/timesheet', [TimesheetController::class, 'index'])
    ->name('hr3.timesheet.list');
Route::get('/hr3/timesheet/timesheet.php', [TimesheetController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.timesheet.list.legacy');
Route::post('/hr3/timesheet/timesheet.php', [TimesheetController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:timesheet.view']);

Route::middleware(['auth', 'session.checks', 'permission:timesheet.approve'])
    ->match(['get', 'post'], '/hr3/timesheet/timesheet15day', [Timesheet15dayController::class, 'index'])
    ->name('hr3.timesheet.periods');
Route::get('/hr3/timesheet/timesheet15day.php', [Timesheet15dayController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.timesheet.periods.legacy');
Route::post('/hr3/timesheet/timesheet15day.php', [Timesheet15dayController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:timesheet.approve']);

Route::middleware(['auth', 'session.checks', 'permission:timesheet.view'])
    ->get('/hr3/timesheet/timesheet-report', [TimesheetReportController::class, 'index'])
    ->name('hr3.timesheet.report');
Route::get('/hr3/timesheet/timesheet-report.php', [TimesheetReportController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.timesheet.report.legacy');

Route::middleware(['auth', 'session.checks', 'permission:timesheet.approve,payroll.run'])
    ->match(['get', 'post'], '/hr3/timesheet/cutoff', [CutoffController::class, 'index'])
    ->name('hr3.timesheet.cutoff');
Route::get('/hr3/timesheet/cutoff.php', [CutoffController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.timesheet.cutoff.legacy');
Route::post('/hr3/timesheet/cutoff.php', [CutoffController::class, 'index'])
    ->middleware(['auth', 'session.checks', 'permission:timesheet.approve,payroll.run']);

// Keep the old bookmarks and route names for the shared home dashboard.
Route::get('/hr3/timesheet/dashboard', LegacyAddressController::class)
    ->middleware(['auth', 'session.checks'])->defaults('to', ltrim(Shell::DASHBOARD, '/'))->name('hr3.timesheet.dashboard');
Route::get('/hr3/timesheet/dashboard.php', LegacyAddressController::class)
    ->middleware(['auth', 'session.checks'])->defaults('to', ltrim(Shell::DASHBOARD, '/'))->name('hr3.timesheet.dashboard.legacy');

Route::get('/hr3/time-attendance/employee-attendance-report', [AttendanceReportController::class, 'show'])
    ->middleware(['auth', 'session.checks', 'permission:attendance.view'])->name('hr3.time-attendance.report');
Route::get('/hr3/time-attendance/employee-attendance-report.php', [AttendanceReportController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('hr3.time-attendance.report.legacy');

// Absence detection run from the browser (JSON, same address as before; the command line is hr3:detect-absences).
Route::get('/hr3/time-attendance/cronjob-absence.php', AbsenceDetectionController::class)
    ->middleware(['auth', 'session.checks'])->name('hr3.time-attendance.detect-absences');

// The clock-in kiosk: no sign-in (the place is checked instead); kiosk devices open these exact addresses.
Route::get('/hr3/time-check/clockin-python.php', [KioskController::class, 'page'])->name('hr3.time-check.kiosk');
Route::post('/hr3/time-check/geo-location.php', [KioskController::class, 'geo'])->name('hr3.time-check.kiosk.geo');
Route::post('/hr3/time-check/verify-python.php', [KioskController::class, 'verify'])->name('hr3.time-check.kiosk.verify');
Route::get('/hr3/time-check/geo-location.php', [KioskController::class, 'wrongMethod']);
Route::get('/hr3/time-check/verify-python.php', [KioskController::class, 'wrongMethod']);
