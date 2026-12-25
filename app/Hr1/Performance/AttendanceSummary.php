<?php

namespace App\Hr1\Performance;

use Illuminate\Support\Facades\DB;

final class AttendanceSummary
{
    /**
     * HR3 attendance facts used in appraisal and probation reviews.
     *
     * @param array<mixed> $employee
     * @return array<string, mixed>
     */
    public static function since(array $employee, string $from): array
    {
        $to = now()->toDateString();
        $userId = (string) ($employee['user_id'] ?? '');
        $employeeId = (string) $employee['employee_id'];

        return [
            'from' => $from,
            'to' => $to,
            'scheduled_days' => (int) DB::table('employee_schedules')
                ->where('employee_id', $employeeId)->whereBetween('work_date', [$from, $to])->count(),
            'days_present' => (int) DB::table('attendance')->where('user_id', $userId)
                ->whereBetween('clock_in', [$from.' 00:00:00', $to.' 23:59:59'])
                ->selectRaw('COUNT(DISTINCT DATE(clock_in)) AS total')->value('total'),
            'late_minutes' => (int) DB::table('timesheet')->where('user_id', $userId)
                ->where('period_start', '>=', $from)->sum('late_minutes'),
            'undertime_hours' => (float) DB::table('timesheet')->where('user_id', $userId)
                ->where('period_start', '>=', $from)->sum('undertime_hours'),
            'anomalies' => (int) DB::table('attendance_exceptions')->where('employee_id', $employeeId)
                ->where('work_date', '>=', $from)->where('severity', '<>', 'info')->where('status', '<>', 'Dismissed')
                ->where(static fn ($query) => $query->whereNull('resolution')->orWhereNotIn('resolution', ['fixed', 'corrected']))
                ->count(),
            'absences' => (int) DB::table('absences')->where('employee_id', $employeeId)->where('absence_date', '>=', $from)->count(),
            'leave_days' => (float) DB::table('leave_requests')->where('employee_id', $employeeId)
                ->where('status', 'Approved')->where('start_date', '>=', $from)->sum('total_days'),
        ];
    }
}
