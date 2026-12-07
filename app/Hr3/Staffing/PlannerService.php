<?php

namespace Atiera\Hr3\Staffing;

use Atiera\Exceptions\ValidationException;

/**
 * HR3 Staffing planner: staff needed vs staff scheduled for the next days, from CORE1 occupancy and arrivals
 * and CORE2 banquets (app/Support/hr3/workforce.php, which the controller loads). Assigning writes the HR3
 * schedule through its rules (app/Support/hr3/time.php) and tells each employee.
 */
final class PlannerService
{
    public const DEPARTMENT_SETTINGS = ['staffing_dept_housekeeping', 'staffing_dept_frontoffice', 'staffing_dept_fnb'];
    /** Ratio settings with their allowed range. */
    public const RATIO_SETTINGS = ['staffing_rooms_per_attendant' => [1, 40], 'staffing_frontoffice_base' => [0, 20], 'staffing_arrivals_per_agent' => [1, 200],
        'staffing_fnb_base' => [0, 50], 'staffing_guests_per_server' => [1, 100]];

    /** Saves which department is each area and the ratios ($in: setting key => value); ratios are kept within range. */
    public function saveSettings(array $in): void
    {
        foreach (self::DEPARTMENT_SETTINGS as $key) {
            $value = $in[$key];
            if ($value !== '' && !hr_val('SELECT 1 FROM departments WHERE department_id = ?', [$value])) {
                throw new ValidationException('Choose existing departments.');
            }
            hr_exec('UPDATE erp_settings SET value = ? WHERE setting_key = ?', [$value, $key]);
        }
        foreach (self::RATIO_SETTINGS as $key => [$min, $max]) {
            hr_exec('UPDATE erp_settings SET value = ? WHERE setting_key = ?', [(string) max($min, min($max, (int) $in[$key])), $key]);
        }
        hr_audit('hr3.staffing.settings', []);
    }

    public function shift(string $shiftId): ?array
    {
        return hr_one("SELECT * FROM shifts WHERE shift_id = ?", [$shiftId]);
    }

    /**
     * Gives each chosen employee who is still free that day the shift, through the HR3 schedule rules, and tells
     * them. $area is [label, setting, rule] from wf_staffing_areas(). Returns the flashes, each [type, message].
     */
    public function assign(string $department, string $date, string $areaKey, array $area, array $shift, array $ids): array
    {
        $flashes = [];
        $free = array_column(wf_free_employees($department, $date), 'name', 'employee_id');
        $assigned = [];
        $refused = [];
        require_once APP_ROOT . '/app/Support/hr3/time.php';
        foreach ($ids as $employeeId) {
            if (!isset($free[$employeeId])) {
                continue; // scheduled meanwhile, on leave, or not in this department
            }
            // The HR3 schedule rules: rest between shifts, rest-day work (premium), leave, payroll lock.
            $saved = hr3_schedule_save($employeeId, $date, $shift['shift_id']);
            if (!$saved['saved']) {
                $refused[] = $free[$employeeId] . ': ' . ($saved['errors'][0] ?? 'not allowed');
                continue;
            }
            hr_exec(
                "UPDATE employee_schedules SET notes = COALESCE(NULLIF(notes, ''), ?) WHERE employee_id = ? AND work_date = ?",
                ['Staffing planner: ' . $area[0] . ' (' . $area[2] . ')', $employeeId, $date]
            );
            hr3_schedule_changed($employeeId, $date); // the employee is told about their new shift
            $assigned[] = $free[$employeeId] . ($saved['rest_day_work'] ? ' (rest-day work)' : '');
        }
        if ($refused) {
            $flashes[] = ['warning', 'Not added: ' . implode('; ', $refused)];
        }
        hr_audit('hr3.staffing.assign', ['date' => $date, 'area' => $areaKey, 'shift' => $shift['name'], 'count' => count($assigned)]);
        $flashes[] = [$assigned ? 'success' : 'warning', $assigned ? count($assigned) . ' ' . $area[0] . ' shift(s) added on ' . hr_date($date, 'M j') . ' (' . $shift['name'] . '): ' . implode(', ', $assigned) . '. They are notified.'
            : 'Nobody was added: they are already scheduled or on leave.'];
        return $flashes;
    }

    /** Active shifts for the picker: [shift_id => "MORNING 07:00–15:00"]. */
    public function shifts(): array
    {
        return array_column(hr_all("SELECT shift_id, CONCAT(name, ' ', TIME_FORMAT(start_time, '%H:%i'), '–', TIME_FORMAT(end_time, '%H:%i')) AS label FROM shifts WHERE is_active = 1 ORDER BY start_time"), 'label', 'shift_id');
    }

    /** Every department: [department_id => name]. */
    public function departments(): array
    {
        return array_column(hr_all('SELECT department_id, name FROM departments'), 'name', 'department_id');
    }
}
