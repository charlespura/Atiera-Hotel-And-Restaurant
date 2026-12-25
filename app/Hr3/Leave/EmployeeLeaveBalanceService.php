<?php

namespace App\Hr3\Leave;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB;

/** Staff balances by year, with scoped balance maintenance for HR. */
final class EmployeeLeaveBalanceService
{
    public function __construct(private AuditTrail $audit, private Notifier $notifier) {}

    /** @return array<int, array<mixed>> */
    public function forYear(int $year, User $user, Access $access): array
    {
        [$where, $params] = $access->scopeWhere($user, 'leave.view', 'e');

        return DB::table('employee_leave_balance as b')->join('employees as e', 'e.employee_id', '=', 'b.employee_id')
            ->join('leave_types as lt', 'lt.leave_type_id', '=', 'b.leave_type_id')->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->where('b.year', $year)->whereRaw($where, $params)
            ->orderBy('e.first_name')->orderBy('e.last_name')->orderBy('lt.leave_name')
            ->get(['b.id as balance_id', 'b.employee_id', 'b.year', 'b.total_days', 'b.used_days', DB::raw('(b.total_days - b.used_days) as remaining_days'),
                'b.carried_over', 'b.closed_at', 'e.department_id', 'e.user_id', DB::raw("CONCAT(e.first_name, ' ', e.last_name) AS name"), 'd.name as department_name', 'lt.leave_name'])
            ->map(fn ($row) => (array) $row)->all();
    }

    /** @return array<mixed>|null */
    public function findInScope(int $id, User $user, Access $access): ?array
    {
        $row = DB::table('employee_leave_balance as b')->join('employees as e', 'e.employee_id', '=', 'b.employee_id')
            ->join('leave_types as lt', 'lt.leave_type_id', '=', 'b.leave_type_id')->where('b.id', $id)
            ->select('b.*', 'e.department_id', 'e.user_id', DB::raw("CONCAT(e.first_name, ' ', e.last_name) AS name"), 'lt.leave_name')->first();
        if (! $row || ! $access->can($user, 'leave.balance.manage', (array) $row)) {
            return null;
        }

        return (array) $row;
    }

    /** @param array<mixed> $row */
    public function updateTotal(array $row, float $total): void
    {
        DB::transaction(function () use ($row, $total) {
            $locked = DB::table('employee_leave_balance')->where('id', $row['id'])->lockForUpdate()->first();
            if (! $locked) {
                throw new RuleViolation(__('Leave balance not found.'));
            }
            if ($locked->closed_at !== null) {
                throw new RuleViolation(__('The :value1 leave year is closed: its balances can no longer change.', ['value1' => $locked->year]));
            }
            if ($total < (float) $locked->used_days) {
                throw new RuleViolation(__('The total cannot be less than the :value1 day(s) already used.', ['value1' => self::number((float) $locked->used_days)]));
            }
            DB::table('employee_leave_balance')->where('id', $row['id'])->update(['total_days' => $total]);
        });

        if ($row['user_id'] && (float) $row['total_days'] !== $total) {
            $this->notifier->user('employee', $row['user_id'], $row['department_id'], 'employee_leave_balance', $row['employee_id'].':'.$row['leave_type_id'],
                'Leave balance changed', 'Your '.$row['leave_name'].' balance was changed from '.self::number((float) $row['total_days']).' to '.self::number($total).'.', false);
        }
        $this->audit->log('leave.balance.update', ['balance_id' => (int) $row['id'], 'year' => (int) $row['year'], 'old_total' => (float) $row['total_days'], 'new_total' => $total], [
            'description' => 'Changed '.$row['name'].'\'s '.$row['year'].' '.$row['leave_name'].' balance', 'target_user_id' => $row['user_id'],
            'before' => ['total_days' => $row['total_days']], 'after' => ['total_days' => $total],
        ]);
    }

    /** @param array<mixed> $row */
    public function delete(array $row): void
    {
        if ((float) $row['used_days'] > 0 || $row['closed_at'] !== null) {
            throw new RuleViolation(__('This balance was already used (or its year is closed), so it is kept. Lower the total to the days used instead.'));
        }
        $deleted = DB::table('employee_leave_balance')->where('id', $row['id'])->where('used_days', 0)->whereNull('closed_at')->delete();
        if (! $deleted) {
            throw new RuleViolation(__('This balance changed before it could be deleted. Refresh and try again.'));
        }
        $this->audit->log('leave.balance.delete', ['balance_id' => (int) $row['id'], 'year' => (int) $row['year']], [
            'description' => 'Deleted '.$row['name'].'\'s unused '.$row['year'].' '.$row['leave_name'].' balance', 'target_user_id' => $row['user_id'],
        ]);
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
