<?php

namespace App\Http\Controllers\Hr3\Leave;

use App\Exceptions\RuleViolation;
use App\Hr3\Leave\EmployeeLeaveBalanceService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

final class EmployeeLeaveBalanceController
{
    public function legacy(Request $request): SymfonyRedirectResponse
    {
        return redirect('/hr3/leave/employee-leave-balance'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, EmployeeLeaveBalanceService $balances, Access $access): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        abort_unless(in_array($access->scope($user, 'leave.view'), ['department', 'all'], true), 403);
        Gate::authorize('leave.view');
        $manageScope = $access->scope($user, 'leave.balance.manage');
        $canManage = in_array($manageScope, ['department', 'all'], true);
        $thisYear = (int) now()->format('Y');
        $year = filter_var($request->query('year', $thisYear), FILTER_VALIDATE_INT);
        $year = $year !== false && $year >= $thisYear - 3 && $year <= $thisYear + 1 ? $year : $thisYear;
        $employee = (string) $request->query('employee', '');

        if ($request->isMethod('post')) {
            $data = $request->validate([
                'action' => ['required', 'in:update,delete'], 'balance_id' => ['required', 'integer', 'min:1'],
                'total_days' => ['required_if:action,update', 'numeric', 'min:0', 'max:999.99'],
                'year' => ['nullable', 'integer'], 'employee' => ['nullable', 'string', 'max:36'],
            ]);
            try {
                if (! $canManage) {
                    throw new RuleViolation(__('Only HR can change leave balances.'));
                }
                $row = $balances->findInScope((int) $data['balance_id'], $user, $access);
                if (! $row) {
                    throw new RuleViolation(__('Leave balance not found.'));
                }
                if ($data['action'] === 'update') {
                    $balances->updateTotal($row, round((float) $data['total_days'], 2));
                    $message = 'Leave balance updated.';
                } else {
                    $balances->delete($row);
                    $message = 'Leave balance deleted.';
                }

                return $this->returnTo($year, $employee)->with('success', $message);
            } catch (RuleViolation $exception) {
                return $this->returnTo($year, $employee)->with('danger', $exception->getMessage());
            }
        }

        $rows = $balances->forYear($year, $user, $access);
        $people = [];
        foreach ($rows as $row) {
            $id = (string) $row['employee_id'];
            $people[$id] ??= ['name' => $row['name'], 'department' => $row['department_name'], 'rows' => [], 'total' => 0.0, 'used' => 0.0, 'over' => 0];
            $row['canManage'] = $access->can($user, 'leave.balance.manage', $row);
            $people[$id]['rows'][] = $row;
            $people[$id]['total'] += (float) $row['total_days'];
            $people[$id]['used'] += (float) $row['used_days'];
            $people[$id]['over'] += (float) $row['remaining_days'] < 0 ? 1 : 0;
        }
        $sumTotal = array_sum(array_column($people, 'total'));
        $sumUsed = array_sum(array_column($people, 'used'));
        $person = $people[$employee] ?? null;

        return Inertia::render('hr3/leave/employee-leave-balance', [
            'canManageBalance' => $canManage, 'people' => $people, 'person' => $person, 'open' => $employee,
            'sumTotal' => $sumTotal, 'sumUsed' => $sumUsed, 'thisYear' => $thisYear, 'year' => $year,
        ]);
    }

    private function returnTo(int $year, string $employee): RedirectResponse
    {
        return redirect('/hr3/leave/employee-leave-balance?'.http_build_query(array_filter(['year' => $year, 'employee' => $employee])));
    }
}
