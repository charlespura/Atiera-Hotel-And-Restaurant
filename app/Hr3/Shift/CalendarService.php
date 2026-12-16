<?php

namespace App\Hr3\Shift;

use App\Support\Db;
use Carbon\CarbonImmutable;

final class CalendarService
{
    public function __construct(private RosterService $roster) {}

    public static function text(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\\;', '\\,', '\\n', '\\n', ''], $value);
    }

    public function ics(string $employeeId, string $from, string $to, bool $withDrafts = false): string
    {
        $name = (string) (Db::val(
            "SELECT CONCAT(first_name, ' ', last_name) FROM employees WHERE employee_id = ?",
            [$employeeId],
        ) ?? '');
        $shifts = array_column(
            Db::all('SELECT shift_id, shift_code, name, start_time, end_time FROM shifts'),
            null,
            'shift_id',
        );
        $schedules = array_column(
            Db::all(
                'SELECT work_date, shift_id, notes FROM employee_schedules WHERE employee_id = ? AND work_date BETWEEN ? AND ?',
                [$employeeId, $from, $to],
            ),
            null,
            'work_date',
        );
        $draftWeeks = $withDrafts ? [] : array_fill_keys($this->roster->draftWeeks($employeeId, $from, $to), true);

        $leave = [];
        foreach (Db::all(
            "SELECT start_date, end_date FROM leave_requests
              WHERE employee_id = ? AND status = 'Approved' AND start_date <= ? AND end_date >= ?",
            [$employeeId, $to, $from],
        ) as $row) {
            $start = max((string) $row['start_date'], $from);
            $end = min((string) $row['end_date'], $to);
            for ($date = $start; $date <= $end; $date = CarbonImmutable::parse($date)->addDay()->toDateString()) {
                $leave[$date] = true;
            }
        }

        $holidays = array_column(
            Db::all(
                "SELECT h.holiday_date, h.holiday_name, h.description, t.type_name, t.is_paid
                   FROM holidays h JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
                  WHERE h.holiday_date BETWEEN ? AND ? AND h.status = 'Active'",
                [$from, $to],
            ),
            null,
            'holiday_date',
        );

        $stamp = gmdate('Ymd\THis\Z');
        $uid = static fn (string $date): string => 'UID:'.sha1($employeeId).'-'.$date.'@atiera-hr3';
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Atiera Hotel//Schedule Calendar//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::text(trim($name."'s Schedule")),
            'X-WR-TIMEZONE:Asia/Manila',
            'REFRESH-INTERVAL;VALUE=DURATION:PT6H',
        ];
        $allDay = static function (string $date, string $summary, string $description) use (&$lines, $stamp, $uid): void {
            array_push(
                $lines,
                'BEGIN:VEVENT',
                $uid($date),
                'DTSTAMP:'.$stamp,
                'DTSTART;VALUE=DATE:'.CarbonImmutable::parse($date)->format('Ymd'),
                'DTEND;VALUE=DATE:'.CarbonImmutable::parse($date)->addDay()->format('Ymd'),
                'SUMMARY:'.self::text($summary),
                'DESCRIPTION:'.self::text($description),
                'LOCATION:Atiera Hotel',
                'STATUS:CONFIRMED',
                'END:VEVENT',
            );
        };

        for ($date = $from; $date <= $to; $date = CarbonImmutable::parse($date)->addDay()->toDateString()) {
            if (isset($draftWeeks[RosterService::monday($date)])) {
                continue;
            }
            $schedule = $schedules[$date] ?? null;
            $shift = $schedule ? ($shifts[(string) ($schedule['shift_id'] ?? '')] ?? null) : null;
            if (isset($leave[$date])) {
                $allDay($date, 'On Leave', 'Approved leave');
            } elseif (isset($holidays[$date]) && ! $shift) {
                $holiday = $holidays[$date];
                $description = (string) $holiday['type_name'].' - '.((bool) $holiday['is_paid'] ? 'Paid' : 'Unpaid').' Holiday';
                if (! empty($holiday['description'])) {
                    $description .= "\n".(string) $holiday['description'];
                }
                $allDay($date, (string) $holiday['holiday_name'], $description);
            } elseif ($shift) {
                $endDate = (string) $shift['end_time'] <= (string) $shift['start_time']
                    ? CarbonImmutable::parse($date)->addDay()->toDateString()
                    : $date;
                $description = 'Work shift at Atiera Hotel';
                if (isset($holidays[$date])) {
                    $description .= "\nHoliday: ".(string) $holidays[$date]['holiday_name'];
                }
                if (! empty($schedule['notes'])) {
                    $description .= "\nNotes: ".(string) $schedule['notes'];
                }
                array_push(
                    $lines,
                    'BEGIN:VEVENT',
                    $uid($date),
                    'DTSTAMP:'.$stamp,
                    'DTSTART;TZID=Asia/Manila:'.CarbonImmutable::parse($date.' '.$shift['start_time'])->format('Ymd\THis'),
                    'DTEND;TZID=Asia/Manila:'.CarbonImmutable::parse($endDate.' '.$shift['end_time'])->format('Ymd\THis'),
                    'SUMMARY:'.self::text('Shift '.(string) $shift['shift_code']),
                    'DESCRIPTION:'.self::text($description),
                    'LOCATION:Atiera Hotel',
                    'STATUS:CONFIRMED',
                    'END:VEVENT',
                );
            } else {
                $description = 'Rest day';
                if (! empty($schedule['notes'])) {
                    $description .= "\nNotes: ".(string) $schedule['notes'];
                }
                $allDay($date, 'Day Off', $description);
            }
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines)."\r\n";
    }

    /** @return array<string, mixed>|null the active employee a calendar feed link belongs to */
    public function feedOwner(string $token): ?array
    {
        return Db::one(
            'SELECT f.employee_id FROM calendar_feed_tokens f JOIN employees e ON e.employee_id = f.employee_id
              WHERE f.token = ? AND e.status IN (1, 2)',
            [$token],
        );
    }

    /** @return array<string, mixed>|null the employee and department whose schedule is downloaded */
    public function employee(string $employeeId): ?array
    {
        return Db::one('SELECT employee_id, department_id FROM employees WHERE employee_id = ?', [$employeeId]);
    }
}
