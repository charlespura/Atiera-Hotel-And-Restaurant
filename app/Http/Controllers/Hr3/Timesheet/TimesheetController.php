<?php

namespace App\Http\Controllers\Hr3\Timesheet;

use App\Hr3\Timesheet\TimesheetExportService;
use App\Hr3\Timesheet\TimesheetNotices;
use App\Hr3\Timesheet\TimesheetService;
use App\Hr3\Timesheet\TimesheetSync;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * HR3 Timesheets (legacy app/Http/Controllers/Hr3/Timesheet/TimesheetController.php). One timesheet per worked (or
 * leave) day, made from attendance and approved leave by the shared HR3 rules (TimesheetSync). Everyone sees their
 * own; timesheet.approve (department or all) approves or rejects Pending timesheets, one or many. Without dates the
 * list shows the last 31 days; ?id= highlights one timesheet; ?export=pdf|excel|csv downloads the filtered list.
 */
final class TimesheetController
{
    private const BASE = '/hr3/timesheet/timesheet';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(
        Request $request,
        TimesheetService $timesheets,
        TimesheetSync $sync,
        TimesheetNotices $notices,
        TimesheetExportService $exports,
        Access $access,
    ): Response|RedirectResponse|null {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $scope = $timesheets->scope($user);
        $canEdit = $scope !== 'own';
        $me = $access->for($user);
        $departmentId = (string) ($me['department_id'] ?? '');

        // Timesheets are made from attendance and approved leave; only Pending ones are ever recalculated.
        $since = now()->format('Y-m-d H:i:s');
        try {
            $sync->sync($scope === 'own' ? ['user_id' => (string) $user->user_id] : []);
        } catch (Throwable $error) {
            Log::error('Timesheet sync failed: '.$error->getMessage());
        }
        $notices->waiting($since); // approvers hear about new timesheets, at most once a day per department

        if ($request->isMethod('post')) {
            $back = self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : '');
            $action = (string) $request->input('decision', '');
            $ids = $request->input('timesheet_ids', [$request->input('timesheet_id', '')]);
            $ids = array_values(array_filter(is_array($ids) ? $ids : [], 'is_string'));
            $note = mb_substr(trim((string) $request->input('review_note', '')), 0, 255);
            if (! $canEdit) {
                return redirect($back)->with('danger', 'You do not approve timesheets.');
            }
            if (! in_array($action, ['Approved', 'Rejected'], true)) {
                return redirect($back)->with('danger', 'Choose approve or reject.');
            }
            if (! $ids || $ids === ['']) {
                return redirect($back)->with('danger', 'Tick at least one timesheet.');
            }
            [$type, $message] = $timesheets->decide($user, $ids, $action, $note);

            return redirect($back)->with($type, $message);
        }

        // Without dates the page shows the last 31 days, not every timesheet ever.
        $query = $request->query();
        $text = static fn (string $key): string => is_string($query[$key] ?? null) ? trim($query[$key]) : '';
        $requestedId = $text('id');
        $startDate = $text('start_date');
        $endDate = $text('end_date');
        if ($startDate === '' && $endDate === '' && $requestedId === '') {
            $startDate = now()->subDays(31)->toDateString();
            $endDate = now()->toDateString();
        }
        $valid = static fn (string $date): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1;
        $startDate = $valid($startDate) ? $startDate : '';
        $endDate = $valid($endDate) ? $endDate : '';
        if ($startDate !== '' && $endDate === '') {
            $endDate = now()->toDateString();
        }
        $filter = [
            'employee_name' => $text('employee_name'),
            'department' => $text('department'),
            'position' => $text('position'),
            'status' => $text('status'),
            'start_date' => $startDate,
            'end_date' => $endDate,
            'id' => $requestedId,
        ];
        $rows = $timesheets->rows($scope, (string) $user->user_id, $departmentId !== '' ? $departmentId : null, $filter);

        $export = $text('export');
        if ($export !== '') {
            $legacy = $request->attributes->get('atiera.legacy_session');
            abort_unless(is_array($legacy) && $legacy['user_id'] === $user->user_id, 403, 'Sign in again before exporting this report.');
            $exports->send($export, $rows, [
                'employee' => $filter['employee_name'],
                'department' => $filter['department'],
                'position' => $filter['position'],
                'status' => $filter['status'],
                'from' => $startDate !== '' ? date('M d, Y', (int) strtotime($startDate)) : '',
                'to' => $endDate !== '' ? date('M d, Y', (int) strtotime($endDate)) : '',
            ], $scope, $user->displayName());

            return null;
        }

        $departments = [];
        foreach ($timesheets->departments() as $department) {
            if ($scope !== 'department' || $department['department_id'] === $departmentId) {
                $departments[] = ['value' => $department['department_id'], 'label' => $department['name']];
            }
        }
        $positions = array_map(static fn (array $row): array => ['value' => $row['position_id'], 'label' => $row['title']], $timesheets->positions($scope, $departmentId));
        $totalHours = array_sum(array_map(static fn (array $row): float => (float) $row['total_hours'], $rows));

        return Inertia::render('hr3/timesheet/timesheet', [
            'scope' => $scope,
            'canEdit' => $canEdit,
            'filters' => [
                'employee_name' => $filter['employee_name'],
                'department' => $filter['department'] !== '' ? $filter['department'] : ($scope === 'department' ? $departmentId : ''),
                'position' => $filter['position'],
                'status' => $filter['status'],
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'requestedId' => $requestedId,
            'departments' => $departments,
            'positions' => $positions,
            'rows' => array_map(static fn (array $row): array => [
                'timesheet_id' => (string) $row['timesheet_id'],
                'schedule_id' => $row['schedule_id'] !== null ? (string) $row['schedule_id'] : null,
                'employee_name' => (string) $row['employee_name'],
                'department_name' => $row['department_name'] !== null ? (string) $row['department_name'] : null,
                'position_title' => $row['position_title'] !== null ? (string) $row['position_title'] : null,
                'period_start' => substr((string) $row['period_start'], 0, 10),
                'period_end' => $row['period_end'] !== null ? substr((string) $row['period_end'], 0, 10) : null,
                'total_hours' => (float) $row['total_hours'],
                'overtime_hours' => (float) ($row['overtime_hours'] ?? 0),
                'undertime_hours' => (float) ($row['undertime_hours'] ?? 0),
                'break_hours' => (float) ($row['break_hours'] ?? 0),
                'status' => (string) $row['status'],
                'remarks' => $row['remarks'] !== null ? (string) $row['remarks'] : null,
            ], $rows),
            'stats' => [
                'count' => count($rows),
                'totalHours' => $totalHours,
                'overtime' => array_sum(array_map(static fn (array $row): float => (float) $row['overtime_hours'], $rows)),
                'pending' => count(array_filter($rows, static fn (array $row): bool => $row['status'] === 'Pending')),
            ],
        ]);
    }
}
