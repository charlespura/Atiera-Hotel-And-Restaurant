<?php

namespace App\Hr3\Timesheet;

use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The HR3 time rules from legacy/app/Hr3/time.php that timesheets need: the shift window, the hours of a worked
 * day, 15-day pay periods, the payroll / cut-off lock, holidays and schedule rows. The arithmetic is copied as is,
 * so a timesheet comes out the same whichever app made it.
 */
final class TimeRules
{
    /** Raise when the timesheet arithmetic changes: Pending timesheets made by an older version are recomputed. */
    public const VERSION = 2;

    /** @var array<string, bool> */
    private array $locks = [];

    /** @var array<string, array<string, array<string, mixed>>> */
    private array $holidays = [];

    /** @var array{early: int, grace: int, clock_out_hours: int, ot_min: int, min_rest: float, rest_day: int, hours_per_day: float}|null */
    private ?array $rules = null;

    public function __construct(private Settings $settings) {}

    /**
     * hr3_rules(): the attendance settings (Payroll -> Contributions and settings), with their defaults.
     *
     * @return array{early: int, grace: int, clock_out_hours: int, ot_min: int, min_rest: float, rest_day: int, hours_per_day: float}
     */
    public function rules(): array
    {
        return $this->rules ??= [
            'early' => (int) $this->settings->get('attendance_early_minutes', 30),
            'grace' => (int) $this->settings->get('attendance_grace_minutes', 5),
            'clock_out_hours' => (int) $this->settings->get('attendance_clock_out_hours', 6),
            'ot_min' => (int) $this->settings->get('overtime_min_minutes', 30),
            'min_rest' => (float) $this->settings->get('min_rest_hours', 8),
            'rest_day' => (int) $this->settings->get('default_rest_day', 7),
            'hours_per_day' => (float) $this->settings->get('hours_per_day', 8),
        ];
    }

    /**
     * hr3_window(): [start, end] timestamps of a shift on a work date; the end moves to the next day for overnight shifts.
     *
     * @return array{0: int, 1: int}
     */
    public static function window(string $workDate, string $start, string $end, bool $overnight = false): array
    {
        $from = (int) strtotime("$workDate $start");
        $to = (int) strtotime("$workDate $end");
        if ($overnight || $to <= $from) {
            $to += 86400;
        }

        return [$from, $to];
    }

    /** hr3_unpaid_break(): a meal break of 60 minutes or more is unpaid; shorter breaks are paid. */
    public static function unpaidBreak(int $breakMinutes): int
    {
        return $breakMinutes >= 60 ? $breakMinutes : 0;
    }

    /**
     * hr3_shift_hours(): paid hours of a full shift (span minus an unpaid meal break).
     *
     * @param  array<string, mixed>  $shift
     */
    public static function shiftHours(array $shift): float
    {
        [$from, $to] = self::window('2000-01-03', (string) $shift['start_time'], (string) $shift['end_time'], ! empty($shift['is_overnight']));

        return round(max(0, ($to - $from) / 60 - self::unpaidBreak((int) ($shift['break_minutes'] ?? 0))) / 60, 2);
    }

    /**
     * hr3_day_result(): one worked day. $shift: work_date, start_time, end_time, break_minutes, is_overnight.
     * $att: clock_in, clock_out (null = still in), break_in, break_out. $rules: grace, ot_min (minutes).
     *
     * @param  array<string, mixed>  $shift
     * @param  array<string, mixed>  $att
     * @param  array<string, int|float>  $rules
     * @return array{complete: bool, late_minutes: int, total_hours: float, regular_hours: float, overtime_hours: float, undertime_hours: float, break_hours: float}
     */
    public static function dayResult(array $shift, array $att, array $rules): array
    {
        [$from, $to] = self::window((string) $shift['work_date'], (string) $shift['start_time'], (string) $shift['end_time'], ! empty($shift['is_overnight']));
        $in = (int) strtotime((string) $att['clock_in']);
        $out = ! empty($att['clock_out']) ? (int) strtotime((string) $att['clock_out']) : null;
        $length = (int) (($to - $from) / 60);

        $late = $in > $from + ((int) $rules['grace']) * 60 ? (int) ceil(($in - $from) / 60) : 0;
        $late = min($late, $length);
        $result = ['complete' => $out !== null, 'late_minutes' => $late, 'total_hours' => 0.0, 'regular_hours' => 0.0,
            'overtime_hours' => 0.0, 'undertime_hours' => 0.0, 'break_hours' => 0.0];
        if ($out === null || $out <= $in) {
            return $result;
        }

        $inside = max(0, min($out, $to) - max($in, $from)) / 60;            // minutes worked inside the shift
        $unpaid = self::unpaidBreak((int) ($shift['break_minutes'] ?? 0));
        $breakTaken = $unpaid > 0 && $inside > 300 ? $unpaid : 0;           // the meal falls inside a stretch over 5 hours
        $overBreak = 0.0;
        if (! empty($att['break_in']) && ! empty($att['break_out'])) {
            $taken = max(0, strtotime((string) $att['break_out']) - strtotime((string) $att['break_in'])) / 60;
            $overBreak = max(0, $taken - (int) ($shift['break_minutes'] ?? 0));
        }
        $leftEarly = $out < $to ? ($to - max($out, $from)) / 60 : 0;
        $overtime = $out > $to + ((int) $rules['ot_min']) * 60 ? ($out - $to) / 60 : 0;
        $regular = max(0, $inside - $breakTaken - $overBreak);

        $result['regular_hours'] = round($regular / 60, 2);
        $result['overtime_hours'] = round($overtime / 60, 2);
        $result['total_hours'] = round(($regular + $overtime) / 60, 2);
        $result['undertime_hours'] = round(($leftEarly + $overBreak) / 60, 2);
        $result['break_hours'] = round($breakTaken / 60, 2);

        return $result;
    }

