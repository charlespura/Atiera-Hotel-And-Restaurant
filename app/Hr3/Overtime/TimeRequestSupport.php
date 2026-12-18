<?php

namespace App\Hr3\Overtime;

use App\Models\User;
use App\Support\Access;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class TimeRequestSupport
{
    public const MAX_DAYS_BACK = 7;

    public const MAX_DAYS_AHEAD = 60;

    public function __construct(private Access $access) {}

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null */
    public function interval(string $date, string $from, string $to): ?array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
            || ! preg_match('/^\d{2}:\d{2}$/', $from)
            || ! preg_match('/^\d{2}:\d{2}$/', $to)) {
            return null;
        }

        $start = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$from), null, false);
        $end = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$to), null, false);
        if (! $start || ! $end) {
            return null;
        }
        if ($end->lessThanOrEqualTo($start)) {
            $end = $end->addDay();
        }

        return [$start, $end];
    }

    public function locked(string $date): bool
    {
        return DB::table('payroll_periods')->where('run_type', 'Regular')->whereIn('status', ['Approved', 'Released'])
            ->where('start_date', '<=', $date)->where('end_date', '>=', $date)->exists()
            || DB::table('timesheet_cutoffs')->where('status', 'Closed')
                ->where('period_start', '<=', $date)->where('period_end', '>=', $date)->exists();
    }

    public function applyEmployeeScope(Builder $query, User $actor, string $permission): void
    {
        $access = $this->access->for($actor);
        $employeeId = (string) ($access['employee_id'] ?? '');

        match ($this->access->scope($actor, $permission)) {
            'all' => null,
            'department' => $query->where(fn (Builder $scope): Builder => $scope
                ->where('e.department_id', (string) ($access['department_id'] ?? ''))
                ->orWhere('e.employee_id', $employeeId)),
            'own' => $query->where('e.employee_id', $employeeId),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function hours(float $hours): string
    {
        return rtrim(rtrim(number_format($hours, 2), '0'), '.').' h';
    }

    /** @param array{work_date: string, start_at: string, end_at: string} $row */
    public function span(array $row): string
    {
        $start = CarbonImmutable::parse($row['start_at']);
        $end = CarbonImmutable::parse($row['end_at']);
        $nextDay = $end->toDateString() !== $row['work_date'];

        return $start->format('g:i A').' – '.$end->format('g:i A').($nextDay ? ' '.__('(next day)') : '');
    }

    public function clockedOvertime(?string $userId, string $date): ?float
    {
        if (! $userId) {
            return null;
        }
        $hours = DB::table('timesheet')->where('user_id', $userId)->where('period_start', $date)
            ->whereNull('leave_request_id')->value('overtime_hours');

        return $hours === null ? null : (float) $hours;
    }

    /**
     * @return array{
     *   shift: array{code: string, start: string, end: string}|null,
     *   clock: array{first_in: ?string, last_out: ?string, worked: ?float}|null,
     *   future: bool
     * }
     */
    public function dayContext(string $employeeId, ?string $userId, string $date): array
    {
        $shift = DB::table('employee_schedules as es')->join('shifts as s', 's.shift_id', '=', 'es.shift_id')
            ->where('es.employee_id', $employeeId)->where('es.work_date', $date)
            ->first(['s.shift_code', 's.start_time', 's.end_time']);
        $clock = $userId
            ? DB::table('attendance')->where('user_id', $userId)->whereDate('clock_in', $date)
                ->selectRaw('MIN(clock_in) AS first_in, MAX(clock_out) AS last_out, SUM(hours_worked) AS worked')->first()
            : null;

        return [
            'shift' => $shift ? [
                'code' => (string) $shift->shift_code,
                'start' => (string) $shift->start_time,
                'end' => (string) $shift->end_time,
            ] : null,
            'clock' => $clock && $clock->first_in ? [
                'first_in' => (string) $clock->first_in,
                'last_out' => $clock->last_out === null ? null : (string) $clock->last_out,
                'worked' => $clock->worked === null ? null : (float) $clock->worked,
            ] : null,
            'future' => $date > now()->toDateString(),
        ];
    }
}
