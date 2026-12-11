<?php

namespace App\Hr3\TimeAttendance;

use App\Models\User;
use App\Support\Access;
use App\Support\Db;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB as LaravelDB;

final class AttendanceLogService
{
    public const FILTERS = ['all', 'late', 'missing_clock_out', 'break_violation', 'no_photo'];

    public function __construct(private Access $access) {}

    public function departmentOf(string $employeeId): ?string
    {
        $department = Db::val('SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1', [$employeeId]);

        return $department === null ? null : (string) $department;
    }

    /** @return array{employees: int, scheduled: int, attendance: int, hours: float} */
    public function today(User $user): array
    {
        [$where, $params] = $this->access->scopeWhere($user, 'attendance.view', 'e');
        $today = now()->toDateString();
        $stats = Db::one(
            "SELECT COUNT(DISTINCT e.employee_id) AS employees,
                    COUNT(DISTINCT CASE WHEN es.work_date = ? THEN es.schedule_id END) AS scheduled,
                    COUNT(DISTINCT CASE WHEN es.work_date = ? AND a.attendance_id IS NOT NULL THEN a.attendance_id END) AS attendance,
                    COALESCE(SUM(CASE WHEN es.work_date = ? THEN a.hours_worked ELSE 0 END), 0) AS hours
               FROM employees e
               LEFT JOIN employee_schedules es ON es.employee_id = e.employee_id
               LEFT JOIN attendance a ON a.schedule_id = es.schedule_id
              WHERE $where",
            [$today, $today, $today, ...$params],
        ) ?? ['employees' => 0, 'scheduled' => 0, 'attendance' => 0, 'hours' => 0];

        return [
            'employees' => (int) $stats['employees'],
            'scheduled' => (int) $stats['scheduled'],
            'attendance' => (int) $stats['attendance'],
            'hours' => round((float) $stats['hours'], 2),
        ];
    }