    /**
     * hr3_half_month(): 15-day pay periods, 1-15 and 16 to the last day of the month.
     *
     * @return array{0: string, 1: string}
     */
    public static function halfMonth(string $date): array
    {
        $ts = (int) strtotime($date);
        $first = date('Y-m-01', $ts);

        return (int) date('j', $ts) <= 15
            ? [$first, date('Y-m-15', $ts)]
            : [date('Y-m-16', $ts), date('Y-m-t', $ts)];
    }

    /**
     * hr3_locked(): the date's HR3 records are final. HR closed its timesheet cut-off, or an approved or released
     * regular payroll covers it.
     */
    public function locked(string $date): bool
    {
        return $this->locks[$date] ??= DB::table('payroll_periods')->where('run_type', 'Regular')
            ->whereIn('status', ['Approved', 'Released'])
            ->where('start_date', '<=', $date)->where('end_date', '>=', $date)->exists()
            || $this->cutoffClosedOn($date);
    }

    /** A cut-off was closed or reopened in this request: look the locks up again. */
    public function forgetLocks(): void
    {
        $this->locks = [];
    }

    /** hr3_cutoff_closed_on(): a closed timesheet cut-off covers the date (false before the cut-off table is installed). */
    public function cutoffClosedOn(string $date): bool
    {
        try {
            return DB::table('timesheet_cutoffs')->where('status', 'Closed')
                ->where('period_start', '<=', $date)->where('period_end', '>=', $date)->exists();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * hr3_holiday(): the active holiday on a date with a pay rule (regular / special), or null. A regular holiday
     * wins over a special one on the same day.
     *
     * @return array<string, mixed>|null
     */
    public function holiday(string $date): ?array
    {
        $year = substr($date, 0, 4);
        if (! isset($this->holidays[$year])) {
            $this->holidays[$year] = [];
            $rows = DB::table('holidays as h')->join('holiday_types as t', 't.holiday_type_id', '=', 'h.holiday_type_id')
                ->where('h.status', 'Active')->whereBetween('h.holiday_date', [$year.'-01-01', $year.'-12-31'])
                ->get(['h.holiday_date', 'h.holiday_name', 't.type_name', 't.pay_rule']);
            foreach ($rows as $row) {
                $row = (array) $row;
                $day = substr((string) $row['holiday_date'], 0, 10);
                $current = $this->holidays[$year][$day] ?? null;
                if ($current === null || ($current['pay_rule'] !== 'regular' && $row['pay_rule'] === 'regular')) {
                    $this->holidays[$year][$day] = $row;
                }
            }
        }
        $row = $this->holidays[$year][$date] ?? null;

        return $row && in_array($row['pay_rule'], ['regular', 'special'], true) ? $row : null;
    }

    /**
     * hr3_schedule_rows(): one employee's schedule rows by date (with the shift), from $from to $to.
     *
     * @return array<string, array<string, mixed>>
     */
    public function scheduleRows(string $employeeId, string $from, string $to): array
    {
        $rows = [];
        foreach (DB::table('employee_schedules as es')->leftJoin('shifts as s', 's.shift_id', '=', 'es.shift_id')
            ->where('es.employee_id', $employeeId)->whereBetween('es.work_date', [$from, $to])
            ->get(['es.schedule_id', 'es.work_date', 'es.status', 'es.shift_id', 'es.rest_day_work', 's.shift_code', 's.name as shift_name',
                's.start_time', 's.end_time', 's.break_minutes', 's.is_overnight']) as $row) {
            $row = (array) $row;
            $rows[substr((string) $row['work_date'], 0, 10)] = $row;
        }

        return $rows;
    }

    /**
     * hr3_day_kind(): 'work' (a shift), 'rest' (a rest day) or 'none' (nothing scheduled yet).
     *
     * @param  array<string, mixed>|null  $row
     */
    public static function dayKind(?array $row): string
    {
        if ($row && $row['status'] === 'scheduled' && ! empty($row['shift_id'])) {
            return 'work';
        }

        return $row && $row['status'] === 'rest_day' ? 'rest' : 'none';
    }

    /**
     * hr3_leave_dates_of(): the dates a leave request counts (saved at filing; older requests: every date from start to end).
     *
     * @param  array<string, mixed>  $leave
     * @return list<string>
     */
    public static function leaveDates(array $leave): array
    {
        $saved = json_decode((string) ($leave['counted_dates'] ?? ''), true);
        if (is_array($saved)) {
            return array_values(array_filter($saved, 'is_string'));
        }
        $dates = [];
        for ($d = (int) strtotime((string) $leave['start_date']); $d <= (int) strtotime((string) $leave['end_date']); $d = (int) strtotime('+1 day', $d)) {
            $dates[] = date('Y-m-d', $d);
        }

        return $dates;
    }
}
