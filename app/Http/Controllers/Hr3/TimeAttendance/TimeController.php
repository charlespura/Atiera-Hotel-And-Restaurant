<?php

namespace App\Http\Controllers\Hr3\TimeAttendance;

use App\Hr3\TimeAttendance\AttendanceLogService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class TimeController
{
    private const BASE = '/hr3/time-attendance/time';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, AttendanceLogService $attendance, Access $access): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $scope = $access->scope($user, 'attendance.view');
        abort_unless($scope !== null, 403);
        $accessData = $access->for($user);
        $employeeId = (string) ($accessData['employee_id'] ?? '');
        if ($scope === 'own') {
            abort_if($employeeId === '', 403, 'Your account is not linked to an employee record.');
        }

        if ($request->isMethod('post')) {
            abort_unless($scope === 'own', 403, 'Only employees can record their break.');
            $validated = $request->validate(['action' => ['required', 'in:break_in,break_out']]);
            $result = $attendance->takeBreak($employeeId, $validated['action']);
            $redirect = redirect($this->backUrl($request));
            if ($result !== null) {
                return $redirect->with($result[0], $result[1]);
            }

            return $redirect;
        }

        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'filter' => ['nullable', 'in:all,late,missing_clock_out,break_violation,no_photo'],
            'q' => ['nullable', 'string', 'max:80'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per' => ['nullable', 'in:10,25,50,100'],
        ]);
        $perPage = (int) ($validated['per'] ?? 10);
        $to = $validated['to'] ?? now()->toDateString();
        $from = $validated['from'] ?? now()->subDays(31)->toDateString();
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        $filter = $validated['filter'] ?? 'all';
        $records = $scope === 'own'
            ? ['data' => [], 'page' => 1, 'lastPage' => 1, 'total' => 0]
            : $attendance->records($user, $from, $to, $filter, trim((string) ($validated['q'] ?? '')), (int) ($validated['page'] ?? 1), $perPage);
        $latest = $scope === 'own' ? $attendance->latest($employeeId) : [];
        $myAttendance = $scope === 'own' ? $attendance->mine($employeeId) : [];
        $correctionScope = $access->scope($user, 'attendance.correction.approve');

        return Inertia::render('hr3/time-attendance/time', [
            'scope' => $scope,
            'employeeId' => $employeeId,
            'employeeName' => $user->displayName(),
            'canEnterForOthers' => $correctionScope === 'all',
            'stats' => $scope === 'own' ? null : $attendance->today($user),
            'latest' => $latest,
            'workedSeconds' => $scope === 'own' ? $attendance->workedSeconds($latest) : 0,
            'mine' => $myAttendance,
            'from' => $from,
            'to' => $to,
            'filter' => $filter,
            'search' => trim((string) ($validated['q'] ?? '')),
            'records' => $records['data'],
            'page' => $records['page'],
            'lastPage' => $records['lastPage'],
            'total' => $records['total'],
            'perPage' => $perPage,
        ]);
    }

    private function backUrl(Request $request): string
    {
        $query = array_intersect_key($request->query(), array_flip(['from', 'to', 'filter', 'q', 'page', 'per']));

        return self::BASE.($query !== [] ? '?'.http_build_query($query) : '');
    }
}
