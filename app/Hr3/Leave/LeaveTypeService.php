<?php

namespace Atiera\Hr3\Leave;

use Atiera\Exceptions\ValidationException;

/**
 * HR3 Leave types and their rules, as app/Support/hr3/leave.php reads them. A type with leave requests or used
 * balances is kept for the record.
 *
 * Needs app/Support/hr3/leave.php.
 */
final class LeaveTypeService
{
    public const BALANCE_RULES = ['yearly' => 'Yearly balance (given each year)', 'per_event' => 'Each time, up to the days (maternity, paternity)', 'none' => 'No balance (leave without pay)'];
    public const COUNT_RULES = ['work_days' => 'Work days only (rest days and holidays do not count)', 'calendar_days' => 'Calendar days (maternity, special leave for women)'];

    /** The form's values ($input: field => text as typed), cleaned into the leave_types columns. */
    public static function clean(array $input): array
    {
        $in = static fn (string $key): string => (string) ($input[$key] ?? '');
        $number = static fn (string $key): ?float => $in($key) !== '' ? max(0, (float) $in($key)) : null;
        return [
            'leave_name' => mb_substr($in('leave_name'), 0, 100),
            'description' => mb_substr($in('description'), 0, 1000),
            'max_days_per_year' => $in('max_days_per_year') !== '' ? max(0, (int) $in('max_days_per_year')) : null,
            'gender' => in_array($in('gender'), ['Both', 'Male', 'Female'], true) ? $in('gender') : 'Both',
            'is_paid' => $in('is_paid') === '0' ? 0 : 1,
            'balance_rule' => isset(self::BALANCE_RULES[$in('balance_rule')]) ? $in('balance_rule') : 'yearly',
            'count_rule' => isset(self::COUNT_RULES[$in('count_rule')]) ? $in('count_rule') : 'work_days',
            'min_service_months' => (int) ($number('min_service_months') ?? 0),
            'max_events' => $number('max_events') === null ? null : (int) $number('max_events'),
            'carry_over_max' => (float) ($number('carry_over_max') ?? 0),
            'convertible' => $in('convertible') !== '' ? 1 : 0,
            'attachment_after_days' => $number('attachment_after_days'),
            'notice_days' => (int) ($number('notice_days') ?? 0),
        ];
    }

    /** Save a cleaned type (clean()): changes type $id when it exists, otherwise adds it. Returns [id, added?]. */
    public function save(int $id, array $type): array
    {
        if ($type['leave_name'] === '') {
            throw new ValidationException('Leave name is required.');
        }
        $columns = array_keys($type);
        $before = $id ? $this->find($id) : null;
        if ($before) {
            hr_exec('UPDATE leave_types SET ' . implode(' = ?, ', $columns) . ' = ? WHERE leave_type_id = ?', [...array_values($type), $id]);
            app_audit('leave.type.update', ['description' => 'Changed the leave type ' . $type['leave_name'], 'details' => ['leave_type_id' => $id],
                'before' => array_intersect_key($before, $type), 'after' => $type]);
            return [$id, false];
        }
        hr_exec('INSERT INTO leave_types (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')', array_values($type));
        $id = (int) hr_db()->insert_id;
        app_audit('leave.type.create', ['description' => 'Added the leave type ' . $type['leave_name'], 'details' => ['leave_type_id' => $id]]);
        return [$id, true];
    }

    /** Delete a type nobody filed or used yet. */
    public function delete(int $id): void
    {
        $type = $this->find($id);
        $inUse = (int) hr_val('SELECT (SELECT COUNT(*) FROM leave_requests WHERE leave_type_id = ?) + (SELECT COUNT(*) FROM employee_leave_balance WHERE leave_type_id = ? AND used_days > 0)', [$id, $id]);
        if (!$type) {
            throw new ValidationException('Leave type not found.');
        }
        if ($inUse > 0) {
            throw new ValidationException('This leave type has leave requests or used balances, so it is kept for the record.');
        }
        hr_exec('DELETE FROM leave_types WHERE leave_type_id = ?', [$id]);
        app_audit('leave.type.delete', ['description' => 'Deleted the leave type ' . $type['leave_name'], 'details' => ['leave_type_id' => $id]]);
    }

    public function find(int $id): ?array
    {
        return hr_one('SELECT * FROM leave_types WHERE leave_type_id = ?', [$id]);
    }

    public function all(): array
    {
        return hr_all('SELECT * FROM leave_types ORDER BY leave_type_id');
    }

    /** A type's rules in a few words, e.g. "Work days · 6 months of service · cash at year end". */
    public static function rulesText(array $t): string
    {
        $parts = [$t['count_rule'] === 'calendar_days' ? 'Calendar days' : 'Work days'];
        if ((int) $t['min_service_months'] > 0) {
            $parts[] = (int) $t['min_service_months'] . ' months of service';
        }
        if ($t['max_events'] !== null) {
            $parts[] = 'up to ' . (int) $t['max_events'] . ' times';
        }
        if ((float) $t['carry_over_max'] > 0) {
            $parts[] = 'carry over ' . hr3_num((float) $t['carry_over_max']);
        }
        if ($t['attachment_after_days'] !== null) {
            $parts[] = (float) $t['attachment_after_days'] > 0 ? 'attachment above ' . hr3_num((float) $t['attachment_after_days']) . ' day(s)' : 'attachment needed';
        }
        if ((int) $t['notice_days'] > 0) {
            $parts[] = 'file ' . (int) $t['notice_days'] . ' days ahead';
        }
        if ((int) $t['convertible']) {
            $parts[] = 'cash at year end';
        }
        return implode(' · ', $parts);
    }
}
