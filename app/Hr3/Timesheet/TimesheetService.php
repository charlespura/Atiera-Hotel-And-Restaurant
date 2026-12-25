<?php

namespace App\Hr3\Timesheet;

use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;

/**
 * HR3 Timesheets (legacy app/Hr3/Timesheet/TimesheetService.php): the filtered list, and approving or rejecting
 * Pending timesheets. A decision follows hr3_timesheet_decide(): never your own, only Pending, only in your
 * department (or company-wide), never on a date whose payroll is approved or whose cut-off is closed.
 */
final class TimesheetService
{
    public function __construct(
        private Access $access,
        private AuditTrail $audit,
        private TimeRules $rules,
        private TimesheetNotices $notices,
    ) {}

    /**
     * hr_view_scope('timesheet.approve'): 'all', 'department' or 'own' (department without a department is 'own').
     */
    public function scope(User $user): string
    {
        $scope = $this->access->scope($user, 'timesheet.approve');
        if ($scope === 'department' && (string) ($this->access->for($user)['department_id'] ?? '') === '') {
            return 'own';
        }

        return $scope ?? 'own';
    }

    /**
     * Approve or reject the given timesheets ($decision 'Approved' or 'Rejected'). The employees are told, and the
     * decision is audited. Returns the flash type and message.
     *
     * @param  list<string>  $ids
     * @return array{0: 'success'|'danger', 1: string}
     */
    public function decide(User $user, array $ids, string $decision, string $note): array
    {
        $changing = $this->notices->changing($ids, $decision, true);
        $result = $this->apply($user, $ids, $decision, $note);
        $this->notices->decided(array_values(array_intersect($changing, $result['changed'])), trim($note) ?: null);
        if ($result['changed']) {
            $this->audit->log('timesheet.'.(count($ids) > 1 ? 'bulk' : 'timesheet').'.'.['Approved' => 'approve', 'Rejected' => 'reject'][$decision], [
                'timesheet_ids' => $result['changed'],
                'skipped' => $result['skipped'],
                'status' => $decision,
            ], ['description' => $decision.' '.count($result['changed']).' timesheet(s)']);
        }
        $skipped = array_count_values($result['skipped']);
        $why = implode('; ', array_map(static fn ($reason, $n) => "$n skipped: $reason", array_keys($skipped), $skipped));

        return [$result['changed'] ? 'success' : 'danger', ($result['changed']
            ? count($result['changed']).' timesheet(s) '.strtolower($decision).'.'
            : 'Nothing changed.').($why !== '' ? ' '.ucfirst($why).'.' : '')];
    }

    /**
     * hr3_timesheet_decide(): returns ['changed' => ids, 'skipped' => [id => reason]].
     *
     * @param  list<string>  $ids
     * @return array{changed: list<string>, skipped: array<string, string>}
     */
    public function apply(User $user, array $ids, string $action, string $note = ''): array
    {
        $out = ['changed' => [], 'skipped' => []];
        if (! in_array($action, ['Approved', 'Rejected'], true)) {
            return $out;
        }
        $note = trim($note);
        $me = $this->access->for($user);
        foreach (array_unique(array_filter(array_map('strval', $ids))) as $id) {
            $row = DB::table('timesheet as t')->join('employees as e', 'e.user_id', '=', 't.user_id')->where('t.timesheet_id', $id)
                ->first(['t.timesheet_id', 't.period_start', 't.status', 't.remarks', 't.user_id', 'e.employee_id', 'e.department_id']);
            if (! $row) {
                $out['skipped'][$id] = 'not found';
            } elseif (! $this->canDecide($user, (array) $row)) {
                $out['skipped'][$id] = (string) $row->employee_id === (string) ($me['employee_id'] ?? '') ? 'your own timesheet' : 'outside your department';
            } elseif ($row->status !== 'Pending') {
                $out['skipped'][$id] = 'already '.strtolower((string) $row->status);
            } elseif ($this->rules->locked(substr((string) $row->period_start, 0, 10))) {
                $out['skipped'][$id] = 'the payroll for that date is approved';
            } else {
                $remarks = $note !== '' ? trim(($row->remarks ? $row->remarks.' · ' : '').$action.': '.$note) : $row->remarks;
                if (DB::table('timesheet')->where('timesheet_id', $id)->where('status', 'Pending')->update([
                    'status' => $action,
                    'reviewed_by' => $user->user_id,
                    'reviewed_at' => now(),
                    'remarks' => $remarks,
                ]) === 1) {
                    $out['changed'][] = $id;
                }
            }
        }

        return $out;
    }

