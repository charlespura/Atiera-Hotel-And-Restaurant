<?php

namespace App\Hr3\Shift;

use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\DB as LaravelDB;
use RuntimeException;

final class ScheduleExportService
{
    public function __construct(
        private Access $access,
        private RosterService $roster,
    ) {}

    /**
     * @param  array{date: string, employee: string, shift: string, status: string, notes: string}  $filters
     * @return list<array{date: string, employee: string, shift: string, time: string, status: string, notes: string}>
     */
    public function rows(User $user, array $filters): array
    {
        $manageScope = $this->scopeRank($this->access->scope($user, 'schedule.manage'));
        $viewScope = $this->scopeRank($this->access->scope($user, 'schedule.view'));
        $permission = $manageScope >= $viewScope ? 'schedule.manage' : 'schedule.view';
        $scope = $this->access->scope($user, $permission);
        $accessData = $this->access->for($user);
        $query = LaravelDB::table('employee_schedules as es')
            ->join('employees as e', 'e.employee_id', '=', 'es.employee_id')
            ->join('shifts as s', 's.shift_id', '=', 'es.shift_id');
        if ($scope === 'department') {
            $query->where(static function ($query) use ($accessData): void {
                $query->where('e.department_id', $accessData['department_id'] ?? '')
                    ->orWhere('e.employee_id', $accessData['employee_id'] ?? '');
            });
        } elseif ($scope === 'own') {
            $query->where('e.employee_id', $accessData['employee_id'] ?? '');
        } elseif ($scope !== 'all') {
            $query->whereRaw('1 = 0');
        }

        if ($filters['date'] !== '') {
            $query->where('es.work_date', $filters['date']);
        }
        if ($filters['employee'] !== '') {
            $query->where(static function ($query) use ($filters): void {
                $query->where('e.first_name', 'like', '%'.$filters['employee'].'%')
                    ->orWhere('e.last_name', 'like', '%'.$filters['employee'].'%');
            });
        }
        if ($filters['shift'] !== '') {
            $query->where(static function ($query) use ($filters): void {
                $query->where('s.shift_code', 'like', '%'.$filters['shift'].'%')
                    ->orWhere('s.name', 'like', '%'.$filters['shift'].'%');
            });
        }
        if ($filters['status'] !== '') {
            $query->where('es.status', 'like', '%'.$filters['status'].'%');
        }
        if ($filters['notes'] !== '') {
            $query->where('es.notes', 'like', '%'.$filters['notes'].'%');
        }

        $databaseRows = $query->orderByDesc('es.work_date')->orderBy('e.first_name')->get([
            'es.work_date',
            'es.status',
            'es.notes',
            'e.employee_id',
            'e.department_id',
            'e.first_name',
            'e.last_name',
            's.shift_code',
            's.name as shift_name',
            's.start_time',
            's.end_time',
        ]);
        $maySeeDrafts = in_array($this->access->scope($user, 'schedule.manage'), ['department', 'all'], true);
        $published = [];
        $rows = [];
        foreach ($databaseRows as $row) {
            $date = (string) $row->work_date;
            $departmentId = (string) ($row->department_id ?? '');
            $monday = RosterService::monday($date);
            $key = $departmentId.'|'.$monday;
            if (! $maySeeDrafts) {
                if (! array_key_exists($key, $published)) {
                    $published[$key] = $this->roster->isPublished($departmentId, $monday);
                }
                if (! $published[$key]) {
                    continue;
                }
            }

            $shift = (string) $row->shift_code.' - '.(string) $row->shift_name;
            $time = substr((string) $row->start_time, 0, 5).' - '.substr((string) $row->end_time, 0, 5);
            $rows[] = [
                'date' => $date,
                'employee' => trim((string) $row->first_name.' '.(string) $row->last_name),
                'shift' => $shift,
                'time' => $time,
                'status' => (string) $row->status,
                'notes' => (string) ($row->notes ?? 'No notes'),
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array{date: string, employee: string, shift: string, time: string, status: string, notes: string}>  $rows
     * @param  array{date: string, employee: string, shift: string, status: string, notes: string}  $filters
     */
    public function sendPdf(array $rows, array $filters): void
    {
        require_once base_path('legacy/app/System/export.php');
        $export = $this->exportContext($this->callLegacyExport('hr_export_begin', ['shift_report', 'pdf', 'Shift and schedule report']));
        $tableRows = array_map(static fn (array $row): array => array_values($row), $rows);
        $this->callLegacyExport('hr_export_table', [
            $export,
            'Employee Shift Schedule',
            ['Date', 'Employee', 'Shift', 'Time', 'Status', 'Notes'],
            $tableRows,
            [
                'filters' => array_filter([
                    'Date' => $filters['date'],
                    'Employee' => $filters['employee'],
                    'Shift' => $filters['shift'],
                    'Status' => $filters['status'],
                    'Notes' => $filters['notes'],
                ], static fn (string $value): bool => $value !== ''),
                'rows_note' => count($rows).' schedule row(s)',
            ],
        ]);
    }

    /**
     * @return array{
     *     id: string,
     *     key: string,
     *     label: string,
     *     format: string,
     *     level: string,
     *     password: ?string,
     *     user_id: string,
     *     by: string,
     *     role: string,
     *     at: string
     * }
     */
    private function exportContext(mixed $context): array
    {
        if (! is_array($context)) {
            throw new RuntimeException('The protected PDF export could not be initialized.');
        }

        $id = $context['id'] ?? null;
        $key = $context['key'] ?? null;
        $label = $context['label'] ?? null;
        $format = $context['format'] ?? null;
        $level = $context['level'] ?? null;
        $userId = $context['user_id'] ?? null;
        $by = $context['by'] ?? null;
        $role = $context['role'] ?? null;
        $at = $context['at'] ?? null;
        $password = $context['password'] ?? null;
        if (
            ! is_string($id) || ! is_string($key) || ! is_string($label) || ! is_string($format)
            || ! is_string($level) || ! is_string($userId) || ! is_string($by) || ! is_string($role)
            || ! is_string($at) || ($password !== null && ! is_string($password))
        ) {
            throw new RuntimeException('The protected PDF export returned invalid metadata.');
        }

        return [
            'id' => $id,
            'key' => $key,
            'label' => $label,
            'format' => $format,
            'level' => $level,
            'password' => $password,
            'user_id' => $userId,
            'by' => $by,
            'role' => $role,
            'at' => $at,
        ];
    }

    /** @param list<mixed> $arguments */
    private function callLegacyExport(string $function, array $arguments): mixed
    {
        if (! is_callable($function)) {
            throw new RuntimeException('The protected PDF export is not available.');
        }

        return call_user_func_array($function, $arguments);
    }

    private function scopeRank(?string $scope): int
    {
        return match ($scope) {
            'own' => 1,
            'department' => 2,
            'all' => 3,
            default => 0,
        };
    }
}
