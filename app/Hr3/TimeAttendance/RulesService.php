<?php

namespace Atiera\Hr3\TimeAttendance;

/**
 * HR3 Attendance rules: the HR3 settings HR changes in one place. They are the same payroll_settings keys payroll
 * reads, so a change is used at once by the kiosk, timesheets, exceptions, leave and payroll.
 *
 * Needs app/Support/hr3/roster.php (hr3_week_start(), hr3_roster_publish_from()).
 */
final class RulesService
{
    /** key => [group, label, unit, min, max, step]. Labels say what the number does, in the order of the flow. */
    public const RULES = [
        'attendance_early_minutes' => ['Clock-in', 'Clock-in opens before the shift', 'minutes', 0, 120, 1],
        'attendance_grace_minutes' => ['Clock-in', 'Grace before a clock-in is late', 'minutes', 0, 30, 1],
        'attendance_clock_out_hours' => ['Clock-in', 'Clock-out accepted until after the shift', 'hours', 1, 12, 1],
        'attendance_kiosk_only' => ['Clock-in', 'Only registered kiosks, once one is registered', '1 = yes, 0 = no', 0, 1, 1],
        'overtime_min_minutes' => ['Overtime', 'Time after the shift counts as overtime from', 'minutes', 0, 120, 1],
        'overtime_requires_approval' => ['Overtime', 'Payroll pays only approved overtime', '1 = yes, 0 = no', 0, 1, 1],
        'min_rest_hours' => ['Schedules', 'Least rest between two shifts', 'hours', 0, 16, 0.5],
        'default_rest_day' => ['Schedules', 'Weekly rest day for dates not scheduled yet', '1 = Monday … 7 = Sunday, 0 = none', 0, 7, 1],
        'attendance_correction_days' => ['Exceptions', 'Corrections can be filed up to', 'days after the work day', 1, 31, 1],
        'attendance_face_review_below' => ['Exceptions', 'Weak face match below', '% (HR checks the photo)', 0, 99, 1],
        'attendance_late_pattern' => ['Exceptions', 'Late pattern: late arrivals in one cut-off', 'times (0 = off)', 0, 15, 1],
        'attendance_absence_pattern' => ['Exceptions', 'Absence pattern: unexcused absences next to a rest day or holiday', 'in one cut-off (0 = off)', 0, 10, 1],
        'absence_deduction' => ['Exceptions', 'Deduct unexcused absences in payroll', '1 = yes, 0 = no', 0, 1, 1],
        'leave_backdate_days' => ['Leave', 'Leave can be filed after it started, up to', 'days', 0, 90, 1],
        'leave_max_off_percent' => ['Leave', 'Warn the approver when more of a department would be off than', '%', 5, 100, 1],
    ];

    /** The value each rule has when it was never saved. */
    public const DEFAULTS = ['attendance_early_minutes' => 30, 'attendance_grace_minutes' => 5, 'attendance_clock_out_hours' => 6, 'attendance_kiosk_only' => 1, 'overtime_min_minutes' => 30,
        'overtime_requires_approval' => 0, 'min_rest_hours' => 8, 'default_rest_day' => 7, 'attendance_correction_days' => 7, 'attendance_face_review_below' => 50,
        'attendance_late_pattern' => 3, 'attendance_absence_pattern' => 2, 'absence_deduction' => 1, 'leave_backdate_days' => 30, 'leave_max_off_percent' => 30];

    /**
     * Save the rules from $input (key => raw form value; empty or not a number keeps the rule) and the first Monday
     * whose schedules wait for publishing ($publishFrom, any date in that week). Values are kept inside each rule's
     * limits. Returns key => ['from' => old, 'to' => new] for what changed, audited as hr3.rules.update.
     */
    public function save(array $input, ?string $publishFrom): array
    {
        $changed = [];
        $current = $this->values();
        foreach (self::RULES as $key => [, $label, , $min, $max]) {
            $raw = $input[$key] ?? '';
            if ($raw === '' || !is_numeric($raw)) {
                continue;
            }
            $value = max($min, min($max, (float) $raw));
            if (!isset($current[$key]) || abs((float) $current[$key] - $value) > 0.0001) {
                hr_exec('INSERT INTO payroll_settings (setting_key, value, label) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$key, $value, 'HR3: ' . $label]);
                $changed[$key] = ['from' => isset($current[$key]) ? (float) $current[$key] : null, 'to' => $value];
            }
        }
        $monday = $publishFrom ? hr3_week_start($publishFrom) : null;
        if ($monday && $monday !== hr3_roster_publish_from()) {
            hr_exec("INSERT INTO erp_settings (setting_key, value, description) VALUES ('roster_publish_from', ?, 'HR3: schedules from this Monday on are seen by staff only after the manager publishes the week')
                     ON DUPLICATE KEY UPDATE value = VALUES(value)", [$monday]);
            $changed['roster_publish_from'] = ['from' => hr3_roster_publish_from(), 'to' => $monday];
        }
        if ($changed) {
            hr_audit('hr3.rules.update', $changed, null, ['description' => 'Changed ' . count($changed) . ' HR3 attendance rule(s)']);
        }
        return $changed;
    }

    /** Every saved payroll setting, key => value. */
    public function values(): array
    {
        return array_column(hr_all('SELECT setting_key, value FROM payroll_settings'), 'value', 'setting_key');
    }

    /** The rules by group: group => [key => rule]. */
    public static function groups(): array
    {
        $groups = [];
        foreach (self::RULES as $key => $rule) {
            $groups[$rule[0]][$key] = $rule;
        }
        return $groups;
    }
}
