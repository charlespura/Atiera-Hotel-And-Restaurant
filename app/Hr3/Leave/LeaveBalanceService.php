<?php

namespace App\Hr3\Leave;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Notifications\Notifier;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/** Employee leave credits and yearly carry-over/conversion. */
final class LeaveBalanceService
{
    public function __construct(private AuditTrail $audit, private Notifier $notifier) {}

    /** @return array<int, array<mixed>> */
    public function forEmployee(string $employeeId, int $year): array
    {
        return DB::table('employee_leave_balance as b')->join('leave_types as t', 't.leave_type_id', '=', 'b.leave_type_id')
            ->where('b.employee_id', $employeeId)->where('b.year', $year)->orderBy('t.leave_name')
            ->get(['b.id', 'b.employee_id', 'b.leave_type_id', 'b.year', 'b.total_days', 'b.used_days', 'b.carried_over', 'b.converted_days', 'b.closed_at', 't.leave_name', 't.gender',
                DB::raw('(b.total_days - b.used_days) as remaining_days'),
                DB::raw("(SELECT COALESCE(SUM(lr.total_days), 0) FROM leave_requests lr WHERE lr.employee_id = b.employee_id AND lr.leave_type_id = b.leave_type_id AND lr.status = 'Pending' AND COALESCE(lr.balance_year, YEAR(lr.start_date)) = b.year) as pending_days")])
            ->map(fn ($row) => (array) $row)->all();
    }

    /** @return array<int, array<mixed>> */
    public function leaveTypes(): array
    {
        return DB::table('leave_types')->orderBy('leave_name')->get(['leave_type_id', 'leave_name', 'gender', 'balance_rule'])->map(fn ($row) => (array) $row)->all();
    }

    /** @return array<int, array<mixed>> */
    public function people(User $user, Access $access): array
    {
        [$where, $params] = $access->scopeWhere($user, 'leave.balance.manage', 'e');

        return DB::table('employees as e')->whereRaw($where, $params)->whereIn('e.status', [1, 2])
            ->orderBy('e.first_name')->orderBy('e.last_name')
            ->get(['e.employee_id', DB::raw("CONCAT(e.first_name, ' ', e.last_name) AS name")])->map(fn ($row) => (array) $row)->all();
    }

    /**
     * @param array<mixed> $typeIds
     * @return array{processed: int, skipped: list<string>}
     */
    public function assign(string $employeeId, int $year, float $total, array $typeIds, User $actor): array
    {
        $processed = 0;
        $skipped = [];
        DB::transaction(function () use ($employeeId, $year, $total, $typeIds, &$processed, &$skipped) {
            $employee = DB::table('employees')->where('employee_id', $employeeId)->lockForUpdate()->first();
            if (! $employee || ! in_array((int) $employee->status, [1, 2], true)) {
                throw new RuleViolation(__('Choose an active employee.'));
            }
            foreach (array_unique(array_map('intval', $typeIds)) as $typeId) {
                $type = DB::table('leave_types')->where('leave_type_id', $typeId)->first();
                if (! $type || $type->balance_rule !== 'yearly') {
                    $skipped[] = 'A selected leave type does not use yearly balances.';

                    continue;
                }
                if ($type->gender !== 'Both' && strcasecmp((string) $type->gender, (string) $employee->gender) !== 0) {
                    $skipped[] = $type->leave_name.' is only for '.strtolower($type->gender).' employees.';

                    continue;
                }
                $balance = DB::table('employee_leave_balance')->where('employee_id', $employeeId)->where('leave_type_id', $typeId)->where('year', $year)->lockForUpdate()->first();
                if ($balance && $balance->closed_at !== null) {
                    $skipped[] = $type->leave_name.' (year closed)';

                    continue;
                }
                if ($balance && $total < (float) $balance->used_days) {
                    $skipped[] = $type->leave_name.' (below days already used)';

                    continue;
                }
                if ($balance) {
                    DB::table('employee_leave_balance')->where('id', $balance->id)->update(['total_days' => $total]);
                } else {
                    DB::table('employee_leave_balance')->insert(['employee_id' => $employeeId, 'leave_type_id' => $typeId, 'year' => $year, 'total_days' => $total, 'used_days' => 0]);
                }
                $processed++;
                if ($employee->user_id) {
                    $this->notifier->user('employee', $employee->user_id, $employee->department_id, 'employee_leave_balance', $employeeId.':'.$typeId,
                        'Leave balance updated', 'Your '.$type->leave_name.' balance for '.$year.' is now '.self::number($total).' day(s).', false);
                }
            }
            if ($processed > 0) {
                $this->audit->log('leave.balance.assign', ['employee_id' => $employeeId, 'year' => $year, 'total_days' => $total, 'leave_type_ids' => array_values(array_unique($typeIds)), 'processed' => $processed], [
                    'description' => 'Assigned '.$processed.' leave balance(s) for '.$year, 'target_user_id' => $employee->user_id,
                ]);
            }
        });

        return ['processed' => $processed, 'skipped' => $skipped];
    }