    /**
     * hr3_can_decide('timesheet.approve', $employee): department or company-wide scope that covers the employee, never
     * their own timesheet.
     *
     * @param  array<string, mixed>  $employee
     */
    public function canDecide(User $user, array $employee): bool
    {
        $scope = $this->access->scope($user, 'timesheet.approve');
        if (! in_array($scope, ['department', 'all'], true)) {
            return false;
        }
        $me = $this->access->for($user);
        if ((string) ($me['employee_id'] ?? '') !== '' && (string) ($employee['employee_id'] ?? '') === (string) $me['employee_id']) {
            return false;
        }
        if ((string) ($employee['user_id'] ?? '') !== '' && (string) $employee['user_id'] === (string) $user->user_id) {
            return false;
        }

        return $scope === 'all' || ((string) ($employee['department_id'] ?? '') !== '' && (string) $employee['department_id'] === (string) ($me['department_id'] ?? ''));
    }

    /**
     * The timesheets in the person's scope ('own': their own, 'department': their department), newest first, filtered by
     * employee_name, department, position, status, start_date and end_date (both or neither), id (a timesheet or
     * schedule id).
     *
     * @param  array<string, string|null>  $filter
     * @return list<array<string, mixed>>
     */
    public function rows(string $scope, string $userId, ?string $userDepartmentId, array $filter): array
    {
        $filters = [];
        $params = [];
        if ($scope === 'own') {
            $filters[] = 't.user_id = ?';             // employees: only their own
            $params[] = $userId;
        } elseif ($scope === 'department' && $userDepartmentId) {
            $filters[] = 'e.department_id = ?';       // managers: their department
            $params[] = $userDepartmentId;
        }
        if (! empty($filter['employee_name'])) {
            $filters[] = "CONCAT(e.first_name,' ',e.last_name) LIKE ?";
            $params[] = '%'.$filter['employee_name'].'%';
        }
        if (! empty($filter['department'])) {
            $filters[] = 'e.department_id = ?';
            $params[] = (string) $filter['department'];
        }
        if (! empty($filter['position'])) {
            $filters[] = 'e.position_id = ?';
            $params[] = (string) $filter['position'];
        }
        if (! empty($filter['status'])) {
            $filters[] = 't.status = ?';
            $params[] = (string) $filter['status'];
        }
        if (! empty($filter['start_date']) && ! empty($filter['end_date'])) {
            $filters[] = 't.period_start BETWEEN ? AND ?';
            array_push($params, $filter['start_date'], $filter['end_date']);
        }
        if ((string) ($filter['id'] ?? '') !== '') {
            $filters[] = '(t.timesheet_id = ? OR t.schedule_id = ?)';
            array_push($params, $filter['id'], $filter['id']);
        }
        $where = $filters ? 'WHERE '.implode(' AND ', $filters) : '';

        return array_values(array_map(static fn (\stdClass $row): array => (array) $row, DB::select("SELECT t.*, CONCAT(e.first_name, ' ', e.last_name) AS employee_name, d.name AS department_name, p.title AS position_title
          FROM timesheet t
          INNER JOIN employees e ON t.user_id = e.user_id
          LEFT JOIN departments d ON e.department_id = d.department_id
          LEFT JOIN positions p ON e.position_id = p.position_id
          $where
         ORDER BY t.period_start DESC", $params)));
    }

    /** @return array<int, array{department_id: string, name: string}> */
    public function departments(): array
    {
        return DB::table('departments')->get(['department_id', 'name'])
            ->map(fn ($row): array => ['department_id' => (string) $row->department_id, 'name' => (string) $row->name])->all();
    }

    /**
     * Every position for company-wide scope; otherwise the positions defined in the department.
     *
     * @return list<array{position_id: string, title: string, department_id: string}>
     */
    public function positions(string $scope, string $departmentId): array
    {
        $rows = $scope === 'all'
            ? DB::select('SELECT position_id, title, department_id FROM positions ORDER BY title')
            : DB::select('SELECT DISTINCT p.position_id, p.title, p.department_id FROM positions p WHERE p.department_id = ? ORDER BY p.title', [$departmentId]);

        return array_map(static fn (\stdClass $row): array => [
            'position_id' => (string) $row->position_id,
            'title' => (string) $row->title,
            'department_id' => (string) ($row->department_id ?? ''),
        ], array_values($rows));
    }
}
