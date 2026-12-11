<?php

namespace App\Hr3\Shift;

use Illuminate\Support\Facades\DB as LaravelDB;

final class ScheduleListService
{
    /**
     * @return array{total: int, today: int, week: int, rest: int, people: int}
     */
    public function stats(?string $departmentId, string $today, string $weekEnd): array
    {
        $query = LaravelDB::table('employee_schedules as es')
            ->join('employees as e', 'e.employee_id', '=', 'es.employee_id')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COALESCE(SUM(CASE WHEN es.work_date = ? THEN 1 ELSE 0 END), 0) AS today', [$today])
            ->selectRaw('COALESCE(SUM(CASE WHEN es.work_date BETWEEN ? AND ? THEN 1 ELSE 0 END), 0) AS week', [$today, $weekEnd])
            ->selectRaw("COALESCE(SUM(CASE WHEN es.status = 'rest_day' THEN 1 ELSE 0 END), 0) AS rest")
            ->selectRaw('COUNT(DISTINCT es.employee_id) AS people');
        if ($departmentId !== null) {
            $query->where('e.department_id', $departmentId);
        }

        $stats = $query->first();

        return [
            'total' => (int) ($stats->total ?? 0),
            'today' => (int) ($stats->today ?? 0),
            'week' => (int) ($stats->week ?? 0),
            'rest' => (int) ($stats->rest ?? 0),
            'people' => (int) ($stats->people ?? 0),
        ];
    }

    /**
     * @param  array{date: string, employee: string, shift: string, status: string, notes: string}  $filters
     * @return array{
     *     rows: list<array{date: string, employee: string, department: ?string, shiftCode: ?string, shiftName: ?string, startTime: ?string, endTime: ?string, status: string, notes: ?string}>,
     *     pagination: array{currentPage: int, lastPage: int, perPage: int, total: int}
     * }
     */
    public function rows(?string $departmentId, array $filters, int $page, int $perPage): array
    {
        $query = LaravelDB::table('employee_schedules as es')
            ->join('employees as e', 'e.employee_id', '=', 'es.employee_id')
            ->leftJoin('shifts as s', 's.shift_id', '=', 'es.shift_id')
            ->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id');
        if ($departmentId !== null) {
            $query->where('e.department_id', $departmentId);
        }
        if ($filters['date'] !== '') {
            $query->where('es.work_date', $filters['date']);
        }
        if ($filters['employee'] !== '') {
            $query->whereRaw("CONCAT(e.first_name, ' ', e.last_name) LIKE ?", ['%'.$filters['employee'].'%']);
        }
        if ($filters['shift'] !== '') {
            $query->where(static function ($query) use ($filters): void {
                $query->where('s.shift_code', 'like', '%'.$filters['shift'].'%')
                    ->orWhere('s.name', 'like', '%'.$filters['shift'].'%');
            });
        }
        if (in_array($filters['status'], ['scheduled', 'rest_day', 'completed', 'absent'], true)) {
            $query->where('es.status', $filters['status']);
        }
        if ($filters['notes'] !== '') {
            $query->where('es.notes', 'like', '%'.$filters['notes'].'%');
        }

        $total = (int) $query->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);
        $databaseRows = $query
            ->orderByDesc('es.work_date')
            ->orderBy('e.first_name')
            ->orderBy('e.last_name')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get([
                'es.work_date',
                'es.status',
                'es.notes',
                'e.first_name',
                'e.last_name',
                'd.name as department',
                's.shift_code',
                's.name as shift_name',
                's.start_time',
                's.end_time',
            ]);

        $rows = [];
        foreach ($databaseRows as $row) {
            $rows[] = [
                'date' => (string) $row->work_date,
                'employee' => trim((string) $row->first_name.' '.(string) $row->last_name),
                'department' => $row->department !== null ? (string) $row->department : null,
                'shiftCode' => $row->shift_code !== null ? (string) $row->shift_code : null,
                'shiftName' => $row->shift_name !== null ? (string) $row->shift_name : null,
                'startTime' => $row->start_time !== null ? (string) $row->start_time : null,
                'endTime' => $row->end_time !== null ? (string) $row->end_time : null,
                'status' => (string) $row->status,
                'notes' => $row->notes !== null ? (string) $row->notes : null,
            ];
        }

        return [
            'rows' => $rows,
            'pagination' => [
                'currentPage' => $page,
                'lastPage' => $lastPage,
                'perPage' => $perPage,
                'total' => $total,
            ],
        ];
    }
}
