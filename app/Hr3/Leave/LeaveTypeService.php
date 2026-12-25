<?php

namespace App\Hr3\Leave;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;

/** HR3 leave type rules used by the leave request and balance workflows. */
final class LeaveTypeService
{
    public const BALANCE_RULES = [
        'yearly' => 'Yearly balance (given each year)',
        'per_event' => 'Each time, up to the days (maternity, paternity)',
        'none' => 'No balance (leave without pay)',
    ];

    public const COUNT_RULES = [
        'work_days' => 'Work days only (rest days and holidays do not count)',
        'calendar_days' => 'Calendar days (maternity, special leave for women)',
    ];

    public function __construct(private AuditTrail $audit) {}

    /**
     * @param array<mixed> $input
     * @return array<string, mixed>
     */
    public static function clean(array $input): array
    {
        $in = static fn (string $key): string => (string) ($input[$key] ?? '');
        $number = static fn (string $key): ?float => $in($key) !== '' ? max(0.0, (float) $in($key)) : null;
        $maxEvents = $number('max_events');

        return [
            'leave_name' => mb_substr($in('leave_name'), 0, 100),
            'description' => mb_substr($in('description'), 0, 1000),
            'max_days_per_year' => $in('max_days_per_year') !== '' ? max(0, (int) $in('max_days_per_year')) : null,
            'gender' => in_array($in('gender'), ['Both', 'Male', 'Female'], true) ? $in('gender') : 'Both',
            'is_paid' => $in('is_paid') === '0' ? 0 : 1,
            'balance_rule' => isset(self::BALANCE_RULES[$in('balance_rule')]) ? $in('balance_rule') : 'yearly',
            'count_rule' => isset(self::COUNT_RULES[$in('count_rule')]) ? $in('count_rule') : 'work_days',
            'min_service_months' => (int) ($number('min_service_months') ?? 0),
            'max_events' => $maxEvents === null ? null : (int) $maxEvents,
            'carry_over_max' => (float) ($number('carry_over_max') ?? 0),
            'convertible' => $in('convertible') !== '' ? 1 : 0,
            'attachment_after_days' => $number('attachment_after_days'),
            'notice_days' => (int) ($number('notice_days') ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $type
     * @return array{0: int, 1: bool}
     */
    public function save(int $id, array $type): array
    {
        if ($type['leave_name'] === '') {
            throw new RuleViolation(__('Leave name is required.'));
        }

        $columns = array_keys($type);
        $before = $id ? $this->find($id) : null;
        if ($before) {
            Db::exec('UPDATE leave_types SET '.implode(' = ?, ', $columns).' = ? WHERE leave_type_id = ?', [...array_values($type), $id]);
            $this->audit->log('leave.type.update', ['leave_type_id' => $id], [
                'description' => 'Changed the leave type '.$type['leave_name'],
                'before' => array_intersect_key($before, $type), 'after' => $type,
            ]);

            return [$id, false];
        }

        Db::exec('INSERT INTO leave_types ('.implode(', ', $columns).') VALUES ('.implode(', ', array_fill(0, count($columns), '?')).')', array_values($type));
        $id = (int) Db::val('SELECT LAST_INSERT_ID()');
        $this->audit->log('leave.type.create', ['leave_type_id' => $id], ['description' => 'Added the leave type '.$type['leave_name']]);

        return [$id, true];
    }

    public function delete(int $id): void
    {
        $type = $this->find($id);
        if (! $type) {
            throw new RuleViolation(__('Leave type not found.'));
        }
        $inUse = (int) Db::val('SELECT (SELECT COUNT(*) FROM leave_requests WHERE leave_type_id = ?) + (SELECT COUNT(*) FROM employee_leave_balance WHERE leave_type_id = ? AND used_days > 0)', [$id, $id]);
        if ($inUse > 0) {
            throw new RuleViolation(__('This leave type has leave requests or used balances, so it is kept for the record.'));
        }

        Db::exec('DELETE FROM leave_types WHERE leave_type_id = ?', [$id]);
        $this->audit->log('leave.type.delete', ['leave_type_id' => $id], ['description' => 'Deleted the leave type '.$type['leave_name']]);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return Db::one('SELECT * FROM leave_types WHERE leave_type_id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return Db::all('SELECT * FROM leave_types ORDER BY leave_type_id');
    }

    /** @param array<mixed> $type */
    public static function rulesText(array $type): string
    {
        $parts = [$type['count_rule'] === 'calendar_days' ? 'Calendar days' : 'Work days'];
        if ((int) $type['min_service_months'] > 0) {
            $parts[] = (int) $type['min_service_months'].' months of service';
        }
        if ($type['max_events'] !== null) {
            $parts[] = 'up to '.(int) $type['max_events'].' times';
        }
        if ((float) $type['carry_over_max'] > 0) {
            $parts[] = 'carry over '.self::number((float) $type['carry_over_max']);
        }
        if ($type['attachment_after_days'] !== null) {
            $parts[] = (float) $type['attachment_after_days'] > 0
                ? 'attachment above '.self::number((float) $type['attachment_after_days']).' day(s)'
                : 'attachment needed';
        }
        if ((int) $type['notice_days'] > 0) {
            $parts[] = 'file '.(int) $type['notice_days'].' days ahead';
        }
        if ((int) $type['convertible']) {
            $parts[] = 'cash at year end';
        }

        return implode(' · ', $parts);
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
