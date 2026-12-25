<?php

namespace App\Hr3\Leave;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

/** HR3 peak-date blocks and the leave types exempt from them. */
final class LeaveBlackoutService
{
    public const MAX_DAYS = 31;

    public function __construct(private AuditTrail $audit) {}

    /** @return array<string, int> */
    public function add(string $name, string $start, string $end, string $departmentId, ?string $userId): array
    {
        $name = mb_substr(trim($name), 0, 120);
        $validDate = static fn (string $date): bool => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $part) === 1
            && checkdate((int) $part[2], (int) $part[3], (int) $part[1]);
        if ($name === '' || ! $validDate($start) || ! $validDate($end) || $end < $start) {
            throw new RuleViolation(__('Enter a name and valid dates (the end cannot be before the start).'));
        }
        if ((strtotime($end) - strtotime($start)) / 86400 > self::MAX_DAYS) {
            throw new RuleViolation(__('A blackout can be at most 31 days.'));
        }
        if ($departmentId !== '' && ! DB::table('departments')->where('department_id', $departmentId)->exists()) {
            throw new RuleViolation(__('Choose a department, or everyone.'));
        }

        $id = DB::table('leave_blackouts')->insertGetId([
            'name' => $name, 'start_date' => $start, 'end_date' => $end,
            'department_id' => $departmentId !== '' ? $departmentId : null, 'created_by' => $userId,
        ]);
        $pending = DB::table('leave_requests as lr')->join('employees as e', 'e.employee_id', '=', 'lr.employee_id')
            ->where('lr.status', 'Pending')->where('lr.start_date', '<=', $end)->where('lr.end_date', '>=', $start)
            ->when($departmentId !== '', fn ($query) => $query->where('e.department_id', $departmentId))->count();
        $this->audit->log('leave.blackout.add', ['blackout_id' => $id, 'name' => $name, 'start' => $start, 'end' => $end, 'department_id' => $departmentId]);

        return ['id' => (int) $id, 'pending' => $pending];
    }

    /** @return array<mixed>|null */
    public function delete(int $id): ?array
    {
        $row = DB::table('leave_blackouts')->where('blackout_id', $id)->first();
        if (! $row) {
            return null;
        }
        DB::table('leave_blackouts')->where('blackout_id', $id)->delete();
        $this->audit->log('leave.blackout.delete', (array) $row);

        return (array) $row;
    }

    /** @param array<int, mixed> $ids */
    public function saveExemptions(array $ids): void
    {
        $exempt = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        $before = DB::table('leave_types')->pluck('ignores_blackout', 'leave_type_id')->all();
        DB::table('leave_types')->update(['ignores_blackout' => 0]);
        if ($exempt !== []) {
            DB::table('leave_types')->whereIn('leave_type_id', $exempt)->update(['ignores_blackout' => 1]);
        }
        $this->audit->log('leave.blackout.exempt', ['exempt' => $exempt], ['before' => $before, 'after' => array_fill_keys($exempt, 1)]);
    }

    /** @return array<int, array<mixed>> */
    public function recent(): array
    {
        return DB::table('leave_blackouts as b')->leftJoin('departments as d', 'd.department_id', '=', 'b.department_id')
            ->where('b.end_date', '>=', now()->subDays(90)->toDateString())->orderBy('b.start_date')
            ->get(['b.*', 'd.name as department_name'])->map(fn ($row) => (array) $row)->all();
    }

    /** @return array<int, array<mixed>> */
    public function departments(): array
    {
        return DB::table('departments')->orderBy('name')->get(['department_id', 'name'])->map(fn ($row) => (array) $row)->all();
    }

    /** @return array<int, array<mixed>> */
    public function leaveTypes(): array
    {
        return DB::table('leave_types')->orderBy('leave_name')->get(['leave_type_id', 'leave_name', 'ignores_blackout'])->map(fn ($row) => (array) $row)->all();
    }
}
