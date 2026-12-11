<?php

namespace App\Http\Controllers\Hr3\Timesheet;

use App\Hr3\Timesheet\TimesheetExportService;
use App\Hr3\Timesheet\TimesheetReportService;
use App\Hr3\Timesheet\TimesheetService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR3 Timesheet report (legacy app/Http/Controllers/Hr3/Timesheet/TimesheetReportController.php). timesheet.view,
 * department scope: one employee's timesheets for a date range, with the totals. Managers pick from their department,
 * HR from everyone. ?download_pdf=1 downloads the protected PDF.
 */
final class TimesheetReportController
{
    private const BASE = '/hr3/timesheet/timesheet-report';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, TimesheetReportService $report, TimesheetService $timesheets, TimesheetExportService $exports, Access $access): ?Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        // Page access as legacy app/System/page-access.php: timesheet.view at department scope or wider.
        abort_unless(in_array($access->scope($user, 'timesheet.view'), ['department', 'all'], true), 403);

        $scope = $timesheets->scope($user); // hr_view_scope('timesheet.approve')
        $departmentId = $scope === 'department' ? $report->departmentOfUser((string) $user->user_id) : null;
        $employees = $report->employees($scope, $departmentId);

        $query = $request->query();
        $text = static fn (string $key): string => is_string($query[$key] ?? null) ? $query[$key] : '';
        $selectedUserId = $text('employee_id');
        $startDate = $text('start_date');
        $endDate = $text('end_date');
        $rows = $report->rows($scope, $departmentId, (string) $user->user_id, $selectedUserId, $startDate, $endDate);
        $totalHours = array_sum(array_map(static fn (array $row): float => (float) $row['total_hours'], $rows));

        $nameOf = static function (string $userId) use ($employees): string {
            foreach ($employees as $employee) {
                if ($employee['user_id'] === $userId) {
                    return $employee['full_name'];
                }
            }

            return '';
        };

        if ($request->has('download_pdf') && $selectedUserId !== '') {
            $legacy = $request->attributes->get('atiera.legacy_session');
            abort_unless(is_array($legacy) && $legacy['user_id'] === $user->user_id, 403, 'Sign in again before exporting this report.');
            $employeeName = $nameOf($selectedUserId);
            $exports->sendPdf(
                'timesheet_report',
                'Timesheet report',
                TimesheetReportService::reportHtml($rows, $employeeName, $startDate, $endDate, $totalHours),
                'Timesheet_Report_'.preg_replace('/[^a-zA-Z0-9_-]/', '_', $employeeName).'_'.date('Y-m-d').'.pdf',
                ['rows' => count($rows), 'filters' => ['Employee' => $employeeName, 'From' => $startDate, 'To' => $endDate]],
                [15, 15, 20, 20],
            );

            return null;
        }

        $selectedName = $nameOf($selectedUserId);
        if ($selectedName === '' && $rows) {
            $selectedName = (string) ($rows[0]['employee_name'] ?? '');
        }

        return Inertia::render('hr3/timesheet/timesheet-report', [
            'employees' => array_values(array_map(
                static fn (array $employee): array => ['value' => (string) $employee['user_id'], 'label' => $employee['full_name']],
                array_filter($employees, static fn (array $employee): bool => (string) ($employee['user_id'] ?? '') !== ''), // no login account, so no timesheets
            )),
            'filters' => ['employee_id' => $selectedUserId, 'start_date' => $startDate, 'end_date' => $endDate],
            'selectedName' => $selectedName,
            'rows' => array_map(static fn (array $row): array => [
                'timesheet_id' => (string) $row['timesheet_id'],
                'period_start' => substr((string) $row['period_start'], 0, 10),
                'period_end' => $row['period_end'] !== null ? substr((string) $row['period_end'], 0, 10) : null,
                'total_hours' => (float) $row['total_hours'],
                'overtime_hours' => (float) ($row['overtime_hours'] ?? 0),
                'undertime_hours' => (float) ($row['undertime_hours'] ?? 0),
                'break_hours' => (float) ($row['break_hours'] ?? 0),
                'status' => (string) $row['status'],
            ], $rows),
            'stats' => [
                'totalHours' => $totalHours,
                'overtime' => array_sum(array_map(static fn (array $row): float => (float) ($row['overtime_hours'] ?? 0), $rows)),
                'undertime' => array_sum(array_map(static fn (array $row): float => (float) ($row['undertime_hours'] ?? 0), $rows)),
                'approved' => count(array_filter($rows, static fn (array $row): bool => $row['status'] === 'Approved')),
            ],
        ]);
    }
}