    /**
     * @return array{data: list<array<string, mixed>>, page: int, lastPage: int, total: int}
     */
    public function records(User $user, string $from, string $to, string $filter, string $search, int $page, int $perPage = 50): array
    {
        [$scopeSql, $scopeParams] = $this->access->scopeWhere($user, 'attendance.view', 'e');
        $where = ['s.work_date BETWEEN ? AND ?', $scopeSql];
        $params = [$from, $to, ...$scopeParams];
        if ($search !== '') {
            $where[] = '(e.employee_id LIKE ? OR e.employee_code LIKE ? OR e.first_name LIKE ? OR e.last_name LIKE ? OR d.name LIKE ?)';
            foreach (range(0, 4) as $_) {
                $params[] = '%'.$search.'%';
            }
        }

        $grace = max(0, min(30, (int) app(Settings::class)->get('attendance_grace_minutes', 5)));
        $late = LaravelDB::connection()->getDriverName() === 'sqlite'
            ? "a.clock_in IS NOT NULL AND TIME(a.clock_in) > TIME(sh.start_time, '+{$grace} minutes')"
            : "a.clock_in IS NOT NULL AND a.clock_in > DATE_ADD(CONCAT(s.work_date, ' ', sh.start_time), INTERVAL {$grace} MINUTE)";
        $missing = $this->missingClockOutSql();
        if ($filter === 'late') {
            $where[] = $late;
        } elseif ($filter === 'missing_clock_out') {
            $where[] = $missing;
        } elseif ($filter === 'break_violation') {
            $where[] = 'a.break_violation = 1';
        } elseif ($filter === 'no_photo') {
            $where[] = "(NULLIF(a.clock_in_image, '') IS NULL OR NULLIF(a.clock_out_image, '') IS NULL)";
        }
        $whereSql = implode(' AND ', $where);
        $fromSql = ' FROM attendance a
                     JOIN employee_schedules s ON s.schedule_id = a.schedule_id
                     JOIN employees e ON e.employee_id = s.employee_id
                     LEFT JOIN departments d ON d.department_id = e.department_id
                     LEFT JOIN positions p ON p.position_id = e.position_id
                     LEFT JOIN shifts sh ON sh.shift_id = s.shift_id ';
        $total = (int) (Db::val('SELECT COUNT(*)'.$fromSql.'WHERE '.$whereSql, $params) ?? 0);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $lastPage));
        $rows = Db::all(
            'SELECT a.attendance_id, s.work_date, e.employee_id, e.employee_code, e.first_name, e.last_name,
                    e.department_id, d.name AS department_name, p.title AS position, sh.start_time, sh.end_time,
                    sh.is_overnight, a.clock_in, a.clock_out, a.break_in, a.break_out, a.break_violation,
                    a.break_over_minutes, a.clock_in_image, a.clock_out_image, a.hours_worked, a.remarks,
                    CASE WHEN '.$missing.' THEN 1 ELSE 0 END AS missing_out'.$fromSql.'
             WHERE '.$whereSql.'
             ORDER BY s.work_date DESC, e.last_name, e.first_name
             LIMIT '.(int) $perPage.' OFFSET '.(($page - 1) * $perPage),
            $params,
        );

        $now = now();
        $rows = array_values(array_map(static function (array $row) use ($grace, $now): array {
            $start = ! empty($row['start_time'])
                ? CarbonImmutable::parse($row['work_date'].' '.$row['start_time'])
                : null;
            $lateMinutes = 0;
            if ($start && ! empty($row['clock_in'])) {
                $delta = strtotime((string) $row['clock_in']) - $start->getTimestamp();
                if ($delta > $grace * 60) {
                    $lateMinutes = (int) ceil($delta / 60);
                }
            }
            if ((int) $row['missing_out'] === 1) {
                $status = 'Missing out';
            } elseif ((int) $row['break_violation'] === 1) {
                $status = 'Break over';
            } elseif ($lateMinutes > 0) {
                $status = 'Late '.$lateMinutes.'m';
            } elseif (empty($row['clock_out'])) {
                $status = 'Working';
            } else {
                $status = 'On time';
            }
            $row['status'] = $status;
            $row['late_minutes'] = $lateMinutes;
            $row['clock_in_photo'] = empty($row['clock_in_image']) ? null : self::photoUrl('clock_in', (string) $row['attendance_id']);
            $row['clock_out_photo'] = empty($row['clock_out_image']) ? null : self::photoUrl('clock_out', (string) $row['attendance_id']);
            $row['hours_label'] = self::hoursLabel($row['hours_worked']);
            $row['today_at'] = $now->toDateString();

            return $row;
        }, $rows));

        return ['data' => $rows, 'page' => $page, 'lastPage' => $lastPage, 'total' => $total];
    }

    /** @return list<array<string, mixed>> */
    public function mine(string $employeeId): array
    {
        return array_values(Db::all(
            'SELECT s.work_date, a.attendance_id, a.clock_in, a.clock_out, a.break_in, a.break_out,
                    a.hours_worked, a.remarks
               FROM attendance a
               JOIN employee_schedules s ON s.schedule_id = a.schedule_id
              WHERE s.employee_id = ?
              ORDER BY s.work_date DESC, a.clock_in DESC
              LIMIT 100',
            [$employeeId],
        ));
    }

    /** @return array<string, mixed> */
    public function latest(string $employeeId): array
    {
        return Db::one(
            'SELECT a.attendance_id, a.clock_in, a.clock_out, a.break_in, a.break_out, sh.start_time, sh.end_time,
                    sh.break_minutes, sh.is_overnight
               FROM attendance a
               JOIN employee_schedules s ON s.schedule_id = a.schedule_id
               LEFT JOIN shifts sh ON sh.shift_id = s.shift_id
              WHERE s.employee_id = ?
              ORDER BY a.clock_in DESC
              LIMIT 1',
            [$employeeId],
        ) ?? [];
    }

    /** @param array<string, mixed> $latest */
    public function workedSeconds(array $latest): int
    {
        if (empty($latest['clock_in'])) {
            return 0;
        }
        $end = ! empty($latest['clock_out']) ? strtotime((string) $latest['clock_out']) : time();
        $worked = $end - strtotime((string) $latest['clock_in']);
        if (! empty($latest['break_in'])) {
            $breakEnd = ! empty($latest['break_out']) ? strtotime((string) $latest['break_out']) : time();
            $worked -= $breakEnd - strtotime((string) $latest['break_in']);
        }

        return $worked;
    }

    /** @return array{0: string, 1: string}|null */
    public function takeBreak(string $employeeId, string $action): ?array
    {
        return LaravelDB::transaction(function () use ($employeeId, $action): ?array {
            $attendance = LaravelDB::table('attendance as a')
                ->join('employee_schedules as s', 's.schedule_id', '=', 'a.schedule_id')
                ->join('shifts as sh', 'sh.shift_id', '=', 's.shift_id')
                ->where('s.employee_id', $employeeId)
                ->whereNull('a.clock_out')
                ->orderByDesc('a.clock_in')
                ->lockForUpdate()
                ->first([
                    'a.attendance_id', 'a.break_in', 'a.break_out', 'a.clock_in',
                    'sh.start_time', 'sh.end_time', 'sh.break_minutes',
                ]);
            if (! $attendance) {
                return null;
            }

            $clockIn = CarbonImmutable::parse((string) $attendance->clock_in);
            $shiftStart = CarbonImmutable::parse($clockIn->toDateString().' '.$attendance->start_time);
            $shiftEnd = CarbonImmutable::parse($clockIn->toDateString().' '.$attendance->end_time);
            if ((string) $attendance->start_time > (string) $attendance->end_time) {
                $shiftEnd = $shiftEnd->addDay();
            }
            $now = CarbonImmutable::now();
            $breakAllowed = (int) $attendance->break_minutes;
            if ($now->lt($shiftStart) || $now->gt($shiftEnd)) {
                return ['danger', 'Cannot record break outside shift hours.'];
            }
            if ($breakAllowed === 0) {
                return ['danger', 'This shift does not allow a break.'];
            }
            if ($action === 'break_in' && empty($attendance->break_in)) {
                LaravelDB::table('attendance')->where('attendance_id', $attendance->attendance_id)->update(['break_in' => $now->toDateTimeString()]);

                return ['success', 'Break started.'];
            }
            if ($action === 'break_out' && ! empty($attendance->break_in) && empty($attendance->break_out)) {
                $duration = ($now->getTimestamp() - strtotime((string) $attendance->break_in)) / 60;
                $over = max(0, round($duration - $breakAllowed, 2));
                $violation = $over > 0 ? 1 : 0;
                LaravelDB::table('attendance')->where('attendance_id', $attendance->attendance_id)->update([
                    'break_out' => $now->toDateTimeString(),
                    'break_violation' => $violation,
                    'break_over_minutes' => $over,
                ]);

                return $violation
                    ? ['danger', "Break exceeded allowed {$breakAllowed} minutes by {$over} minutes."]
                    : ['success', 'Break ended.'];
            }

            return null;
        });
    }

    private function missingClockOutSql(): string
    {
        if (LaravelDB::connection()->getDriverName() === 'sqlite') {
            return "a.clock_out IS NULL AND (CASE WHEN sh.end_time IS NULL THEN s.work_date < CURRENT_DATE
                    ELSE datetime(s.work_date || ' ' || sh.end_time,
                        CASE WHEN sh.is_overnight = 1 OR sh.end_time <= sh.start_time THEN '+1 day' ELSE '+0 day' END) < CURRENT_TIMESTAMP END)";
        }

        return "a.clock_out IS NULL AND (CASE WHEN sh.end_time IS NULL THEN s.work_date < CURDATE()
                ELSE NOW() > DATE_ADD(CONCAT(s.work_date, ' ', sh.end_time),
                    INTERVAL IF(sh.is_overnight = 1 OR sh.end_time <= sh.start_time, 1, 0) DAY) END)";
    }

    private static function hoursLabel(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        $minutes = max(0, (int) round((float) $value * 60));

        return intdiv($minutes, 60).'h '.($minutes % 60).'m';
    }

    private static function photoUrl(string $kind, string $id): string
    {
        return '/include/hr3-file.php?'.http_build_query(['kind' => $kind, 'id' => $id]);
    }
}
