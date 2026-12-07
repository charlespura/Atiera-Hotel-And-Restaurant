<?php

namespace Atiera\Hr3\Timesheet;

/**
 * HR3 Timesheets: the filtered list, and approving or rejecting Pending timesheets. Timesheets are made from
 * attendance and approved leave by the shared HR3 rules (hr3_timesheet_sync(), app/Support/hr3/time.php); a
 * decision follows hr3_timesheet_decide(): never your own, only Pending, never on a date whose payroll is approved.
 *
 * Needs app/Support/hr3/time.php and app/Support/hr3/notifications.php.
 */
final class TimesheetService
{
    /**
     * Approve or reject the given timesheets ($decision 'Approved' or 'Rejected'). The employees are told, and the
     * decision is audited. Returns the flash type and message.
     */
    public function decide(array $ids, string $decision, string $note): array
    {
        $changing = hr3_timesheets_changing($ids, $decision, true);
        $timesheetPost = hr3_timesheet_decide($ids, $decision, $note);
        hr3_timesheets_decided(array_values(array_intersect($changing, $timesheetPost['changed'])), null, trim($note) ?: null);
        if ($timesheetPost['changed']) {
            app_audit('timesheet.' . (count($ids) > 1 ? 'bulk' : 'timesheet') . '.' . ['Approved' => 'approve', 'Rejected' => 'reject'][$decision], [
                'description' => $decision . ' ' . count($timesheetPost['changed']) . ' timesheet(s)',
                'details' => ['timesheet_ids' => $timesheetPost['changed'], 'skipped' => $timesheetPost['skipped'], 'status' => $decision],
            ]);
        }
        $skipped = array_count_values($timesheetPost['skipped']);
        $why = implode('; ', array_map(static fn ($reason, $n) => "$n skipped: $reason", array_keys($skipped), $skipped));
        return [$timesheetPost['changed'] ? 'success' : 'danger', ($timesheetPost['changed']
            ? count($timesheetPost['changed']) . ' timesheet(s) ' . strtolower($decision) . '.'
            : 'Nothing changed.') . ($why !== '' ? ' ' . ucfirst($why) . '.' : '')];
    }

    /**
     * The timesheets in the person's scope ('own': their own, 'department': their department), newest first, filtered
     * by $filter: employee_name, department, position, status, start_date and end_date (both or neither), id (a
     * timesheet or schedule id).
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
            $params[] = (string) $userDepartmentId;
        }
        if (!empty($filter['employee_name'])) {
            $filters[] = "CONCAT(e.first_name,' ',e.last_name) LIKE ?";
            $params[] = '%' . $filter['employee_name'] . '%';
        }
        if (!empty($filter['department'])) {
            $filters[] = 'e.department_id = ?';
            $params[] = (string) $filter['department'];
        }
        if (!empty($filter['position'])) {
            $filters[] = 'e.position_id = ?';
            $params[] = (string) $filter['position'];
        }
        if (!empty($filter['status'])) {
            $filters[] = 't.status = ?';
            $params[] = (string) $filter['status'];
        }
        if (!empty($filter['start_date']) && !empty($filter['end_date'])) {
            $filters[] = 't.period_start BETWEEN ? AND ?';
            array_push($params, $filter['start_date'], $filter['end_date']);
        }
        if ((string) ($filter['id'] ?? '') !== '') {
            $filters[] = '(t.timesheet_id = ? OR t.schedule_id = ?)';
            array_push($params, $filter['id'], $filter['id']);
        }
        $where = $filters ? 'WHERE ' . implode(' AND ', $filters) : '';

        return hr_all("SELECT t.*, CONCAT(e.first_name, ' ', e.last_name) AS employee_name, d.name AS department_name, p.title AS position_title
          FROM timesheet t
          INNER JOIN employees e ON t.user_id = e.user_id
          LEFT JOIN departments d ON e.department_id = d.department_id
          LEFT JOIN positions p ON e.position_id = p.position_id
          $where
         ORDER BY t.period_start DESC", $params);
    }

    public function departments(): array
    {
        return hr_all('SELECT department_id, name FROM departments');
    }

    /** Every position for company-wide scope; otherwise the positions held in the department. */
    public function positions(string $scope, string $departmentId): array
    {
        return $scope === 'all'
            ? hr_all('SELECT position_id, title FROM positions ORDER BY title')
            : hr_all('SELECT DISTINCT p.position_id, p.title FROM positions p JOIN employees e ON e.position_id = p.position_id WHERE e.department_id = ? ORDER BY p.title', [$departmentId]);
    }
}
