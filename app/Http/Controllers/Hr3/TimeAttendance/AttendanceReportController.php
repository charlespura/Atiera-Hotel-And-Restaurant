<?php

namespace App\Http\Controllers\Hr3\TimeAttendance;

use App\Hr3\TimeAttendance\AttendanceReportService;
use App\Hr3\Timesheet\TimesheetExportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * HR3 Employee attendance report PDF (legacy hr3/time-attendance/employee-attendance-report.php), opened from the
 * Attendance log. attendance.view; each person gets the attendance in their scope. The export protection (one-time
 * password, watermark, export register) is the legacy one, through TimesheetExportService::sendPdf().
 */
final class AttendanceReportController
{
    public function legacy(Request $request): RedirectResponse
    {
        return redirect('/hr3/time-attendance/employee-attendance-report'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function show(Request $request, AttendanceReportService $report, TimesheetExportService $exports): ?Response
    {
        $text = static fn (string $key): string => is_string($value = $request->query($key)) ? trim($value) : '';
        $employee = mb_substr($text('employee'), 0, 100);
        $start = $text('start');
        $end = $text('end');
        if (($error = $report->dateError($start, $end)) !== null) {
            return response($error, 400)->header('Content-Type', 'text/plain; charset=utf-8');
        }
        $legacy = $request->attributes->get('atiera.legacy_session');
        abort_unless(is_array($legacy) && $legacy['user_id'] === $request->user()->user_id, 403, 'Sign in again before exporting this report.');

        $rows = $report->rows($request->user(), $employee, $start, $end);
        $generated = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Manila')))->format('Y-m-d H:i');
        $exports->sendPdf('attendance_report', 'Employee attendance report', $report->html($rows, $generated),
            'Employee_Attendance_Report.pdf', ['rows' => count($rows)], [10, 10, 15, 16], 'L');

        return null;
    }
}