    public function startYear(int $year): int
    {
        $made = 0;
        $types = DB::table('leave_types')->where('balance_rule', 'yearly')->where('max_days_per_year', '>', 0)->get();
        $employees = DB::table('employees')->whereIn('status', [1, 2])->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', "$year-01-01"))->get(['employee_id', 'gender', 'hire_date']);
        DB::transaction(function () use ($year, $types, $employees, &$made) {
            foreach ($employees as $employee) {
                foreach ($types as $type) {
                    if ($type->gender !== 'Both' && strcasecmp((string) $type->gender, (string) $employee->gender) !== 0) {
                        continue;
                    }
                    $credit = $this->serviceMonths($employee->hire_date, "$year-01-01") >= (int) $type->min_service_months ? (float) $type->max_days_per_year : 0.0;
                    $made += DB::table('employee_leave_balance')->insertOrIgnore(['employee_id' => $employee->employee_id, 'leave_type_id' => $type->leave_type_id, 'year' => $year, 'total_days' => $credit, 'used_days' => 0]);
                }
            }
        });
        $this->audit->log('leave.year.start', ['year' => $year, 'rows' => $made], ['description' => "Started leave year $year ($made balance(s))"]);

        return $made;
    }

    /** @return array{closed: int, carried: float, converted: float} */
    public function closeYear(int $year): array
    {
        if (now()->toDateString() < ($year + 1).'-01-01') {
            throw new RuleViolation(__('Leave year :value1 can be closed from January 1, :value2.', ['value1' => $year, 'value2' => $year + 1]));
        }
        $this->startYear($year + 1);
        $out = ['closed' => 0, 'carried' => 0.0, 'converted' => 0.0];
        DB::transaction(function () use ($year, &$out) {
            $balances = DB::table('employee_leave_balance as b')->join('leave_types as t', 't.leave_type_id', '=', 'b.leave_type_id')
                ->where('b.year', $year)->whereNull('b.closed_at')->where('t.balance_rule', 'yearly')
                ->lockForUpdate()->get(['b.id', 'b.employee_id', 'b.leave_type_id', 'b.total_days', 'b.used_days', 't.convertible', 't.carry_over_max']);
            foreach ($balances as $balance) {
                $unused = max(0, round((float) $balance->total_days - (float) $balance->used_days, 2));
                $convert = (int) $balance->convertible ? $unused : 0.0;
                $carry = (int) $balance->convertible ? 0.0 : min($unused, (float) $balance->carry_over_max);
                DB::table('employee_leave_balance')->where('id', $balance->id)->update(['converted_days' => $convert, 'closed_at' => now()]);
                if ($carry > 0) {
                    DB::table('employee_leave_balance')->where('employee_id', $balance->employee_id)->where('leave_type_id', $balance->leave_type_id)->where('year', $year + 1)
                        ->incrementEach(['total_days' => (float) $carry, 'carried_over' => (float) $carry]);
                }
                $out['closed']++;
                $out['carried'] += $carry;
                $out['converted'] += $convert;
            }
        });
        $this->audit->log('leave.year.close', ['year' => $year] + $out, ['description' => "Closed leave year $year: {$out['carried']} day(s) carried over, {$out['converted']} day(s) converted to cash"]);

        return $out;
    }

    private function serviceMonths(?string $hireDate, string $onDate): int
    {
        if (! $hireDate || $onDate < $hireDate) {
            return 0;
        }
        $diff = (new DateTimeImmutable($hireDate))->diff(new DateTimeImmutable($onDate));

        return $diff->y * 12 + $diff->m;
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
