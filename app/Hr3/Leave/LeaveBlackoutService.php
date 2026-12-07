<?php

namespace Atiera\Hr3\Leave;

use Atiera\Exceptions\ValidationException;

/**
 * HR3 Leave blackout dates: peak dates when planned leave cannot be filed, for the whole hotel or one department
 * (for example Christmas to New Year, Holy Week, a big banquet). Leave types marked "can be filed on blackout
 * dates" (sick, maternity, paternity, bereavement, special leave for women) still can. A request filed before a
 * blackout was added only shows the approver a warning (app/Support/hr3/leave.php).
 */
final class LeaveBlackoutService
{
    /** The longest blackout, in days. */
    public const MAX_DAYS = 31;

    /**
     * Add a blackout ($departmentId '' = everyone). Dates are Y-m-d or null when the form value was not a date.
     * Returns how many pending requests fall on the dates (their approvers see a warning).
     */
    public function add(string $name, ?string $start, ?string $end, string $departmentId, ?string $userId): int
    {
        $name = mb_substr($name, 0, 120);
        if ($name === '' || !$start || !$end || $end < $start) {
            throw new ValidationException('Enter a name and valid dates (the end cannot be before the start).');
        }
        if ((strtotime($end) - strtotime($start)) / 86400 > self::MAX_DAYS) {
            throw new ValidationException('A blackout can be at most 31 days.');
        }
        if ($departmentId !== '' && !hr_val('SELECT 1 FROM departments WHERE department_id = ?', [$departmentId])) {
            throw new ValidationException('Choose a department, or everyone.');
        }
        hr_exec(
            'INSERT INTO leave_blackouts (name, start_date, end_date, department_id, created_by) VALUES (?, ?, ?, ?, ?)',
            [$name, $start, $end, $departmentId !== '' ? $departmentId : null, $userId]
        );
        $pending = (int) hr_val(
            "SELECT COUNT(*) FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id
              WHERE lr.status = 'Pending' AND lr.start_date <= ? AND lr.end_date >= ?" . ($departmentId !== '' ? ' AND e.department_id = ?' : ''),
            $departmentId !== '' ? [$end, $start, $departmentId] : [$end, $start]
        );
        hr_audit('leave.blackout.add', ['name' => $name, 'start' => $start, 'end' => $end, 'department_id' => $departmentId], null, ['description' => "Added the leave blackout $name"]);
        return $pending;
    }

    /** Remove a blackout. Returns the removed row, or null when there is none. */
    public function delete(int $id): ?array
    {
        $row = hr_one('SELECT * FROM leave_blackouts WHERE blackout_id = ?', [$id]);
        if ($row) {
            hr_exec('DELETE FROM leave_blackouts WHERE blackout_id = ?', [(int) $row['blackout_id']]);
            hr_audit('leave.blackout.delete', $row, null, ['description' => 'Removed the leave blackout ' . $row['name']]);
        }
        return $row;
    }

    /** The leave types in $exemptTypeIds can be filed on blackout dates; every other type cannot. */
    public function saveExemptions(array $exemptTypeIds): void
    {
        $exempt = array_map('intval', $exemptTypeIds);
        foreach (hr_all('SELECT leave_type_id FROM leave_types') as $type) {
            hr_exec('UPDATE leave_types SET ignores_blackout = ? WHERE leave_type_id = ?', [in_array((int) $type['leave_type_id'], $exempt, true) ? 1 : 0, $type['leave_type_id']]);
        }
        hr_audit('leave.blackout.exempt', ['exempt' => $exempt], null, ['description' => 'Changed which leave types can be filed on blackout dates']);
    }

    /** Blackouts that end at most 90 days ago, with their department's name. */
    public function recent(): array
    {
        return hr_all("SELECT b.*, d.name AS department_name FROM leave_blackouts b LEFT JOIN departments d ON d.department_id = b.department_id
                        WHERE b.end_date >= CURDATE() - INTERVAL 90 DAY ORDER BY b.start_date");
    }

    public function departments(): array
    {
        return hr_all('SELECT department_id, name FROM departments ORDER BY name');
    }

    /** Every leave type and whether it can be filed on blackout dates. */
    public function leaveTypes(): array
    {
        return hr_all('SELECT leave_type_id, leave_name, ignores_blackout FROM leave_types ORDER BY leave_name');
    }
}
