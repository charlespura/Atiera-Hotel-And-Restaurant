<?php

namespace App\Hr3\TimeAttendance;

use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB as LaravelDB;

final class RulesService
{
    /** @var array<string, array{0: string, 1: string, 2: string, 3: int|float, 4: int|float, 5: int|float}> */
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

    /** @var array<string, int|float> */
    public const DEFAULTS = [
        'attendance_early_minutes' => 30,
        'attendance_grace_minutes' => 5,
        'attendance_clock_out_hours' => 6,
        'attendance_kiosk_only' => 1,
        'overtime_min_minutes' => 30,
        'overtime_requires_approval' => 0,
        'min_rest_hours' => 8,
        'default_rest_day' => 7,
        'attendance_correction_days' => 7,
        'attendance_face_review_below' => 50,
        'attendance_late_pattern' => 3,
        'attendance_absence_pattern' => 2,
        'absence_deduction' => 1,
        'leave_backdate_days' => 30,
        'leave_max_off_percent' => 30,
    ];

    public function __construct(private AuditTrail $audit) {}

    /** @return array<string, int|float> */
    public function values(): array
    {
        $values = self::DEFAULTS;
        $rows = Db::all(
            'SELECT setting_key, value FROM payroll_settings WHERE setting_key IN ('.implode(',', array_fill(0, count(self::RULES), '?')).')',
            array_keys(self::RULES),
        );
        foreach ($rows as $row) {
            $key = (string) $row['setting_key'];
            if (isset(self::RULES[$key]) && is_numeric($row['value'])) {
                $values[$key] = (float) $row['value'];
            }
        }

        return $values;
    }

    /** @param array<string, mixed> $input
     * @return array<string, array{from: int|float|string|null, to: int|float|string}>
     */
    public function save(array $input, ?string $publishFrom): array
    {
        $current = $this->values();
        $changed = [];
        foreach (self::RULES as $key => [, $label, , $min, $max]) {
            $raw = $input[$key] ?? null;
            if (! is_numeric($raw)) {
                continue;
            }
            $value = max($min, min($max, (float) $raw));
            if (isset($current[$key]) && abs((float) $current[$key] - $value) < 0.0001) {
                continue;
            }
            LaravelDB::table('payroll_settings')->updateOrInsert(
                ['setting_key' => $key],
                ['value' => self::storedValue($value), 'label' => 'HR3: '.$label],
            );
            $changed[$key] = ['from' => $current[$key] ?? null, 'to' => $value];
        }

        $monday = $publishFrom !== null
            ? rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $publishFrom), null, false)?->startOfWeek()->toDateString()
            : null;
        $oldPublishFrom = $this->publishFrom();
        if ($monday !== null && $monday !== $oldPublishFrom) {
            LaravelDB::table('erp_settings')->updateOrInsert(
                ['setting_key' => 'roster_publish_from'],
                [
                    'value' => $monday,
                    'description' => 'HR3: schedules from this Monday on are seen by staff only after the manager publishes the week',
                ],
            );
            $changed['roster_publish_from'] = ['from' => $oldPublishFrom, 'to' => $monday];
        }

        if ($changed !== []) {
            $this->audit->log('hr3.rules.update', $changed, [
                'description' => 'Changed '.count($changed).' HR3 attendance rule(s)',
            ]);
        }

        return $changed;
    }

    public function publishFrom(): string
    {
        return (string) (Db::val("SELECT value FROM erp_settings WHERE setting_key = 'roster_publish_from'") ?? '9999-12-31');
    }

    /** @return array<string, array<string, array{0: string, 1: string, 2: string, 3: int|float, 4: int|float, 5: int|float}>> */
    public static function groups(): array
    {
        $groups = [];
        foreach (self::RULES as $key => $rule) {
            $groups[$rule[0]][$key] = $rule;
        }

        return $groups;
    }

    private static function storedValue(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
