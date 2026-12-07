<?php

namespace Atiera\Hr3\Leave;

use Atiera\Exceptions\ValidationException;

/**
 * HR3 Leave balances: one per employee, leave type and year (app/Support/hr3/leave.php). A balance that days were
 * taken from, or whose year is closed, is history: it is never deleted and its total never drops below the days used.
 *
 * Needs app/Support/hr3/leave.php.
 */
final class LeaveBalanceService
{
    /** One balance with the employee's department, when this person may change it. */
    public function findInScope(int $id): ?array
    {
        $row = hr_one("SELECT b.*, e.department_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name, lt.leave_name
                         FROM employee_leave_balance b JOIN employees e ON e.employee_id = b.employee_id JOIN leave_types lt ON lt.leave_type_id = b.leave_type_id
                        WHERE b.id = ?", [$id]);
        return $row && hr_can('leave.balance.manage', hr_target($row)) ? $row : null;
    }

    /** Change a balance's total (a row from findInScope()); refused in a closed year or below the days used. */
    public function updateTotal(array $row, float $total): void
    {
        if ($row['closed_at'] !== null) {
            throw new ValidationException("The {$row['year']} leave year is closed: its balances can no longer change.");
        }
        if ($total < (float) $row['used_days']) {
            throw new ValidationException('The total cannot be less than the ' . hr3_num((float) $row['used_days']) . ' day(s) already used.');
        }
        hr_exec('UPDATE employee_leave_balance SET total_days = ? WHERE id = ?', [$total, (int) $row['id']]);
        hr3_notify_leave_balance($row['employee_id'], $row['leave_type_id'], $row['total_days'], $total); // bell only
        app_audit('leave.balance.update', ['description' => 'Changed ' . $row['name'] . "'s {$row['year']} " . $row['leave_name'] . ' from ' . hr3_num((float) $row['total_days']) . ' to ' . hr3_num($total) . ' day(s)',
            'details' => ['balance_id' => (int) $row['id'], 'year' => (int) $row['year']], 'target_user_id' => $row['user_id']]);
    }

    /** Delete a balance nobody used yet (a row from findInScope()). */
    public function delete(array $row): void
    {
        // A balance that days were taken from is history: set it to what was used instead of deleting it.
        if ((float) $row['used_days'] > 0 || $row['closed_at'] !== null) {
            throw new ValidationException('This balance was already used (or its year is closed), so it is kept. Lower the total to the days used instead.');
        }
        hr_exec('DELETE FROM employee_leave_balance WHERE id = ? AND used_days = 0 AND closed_at IS NULL', [(int) $row['id']]);
        app_audit('leave.balance.delete', ['description' => 'Deleted ' . $row['name'] . "'s unused {$row['year']} " . $row['leave_name'] . ' balance',
            'details' => ['balance_id' => (int) $row['id'], 'year' => (int) $row['year']], 'target_user_id' => $row['user_id']]);
    }

    /**
     * Give $target (hr3_person()) $total days of each leave type in $typeIds for $year: a new balance, or a changed
     * total. Returns ['processed' => leave names, 'skipped' => what was not given and why].
     */
    public function assign(array $target, int $year, float $total, array $typeIds): array
    {
        $processed = [];
        $skipped = [];
        foreach ($typeIds as $typeId) {
            $type = hr_one('SELECT leave_type_id, leave_name, gender FROM leave_types WHERE leave_type_id = ?', [$typeId]);
            if (!$type) {
                $skipped[] = "ID $typeId (unknown)";
                continue;
            }
            // A leave type for one gender only: never given to an employee of the other (or an unspecified) gender.
            if ($type['gender'] !== 'Both' && strcasecmp(trim((string) $type['gender']), trim((string) ($target['gender'] ?? ''))) !== 0) {
                $skipped[] = $type['leave_name'];
                continue;
            }
            $existing = hr_one('SELECT * FROM employee_leave_balance WHERE employee_id = ? AND leave_type_id = ? AND year = ?', [$target['employee_id'], $typeId, $year]);
            if ($existing) {
                if ($existing['closed_at'] !== null || $total < (float) $existing['used_days']) {
                    $skipped[] = $type['leave_name'] . ($existing['closed_at'] !== null ? ' (year closed)' : ' (below the ' . hr3_num((float) $existing['used_days']) . ' day(s) already used)');
                    continue;
                }
                hr_exec('UPDATE employee_leave_balance SET total_days = ? WHERE employee_id = ? AND leave_type_id = ? AND year = ?', [$total, $target['employee_id'], $typeId, $year]);
                hr3_notify_leave_balance($target['employee_id'], $typeId, $existing['total_days'], $total); // bell only
            } else {
                hr_exec('INSERT INTO employee_leave_balance (employee_id, leave_type_id, year, total_days, used_days) VALUES (?, ?, ?, ?, 0)', [$target['employee_id'], $typeId, $year, $total]);
                hr3_notify_leave_balance($target['employee_id'], $typeId, null, $total); // bell only
            }
            $processed[] = $type['leave_name'];
        }
        if ($processed) {
            app_audit('leave.balance.assign', ['description' => 'Gave ' . $target['name'] . ' ' . hr3_num($total) . " day(s) of $year " . implode(', ', $processed),
                'details' => ['employee_id' => $target['employee_id'], 'year' => $year, 'total_days' => $total, 'leave_types' => $processed], 'target_user_id' => $target['user_id'] ?? null]);
        }
        return ['processed' => $processed, 'skipped' => $skipped];
    }

    /** Start a leave year: the yearly credits (hr3_leave_year_start()). Returns the number of new balances. */
    public function startYear(int $year): int
    {
        return hr3_leave_year_start($year);
    }

    /** Close a leave year: carry-over and SIL cash conversion (hr3_leave_year_close()). */
    public function closeYear(int $year): array
    {
        return hr3_leave_year_close($year);
    }

    /** One employee's balances for $year, with the days still waiting for approval. */
    public function forEmployee(string $employeeId, int $year): array
    {
        return hr_all('SELECT b.*, lt.leave_name, (b.total_days - b.used_days) AS remaining_days,
                              (SELECT COALESCE(SUM(lr.total_days), 0) FROM leave_requests lr WHERE lr.employee_id = b.employee_id AND lr.leave_type_id = b.leave_type_id
                                      AND lr.status = \'Pending\' AND COALESCE(lr.balance_year, YEAR(lr.start_date)) = b.year) AS pending_days
                         FROM employee_leave_balance b JOIN leave_types lt ON lt.leave_type_id = b.leave_type_id
                        WHERE b.year = ? AND b.employee_id = ? ORDER BY lt.leave_name', [$year, $employeeId]);
    }

    /** Every balance of $year this person may see (leave.view scope), with the employee and department names. */
    public function forYear(int $year): array
    {
        [$scopeWhere, $scopeParams] = hr_scope_filter('leave.view', 'e');
        return hr_all("SELECT b.id AS balance_id, b.employee_id, b.year, b.total_days, b.used_days, (b.total_days - b.used_days) AS remaining_days,
                              b.carried_over, b.converted_days, b.closed_at, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name, lt.leave_name
                         FROM employee_leave_balance b JOIN employees e ON e.employee_id = b.employee_id JOIN leave_types lt ON lt.leave_type_id = b.leave_type_id
                         LEFT JOIN departments d ON d.department_id = e.department_id
                        WHERE b.year = ? AND $scopeWhere ORDER BY e.first_name, e.last_name, lt.leave_name", [$year, ...$scopeParams]);
    }

    /** Leave types a balance can be given for. */
    public function leaveTypes(): array
    {
        return hr_all('SELECT leave_type_id, leave_name, gender FROM leave_types ORDER BY leave_name');
    }
}
