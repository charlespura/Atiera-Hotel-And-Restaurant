<?php

namespace App\Hr3\Shift;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;

/**
 * HR3 Shifts: the company-wide shift list. Only HR (schedule.manage for all departments) changes it; the page checks
 * that. The times of a shift already worked (a schedule on a past date) never change, because the late, undertime and
 * overtime of those days were worked out with them. A shift assigned to employees is never deleted.
 */
final class ShiftService
{
    public function __construct(private AuditTrail $audit)
    {
    }

    private const TIME = '/^\d{2}:\d{2}(:\d{2})?$/';

    public function find(string $shiftId): ?array
    {
        return $shiftId !== '' ? Db::one('SELECT * FROM shifts WHERE shift_id = ?', [$shiftId]) : null;
    }

    /** Every shift, earliest first, with how many schedules use it ('used'). */
    public function all(): array
    {
        return Db::all('SELECT s.*, (SELECT COUNT(*) FROM employee_schedules es WHERE es.shift_id = s.shift_id) AS used FROM shifts s ORDER BY s.start_time');
    }

    /**
     * Add a shift ($current null) or change $current. $row holds shift_code, name, start_time, end_time,
     * break_minutes and is_overnight. Returns the success message. Throws RuleViolation with code 1 when the
     * times of a shift already worked would change (a warning), code 0 for other refusals.
     */
    public function save(?array $current, array $row): string
    {
        if ($row['shift_code'] === '' || $row['name'] === '' || !preg_match(self::TIME, $row['start_time']) || !preg_match(self::TIME, $row['end_time'])) {
            throw new RuleViolation('Please fill in all required fields.');
        }
        $id = $current['shift_id'] ?? '';
        if (Db::val('SELECT 1 FROM shifts WHERE shift_code = ? AND shift_id <> ?', [$row['shift_code'], $id])) {
            throw new RuleViolation('Another shift already uses the code ' . $row['shift_code'] . '.');
        }
        if ($current) {
            $timesChange = substr((string) $current['start_time'], 0, 5) !== substr($row['start_time'], 0, 5)
                || substr((string) $current['end_time'], 0, 5) !== substr($row['end_time'], 0, 5)
                || (int) $current['break_minutes'] !== $row['break_minutes'] || (int) $current['is_overnight'] !== $row['is_overnight'];
            if ($timesChange && Db::val('SELECT 1 FROM employee_schedules WHERE shift_id = ? AND work_date < CURDATE() LIMIT 1', [$id])) {
                throw new RuleViolation('This shift was already worked, so its times cannot change (past late and overtime used them). '
                    . 'Create a new shift with the new times and assign it from now on; switch this one off.', 1);
            }
            Db::exec('UPDATE shifts SET shift_code = ?, name = ?, start_time = ?, end_time = ?, break_minutes = ?, is_overnight = ? WHERE shift_id = ?', [...array_values($row), $id]);
            $this->audit->log('schedule.shift.update', ['shift_id' => $id], ['description' => 'Changed the shift ' . $row['shift_code'],
                'before' => array_intersect_key($current, $row), 'after' => $row]);
            return 'Shift updated.';
        }
        $id = bin2hex(random_bytes(16));
        Db::exec('INSERT INTO shifts (shift_id, shift_code, name, start_time, end_time, break_minutes, is_overnight) VALUES (?, ?, ?, ?, ?, ?, ?)', [$id, ...array_values($row)]);
        $this->audit->log('schedule.shift.create', ['shift_id' => $id], ['description' => 'Added the shift ' . $row['shift_code']]);
        return 'Shift added.';
    }

    /** Switch a shift on or off; returns true when it is now on. A switched-off shift is not offered for new schedules. */
    public function toggleActive(array $shift): bool
    {
        $on = (int) $shift['is_active'] ? 0 : 1;
        Db::exec('UPDATE shifts SET is_active = ? WHERE shift_id = ?', [$on, $shift['shift_id']]);
        $this->audit->log('schedule.shift.' . ($on ? 'on' : 'off'), ['shift_id' => $shift['shift_id']], ['description' => 'Switched the shift ' . $shift['shift_code'] . ($on ? ' on' : ' off')]);
        return (bool) $on;
    }

    /** Delete a shift no schedule uses. Throws RuleViolation (code 1, a warning) when it is assigned. */
    public function delete(array $shift): void
    {
        if ((int) Db::val('SELECT COUNT(*) FROM employee_schedules WHERE shift_id = ?', [$shift['shift_id']]) > 0) {
            throw new RuleViolation('Cannot delete shift. This shift is already assigned to employees; switch it off instead.', 1);
        }
        Db::exec('DELETE FROM shifts WHERE shift_id = ?', [$shift['shift_id']]);
        $this->audit->log('schedule.shift.delete', ['shift_id' => $shift['shift_id']], ['description' => 'Deleted the shift ' . $shift['shift_code']]);
    }
}
