<?php

namespace Atiera\Hr3\Shift;

use Atiera\Exceptions\ValidationException;

/**
 * HR3 Holidays and holiday types. Holidays are company-wide: only HR (schedule.manage for all departments) changes
 * them; the page checks that. A holiday type's pay rule is how payroll pays work on that day (app/Support/hr4/hr4.php):
 * regular +100%, special +30%, none = a normal day. A holiday type used by holidays is kept.
 */
final class HolidayService
{
    public const PAY_RULES = ['regular' => 'Regular holiday (+100% for work)', 'special' => 'Special day (+30% for work)', 'none' => 'Normal day (no premium)'];

    /**
     * Copy the active fixed-date recurring holidays of $fromYear to the next year (February 29 is skipped, and a
     * holiday already there by name is not copied twice). Returns how many were copied.
     */
    public function copyRecurring(int $fromYear, string $userId): int
    {
        $copied = 0;
        $rows = hr_all("SELECT holiday_type_id, holiday_name, holiday_date, description FROM holidays
                         WHERE is_recurring_yearly = 1 AND status = 'Active' AND YEAR(holiday_date) = ?", [$fromYear]);
        foreach ($rows as $h) {
            $next = ($fromYear + 1) . substr($h['holiday_date'], 4);
            if (!checkdate((int) substr($next, 5, 2), (int) substr($next, 8, 2), $fromYear + 1)) {
                continue; // February 29
            }
            $copied += hr_exec(
                "INSERT INTO holidays (holiday_id, holiday_type_id, holiday_name, holiday_date, description, is_recurring_yearly, status, created_by)
                                SELECT UUID(), ?, ?, ?, ?, 1, 'Active', ? FROM DUAL
                                 WHERE NOT EXISTS (SELECT 1 FROM holidays WHERE holiday_name = ? AND YEAR(holiday_date) = ?)",
                [$h['holiday_type_id'], $h['holiday_name'], $next, $h['description'], $userId, $h['holiday_name'], $fromYear + 1]
            );
        }
        app_audit('schedule.holiday.copy', ['description' => "Copied $copied recurring holiday(s) from $fromYear to " . ($fromYear + 1)]);
        return $copied;
    }

    public function findHoliday(string $holidayId): ?array
    {
        return hr_one('SELECT * FROM holidays WHERE holiday_id = ?', [$holidayId]);
    }

    /**
     * Add a holiday ($before null) or change $before. $row holds holiday_type_id, holiday_name, holiday_date,
     * description, is_recurring_yearly and status. Returns the success message; throws ValidationException when the
     * name, date or type is missing.
     */
    public function saveHoliday(?array $before, array $row, string $userId): string
    {
        if ($row['holiday_name'] === '' || !$row['holiday_date'] || !hr_val('SELECT 1 FROM holiday_types WHERE holiday_type_id = ?', [$row['holiday_type_id']])) {
            throw new ValidationException('Enter the holiday name, date and type.');
        }
        if ($before) {
            hr_exec('UPDATE holidays SET holiday_type_id = ?, holiday_name = ?, holiday_date = ?, description = ?, is_recurring_yearly = ?, status = ? WHERE holiday_id = ?', [...array_values($row), $before['holiday_id']]);
            app_audit('schedule.holiday.update', ['description' => 'Changed the holiday ' . $row['holiday_name'], 'details' => ['holiday_id' => $before['holiday_id']],
                'before' => array_intersect_key($before, $row), 'after' => $row]);
            return 'Holiday updated.';
        }
        hr_exec('INSERT INTO holidays (holiday_id, holiday_type_id, holiday_name, holiday_date, description, is_recurring_yearly, status, created_by) VALUES (UUID(), ?, ?, ?, ?, ?, ?, ?)', [...array_values($row), $userId]);
        app_audit('schedule.holiday.create', ['description' => 'Added the holiday ' . $row['holiday_name'] . ' on ' . $row['holiday_date']]);
        return 'Holiday added.';
    }

    public function deleteHoliday(array $holiday): void
    {
        hr_exec('DELETE FROM holidays WHERE holiday_id = ?', [$holiday['holiday_id']]);
        app_audit('schedule.holiday.delete', ['description' => 'Deleted the holiday ' . $holiday['holiday_name'] . ' on ' . $holiday['holiday_date']]);
    }

    public function findType(string $typeId): ?array
    {
        return hr_one('SELECT * FROM holiday_types WHERE holiday_type_id = ?', [$typeId]);
    }

    /**
     * Add a holiday type ($before null) or change $before. $row holds type_name, description, color_code, is_paid and
     * pay_rule. Returns the success message; throws ValidationException when the name is missing.
     */
    public function saveType(?array $before, array $row): string
    {
        if ($row['type_name'] === '') {
            throw new ValidationException('Type name is required.');
        }
        if ($before) {
            hr_exec('UPDATE holiday_types SET type_name = ?, description = ?, color_code = ?, is_paid = ?, pay_rule = ? WHERE holiday_type_id = ?', [...array_values($row), $before['holiday_type_id']]);
            app_audit('schedule.holiday_type.update', ['description' => 'Changed the holiday type ' . $row['type_name'], 'details' => ['holiday_type_id' => $before['holiday_type_id']],
                'before' => array_intersect_key($before, $row), 'after' => $row]);
            return 'Holiday type updated.';
        }
        hr_exec('INSERT INTO holiday_types (holiday_type_id, type_name, description, color_code, is_paid, pay_rule) VALUES (UUID(), ?, ?, ?, ?, ?)', array_values($row));
        app_audit('schedule.holiday_type.create', ['description' => 'Added the holiday type ' . $row['type_name']]);
        return 'Holiday type added.';
    }

    /** Delete a holiday type no holiday uses. Throws ValidationException when it is missing or used. */
    public function deleteType(?array $type): void
    {
        if (!$type) {
            throw new ValidationException('Holiday type not found.');
        }
        if (hr_val('SELECT 1 FROM holidays WHERE holiday_type_id = ? LIMIT 1', [$type['holiday_type_id']])) {
            throw new ValidationException('This holiday type is used by holidays, so it is kept. Change or delete those holidays first.');
        }
        hr_exec('DELETE FROM holiday_types WHERE holiday_type_id = ?', [$type['holiday_type_id']]);
        app_audit('schedule.holiday_type.delete', ['description' => 'Deleted the holiday type ' . $type['type_name']]);
    }

    /** Every holiday type by name, with how many holidays use it ('used'). */
    public function types(): array
    {
        return hr_all('SELECT t.*, (SELECT COUNT(*) FROM holidays h WHERE h.holiday_type_id = t.holiday_type_id) AS used FROM holiday_types t ORDER BY t.type_name');
    }

    /** The holidays of $year (and of $month when it is 1 to 12) with their type, by date. */
    public function holidays(int $year, int $month): array
    {
        return hr_all('SELECT h.*, t.type_name, t.color_code, t.is_paid AS type_is_paid, t.pay_rule FROM holidays h JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
                     WHERE YEAR(h.holiday_date) = ?' . ($month >= 1 && $month <= 12 ? ' AND MONTH(h.holiday_date) = ' . $month : '') . ' ORDER BY h.holiday_date', [$year]);
    }

    /** This year's holidays: total, this month, and active ones still to come. */
    public function stats(): array
    {
        return hr_one("SELECT COUNT(*) AS total, COALESCE(SUM(MONTH(holiday_date) = MONTH(CURDATE())), 0) AS this_month,
                        COALESCE(SUM(holiday_date >= CURDATE() AND status = 'Active'), 0) AS upcoming
                   FROM holidays WHERE YEAR(holiday_date) = YEAR(CURDATE())") ?: [];
    }

    /** The next active holiday from today, with the days to go ('days'). */
    public function next(): ?array
    {
        return hr_one("SELECT h.holiday_name, h.holiday_date, DATEDIFF(h.holiday_date, CURDATE()) AS days FROM holidays h WHERE h.holiday_date >= CURDATE() AND h.status = 'Active' ORDER BY h.holiday_date LIMIT 1");
    }
}
