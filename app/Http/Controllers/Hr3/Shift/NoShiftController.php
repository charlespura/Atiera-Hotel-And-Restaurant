<?php

namespace App\Http\Controllers\Hr3\Shift;

use App\Hr3\Shift\NoShiftService;
use App\Models\User;
use App\Support\Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class NoShiftController
{
    private const BASE = '/hr3/shift/no-shift';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, NoShiftService $service, Access $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        $scope = $access->scope($user, 'schedule.manage');
        abort_unless(in_array($scope, ['department', 'all'], true), 403);

        $request->validate([
            'start_date' => ['nullable', 'string', 'max:10'],
            'end_date' => ['nullable', 'string', 'max:10'],
            'department_id' => ['nullable', 'string', 'max:36'],
            'employee_id' => ['nullable', 'string', 'max:36'],
        ]);

        $today = CarbonImmutable::today();
        $defaultStart = $today->startOfWeek()->toDateString();
        $defaultEnd = $today->endOfWeek()->toDateString();
        $start = $this->dateInput($request->input('start_date'), $defaultStart);
        $end = $this->dateInput($request->input('end_date'), $defaultEnd);
        $allDepartments = $scope === 'all';
        $department = $allDepartments ? $request->string('department_id')->trim()->toString() : '';
        $employee = $request->string('employee_id')->trim()->toString();
        $error = NoShiftService::rangeError($start, $end);
        $report = ['dates' => [], 'people' => [], 'byDate' => []];
        if ($error === '') {
            $report = $service->missing($user, $start, $end, $department, $employee);
        }

        $departmentCount = count(array_unique(array_map(
            static fn (array $person): string => (string) ($person['department_name'] ?? 'Unassigned'),
            $report['people'],
        )));
        $missingDays = array_sum(array_map(static fn (array $person): int => count($person['missing']), $report['people']));

        return Inertia::render('hr3/shift/no-shift', [
            'allDepartments' => $allDepartments,
            'byDate' => $report['byDate'],
            'dates' => $report['dates'],
            'department' => $department,
            'departmentCount' => $departmentCount,
            'departments' => $allDepartments ? $service->departments() : [],
            'employee' => $employee,
            'employeeOptions' => $service->employeeOptions($user),
            'end' => $end,
            'error' => $error,
            'missingDays' => $missingDays,
            'people' => $report['people'],
            'start' => $start,
        ]);
    }

    private function dateInput(mixed $value, string $fallback): string
    {
        if (! is_string($value)) {
            return $fallback;
        }
        $date = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $value), null, false);

        return $date && $date->format('Y-m-d') === $value ? $value : $fallback;
    }
}
