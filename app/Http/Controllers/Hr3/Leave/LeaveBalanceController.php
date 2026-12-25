<?php

namespace App\Http\Controllers\Hr3\Leave;

use App\Exceptions\RuleViolation;
use App\Hr3\Leave\LeaveBalanceService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

final class LeaveBalanceController
{
    public function legacy(Request $request): SymfonyRedirectResponse
    {
        return redirect('/hr3/leave/leave-balance'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, LeaveBalanceService $balances, Access $access): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        abort_unless($access->scope($user, 'leave.view') || $access->scope($user, 'leave.request') || $access->scope($user, 'leave.balance.manage'), 403);
        $manageScope = $access->scope($user, 'leave.balance.manage');
        $canManage = in_array($manageScope, ['department', 'all'], true);
        $canStartClose = $manageScope === 'all';
        $thisYear = (int) now()->format('Y');
        $year = filter_var($request->input('year', $thisYear), FILTER_VALIDATE_INT);
        $year = $year !== false && $year >= 2020 && $year <= $thisYear + 1 ? $year : $thisYear;
        $employeeId = (string) ($access->for($user)['employee_id'] ?? '');

        if ($request->isMethod('post')) {
            $data = $request->validate([
                'action' => ['required', 'in:assign,start_year,close_year'], 'year' => ['required', 'integer', 'min:2020', 'max:'.($thisYear + 1)],
                'employee_id' => ['required_if:action,assign', 'nullable', 'string', 'max:36'], 'total_days' => ['required_if:action,assign', 'nullable', 'numeric', 'min:0', 'max:999.99'],
                'leave_type_ids' => ['required_if:action,assign', 'array', 'min:1'], 'leave_type_ids.*' => ['integer', 'min:1'],
            ]);
            try {
                if ($data['action'] === 'assign') {
                    abort_unless($canManage, 403);
                    if ((int) $data['year'] < $thisYear - 1) {
                        throw new RuleViolation(__('Balances can only be assigned for this year, next year, or last year.'));
                    }
                    $target = DB::table('employees')->where('employee_id', $data['employee_id'])->first(['employee_id', 'department_id']);
                    if (! $target || ! $access->can($user, 'leave.balance.manage', (array) $target)) {
                        throw new RuleViolation(__('Choose an employee in your leave balance scope.'));
                    }
                    $result = $balances->assign($data['employee_id'], (int) $data['year'], round((float) $data['total_days'], 2), $data['leave_type_ids'], $user);
                    $message = $result['processed'].' balance(s) assigned.'.($result['skipped'] ? ' Skipped: '.implode(', ', $result['skipped']) : '');
                } else {
                    abort_unless($canStartClose, 403);
                    if ($data['action'] === 'start_year') {
                        $made = $balances->startYear((int) $data['year']);
                        $message = 'Leave year started. '.$made.' balance(s) created.';
                    } else {
                        $result = $balances->closeYear((int) $data['year']);
                        $message = 'Leave year closed: '.$result['closed'].' balance(s), '.self::number($result['carried']).' day(s) carried, '.self::number($result['converted']).' converted to cash.';
                    }
                }

                return redirect('/hr3/leave/leave-balance?year='.$data['year'])->with('success', $message);
            } catch (RuleViolation $exception) {
                return redirect('/hr3/leave/leave-balance?year='.$data['year'])->with('danger', $exception->getMessage());
            }
        }

        return Inertia::render('hr3/leave/leave-balance', [
            'year' => $year, 'thisYear' => $thisYear, 'balances' => $employeeId !== '' ? $balances->forEmployee($employeeId, $year) : [],
            'canManageBalance' => $canManage, 'canStartClose' => $canStartClose,
            'people' => $canManage ? $balances->people($user, $access) : [], 'leaveTypes' => $canManage ? $balances->leaveTypes() : [],
        ]);
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
