<?php

namespace App\Http\Controllers\Hr3\Leave;

use App\Hr3\Leave\LeaveCalendarService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class LeaveCalendarController
{
    public function legacy(Request $request): RedirectResponse
    {
        return redirect('/hr3/leave/calendar'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, LeaveCalendarService $calendar, Access $access): Response
    {
        $user = User::signedIn($request);
        $viewScope = $access->scope($user, 'leave.view');
        $approvalScope = $access->scope($user, 'leave.approve');
        $canView = in_array($viewScope, ['department', 'all'], true) || in_array($approvalScope, ['department', 'all'], true);
        abort_unless($canView, 403);
        $all = $viewScope === 'all' || $approvalScope === 'all';
        $ownDepartmentId = (string) ($access->for($user)['department_id'] ?? '');
        $departments = $calendar->departments($all, $ownDepartmentId);

        $requestedMonth = (string) $request->query('month', now()->format('Y-m'));
        $validMonth = preg_match('/^(\d{4})-(\d{2})$/D', $requestedMonth, $part) === 1
            && checkdate((int) $part[2], 1, (int) $part[1]);
        $month = $validMonth ? $requestedMonth : now()->format('Y-m');
        $first = $month.'-01';
        $last = date('Y-m-t', (int) strtotime($first));
        $departmentId = $all ? trim((string) $request->query('department', '')) : $ownDepartmentId;
        if ($departmentId !== '' && ! in_array($departmentId, array_column($departments, 'department_id'), true)) {
            $departmentId = '';
        }

        return Inertia::render('hr3/leave/calendar', [
            'all' => $all, 'departments' => $departments, 'departmentId' => $departmentId,
            'month' => $month, 'first' => $first, 'last' => $last,
            'firstWeekday' => (int) date('N', (int) strtotime($first)), 'daysInMonth' => (int) date('t', (int) strtotime($first)),
            'today' => now()->toDateString(), 'byDate' => $calendar->leaveByDate($first, $last, $departmentId),
            'headcount' => $calendar->headcount($departmentId), 'blackouts' => $calendar->blackouts($departmentId, $first, $last),
            'limit' => $calendar->maxOffPercent(), 'holidays' => $calendar->holidays($first, $last),
            'previous' => date('Y-m', (int) strtotime($first.' -1 month')), 'next' => date('Y-m', (int) strtotime($first.' +1 month')),
        ]);
    }
}
