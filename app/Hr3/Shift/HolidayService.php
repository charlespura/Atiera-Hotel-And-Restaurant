<?php

namespace App\Hr3\Shift;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;

/**
 * HR3 Holidays and holiday types. Holidays are company-wide: only HR (schedule.manage for all departments) changes
 * them; the page checks that. A holiday type's pay rule is how payroll pays work on that day (app/Hr4/hr4.php):
 * regular +100%, special +30%, none = a normal day. A holiday type used by holidays is kept.
 */
final class HolidayService
{
    public function __construct(private AuditTrail $audit) {}

    public const PAY_RULES = ['regular' => 'Regular holiday (+100% for work)', 'special' => 'Special day (+30% for work)', 'none' => 'Normal day (no premium)'];

    /**
     * Copy the active fixed-date recurring holidays of $fromYear to the next year (February 29 is skipped, and a
     * holiday already there by name is not copied twice). Returns how many were copied.
     */
    public function copyRecurring(int $fromYear, string $userId): int
    {
        $copied = 0;
        $rows = Db::all("SELECT holiday_type_id, holiday_name, holiday_date, description FROM holidays
                         WHERE is_recurring_yearly = 1 AND status = 'Active' AND YEAR(holiday_date) = ?", [$fromYear]);
        foreach ($rows as $h) {
            $next = ($fromYear + 1).substr($h['holiday_date'], 4);
            if (! checkdate((int) substr($next, 5, 2), (int) substr($next, 8, 2), $fromYear + 1)) {
                continue; // February 29
            }
            $copied += Db::exec(
                "INSERT INTO holidays (holiday_id, holiday_type_id, holiday_name, holiday_date, description, is_recurring_yearly, status, created_by)
                                SELECT UUID(), ?, ?, ?, ?, 1, 'Active', ? FROM DUAL
                                 WHERE NOT EXISTS (SELECT 1 FROM holidays WHERE holiday_name = ? AND YEAR(holiday_date) = ?)",
                [$h['holiday_type_id'], $h['holiday_name'], $next, $h['description'], $userId, $h['holiday_name'], $fromYear + 1]
            );
        }
        $this->record('schedule.holiday.copy', ['description' => "Copied $copied recurring holiday(s) from $fromYear to ".($fromYear + 1)]);

        return $copied;
    }

    /** @return array<string, mixed>|null */
    public function findHoliday(string $holidayId): ?array
    {
        return Db::one('SELECT * FROM holidays WHERE holiday_id = ?', [$holidayId]);
    }

    /**
     * Add a holiday ($before null) or change $before. $row holds holiday_type_id, holiday_name, holiday_date,
     * description, is_recurring_yearly and status. Returns the success message; throws RuleViolation when the
     * name, date or type is missing.
     *
     * @param array<string, int|string> $row
     * @param array<string, mixed>|null $before
     */
    public function saveHoliday(?array $before, array $row, string $userId): string
    {
        if ($row['holiday_name'] === '' || ! $row['holiday_date'] || ! Db::val('SELECT 1 FROM holiday_types WHERE holiday_type_id = ?', [$row['holiday_type_id']])) {
            throw new RuleViolation(__('Enter the holiday name, date and type.'));
        }
        if ($before) {
            Db::exec('UPDATE holidays SET holiday_type_id = ?, holiday_name = ?, holiday_date = ?, description = ?, is_recurring_yearly = ?, status = ? WHERE holiday_id = ?', [...array_values($row), $before['holiday_id']]);
            $this->record('schedule.holiday.update', ['description' => 'Changed the holiday '.$row['holiday_name'], 'details' => ['holiday_id' => $before['holiday_id']],
                'before' => array_intersect_key($before, $row), 'after' => $row]);

            return 'Holiday updated.';
        }
        Db::exec('INSERT INTO holidays (holiday_id, holiday_type_id, holiday_name, holiday_date, description, is_recurring_yearly, status, created_by) VALUES (UUID(), ?, ?, ?, ?, ?, ?, ?)', [...array_values($row), $userId]);
        $this->record('schedule.holiday.create', ['description' => 'Added the holiday '.$row['holiday_name'].' on '.$row['holiday_date']]);

        return 'Holiday added.';
    }

    /** @param array<string, mixed> $holiday */
    public function deleteHoliday(array $holiday): void
    {
        Db::exec('DELETE FROM holidays WHERE holiday_id = ?', [$holiday['holiday_id']]);
        $this->record('schedule.holiday.delete', ['description' => 'Deleted the holiday '.$holiday['holiday_name'].' on '.$holiday['holiday_date']]);
    }

    /** @return array<string, mixed>|null */
    public function findType(string $typeId): ?array
    {
        return Db::one('SELECT * FROM holiday_types WHERE holiday_type_id = ?', [$typeId]);
    }

    /**
     * Add a holiday type ($before null) or change $before. $row holds type_name, description, color_code, is_paid and
     * pay_rule. Returns the success message; throws RuleViolation when the name is missing.
     *
     * @param array<string, int|string> $row
     * @param array<string, mixed>|null $before
     */
    public function saveType(?array $before, array $row): string
    {
        if ($row['type_name'] === '') {
            throw new RuleViolation(__('Type name is required.'));
        }
        if ($before) {
            Db::exec('UPDATE holiday_types SET type_name = ?, description = ?, color_code = ?, is_paid = ?, pay_rule = ? WHERE holiday_type_id = ?', [...array_values($row), $before['holiday_type_id']]);
            $this->record('schedule.holiday_type.update', ['description' => 'Changed the holiday type '.$row['type_name'], 'details' => ['holiday_type_id' => $before['holiday_type_id']],
                'before' => array_intersect_key($before, $row), 'after' => $row]);

            return 'Holiday type updated.';
        }
        Db::exec('INSERT INTO holiday_types (holiday_type_id, type_name, description, color_code, is_paid, pay_rule) VALUES (UUID(), ?, ?, ?, ?, ?)', array_values($row));
        $this->record('schedule.holiday_type.create', ['description' => 'Added the holiday type '.$row['type_name']]);

        return 'Holiday type added.';
    }

    /**
     * Delete a holiday type no holiday uses. Throws RuleViolation when it is missing or used.
     *
     * @param array<string, mixed>|null $type
     */
    public function deleteType(?array $type): void
    {
        if (! $type) {
            throw new RuleViolation(__('Holiday type not found.'));
        }
        if (Db::val('SELECT 1 FROM holidays WHERE holiday_type_id = ? LIMIT 1', [$type['holiday_type_id']])) {
            throw new RuleViolation(__('This holiday type is used by holidays, so it is kept. Change or delete those holidays first.'));
        }
        Db::exec('DELETE FROM holiday_types WHERE holiday_type_id = ?', [$type['holiday_type_id']]);
        $this->record('schedule.holiday_type.delete', ['description' => 'Deleted the holiday type '.$type['type_name']]);
    }

    /**
     * Every holiday type by name, with how many holidays use it ('used').
     *
     * @return list<array<string, mixed>>
     */
    public function types(): array
    {
        return Db::all('SELECT t.*, (SELECT COUNT(*) FROM holidays h WHERE h.holiday_type_id = t.holiday_type_id) AS used FROM holiday_types t ORDER BY t.type_name');
    }

    /**
     * The holidays of $year (and of $month when it is 1 to 12) with their type, by date.
     *
     * @return list<array<string, mixed>>
     */
    public function holidays(int $year, int $month): array
    {
        return Db::all('SELECT h.*, t.type_name, t.color_code, t.is_paid AS type_is_paid, t.pay_rule FROM holidays h JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
                     WHERE YEAR(h.holiday_date) = ?'.($month >= 1 && $month <= 12 ? ' AND MONTH(h.holiday_date) = '.$month : '').' ORDER BY h.holiday_date', [$year]);
    }

    /**
     * This year's holidays: total, this month, and active ones still to come.
     *
     * @return array<string, int>
     */
    public function stats(): array
    {
        return array_map('intval', Db::one("SELECT COUNT(*) AS total, COALESCE(SUM(MONTH(holiday_date) = MONTH(CURDATE())), 0) AS this_month,
                        COALESCE(SUM(holiday_date >= CURDATE() AND status = 'Active'), 0) AS upcoming
                   FROM holidays WHERE YEAR(holiday_date) = YEAR(CURDATE())") ?? []);
    }

    /**
     * The next active holiday from today, with the days to go ('days').
     *
     * @return array<string, mixed>|null
     */
    public function next(): ?array
    {
        return Db::one("SELECT h.holiday_name, h.holiday_date, DATEDIFF(h.holiday_date, CURDATE()) AS days FROM holidays h WHERE h.holiday_date >= CURDATE() AND h.status = 'Active' ORDER BY h.holiday_date LIMIT 1");
    }

    /**
     * Translate the legacy audit options without changing action names or details.
     *
     * @param array<string, mixed> $options
     */
    private function record(string $action, array $options): void
    {
        $details = $options['details'] ?? [];
        unset($options['details']);
        $this->audit->log($action, $details, $options);
    }
}
