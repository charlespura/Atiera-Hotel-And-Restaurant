<?php

namespace App\Http\Controllers\Shared\Employee;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Shared\Employee\EmployeeRecords;
use App\Shared\Employee\JobHistoryService;
use App\Support\Access;
use App\Support\Lookups;
use App\Support\Me;
use App\Support\Target;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Employee → 201 file and job history (legacy shared/employee/job-history.php?employee=): an employee's transfers,
 * promotions and demotions and their documents (employee.view in scope). employee.status.change records a change.
 */
final class JobHistoryController
{
    private const BASE = '/shared/employee/job-history';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, JobHistoryService $jobs, Access $access): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        $text = static fn (string $key): string => is_string($v = $request->input($key)) ? trim($v) : '';
        $employeeId = $text('employee') ?: ($access->scope($user, 'employee.view') === 'own' ? (string) Me::of($user)['employee_id'] : '');
        $employee = $employeeId !== '' ? EmployeeRecords::find($employeeId) : null;
        if ($employee) {
            abort_unless($access->can($user, 'employee.view', Target::of($employee)), 403);
        }
        $canChange = $employee && $access->can($user, 'employee.status.change', Target::of($employee));

        if ($request->isMethod('post') && $employee) {
            abort_unless($canChange, 403);
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text('effective_date'));
            $salary = $text('salary');
            try {
                $message = $jobs->record($employee, $text('change_type'), $text('department_id') ?: $employee['department_id'], $text('position_id') ?: $employee['position_id'],
                    $salary !== '' ? (is_numeric($salary) ? (float) $salary : 0.0) : (float) $employee['salary_amount'],
                    $date && $date->format('Y-m-d') === $text('effective_date') ? $text('effective_date') : date('Y-m-d'),
                    $text('remarks') ?: null, (string) $user->user_id);
                $flash = ['success', $message];
            } catch (RuleViolation $refused) {
                $flash = [$refused->getCode() === 1 ? 'warning' : 'danger', $refused->getMessage()];
            }

            return redirect(self::BASE.'?'.http_build_query(['employee' => $employeeId]))->with(...$flash);
        }

        $canSensitive = $employee && $access->can($user, 'employee.sensitive.view', Target::of($employee));

        return Inertia::render('shared/employee/job-history', [
            'employeeId' => $employeeId,
            'employees' => Lookups::employees(false, $access->scopeWhere($user, 'employee.view', 'e')),
            'employee' => $employee ? array_diff_key($employee, $canSensitive ? [] : ['salary_amount' => 1]) : null,
            'history' => $employee ? array_map(static fn (array $h): array => $canSensitive ? $h : array_diff_key($h, ['from_salary' => 1, 'to_salary' => 1]),
                $jobs->history($employeeId)) : [],
            'documents' => $employee && $canSensitive ? $jobs->documents($employeeId) : [],
            'canSensitive' => $canSensitive,
            'canChange' => $canChange && (int) $employee['status'] !== 4,
            'changeTypes' => JobHistoryService::CHANGE_TYPES,
            'departments' => $canChange ? array_map(static fn (array $d): array => ['value' => (string) $d['department_id'], 'label' => (string) $d['name']], Lookups::departments()) : [],
            'positions' => $canChange ? EmployeeRecords::positionOptions() : [],
            'today' => date('Y-m-d'),
        ]);
    }
}
