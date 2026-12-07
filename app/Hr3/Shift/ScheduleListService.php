<?php

namespace Atiera\Hr3\Shift;

/**
 * HR3 Department schedule: every employee's shifts, one page at a time (server-side DataTables,
 * app/Support/system/datatables.php). Managers see their own department, HR all departments.
 *
 * Needs app/Support/system/datatables.php.
 */
final class ScheduleListService
{
    private const FROM = 'employee_schedules es JOIN employees e ON es.employee_id = e.employee_id JOIN shifts s ON es.shift_id = s.shift_id
                 LEFT JOIN departments d ON d.department_id = e.department_id';

    /** @var string[] */
    private array $where = ['1 = 1'];
    private array $params = [];

    /** $departmentId limits the list to one department ('' for all). */
    public function __construct(string $departmentId)
    {
        if ($departmentId !== '') {
            $this->where[] = 'e.department_id = ?';
            $this->params[] = $departmentId;
        }
    }

    /** The department of a department-scope manager ('__none__' when none is found: show nothing rather than everyone). */
    public static function managerDepartment(): string
    {
        $deptId = (string) ($_SESSION['department_id'] ?? '');
        if ($deptId === '' && !empty($_SESSION['employee_id'])) {
            $deptId = (string) (hr_all('SELECT department_id FROM employees WHERE employee_id = ?', [(string) $_SESSION['employee_id']])[0]['department_id'] ?? '');
        }
        if ($deptId === '') {
            $deptId = '__none__';
        } // no department found: show nothing rather than everyone
        return $deptId;
    }

    /** Badge text and tone of a schedule status. */
    public static function statusBadge(string $status): array
    {
        return match ($status) {
            'scheduled' => ['Scheduled', 'hr-badge-info'],
            'rest_day'  => ['Rest day', 'hr-badge-neutral'],
            'completed' => ['Completed', 'hr-badge-success'],
            'absent'    => ['Absent', 'hr-badge-danger'],
            default     => [ucwords(str_replace('_', ' ', $status)), 'hr-badge-neutral'],
        };
    }

    /**
     * One page of the schedule table for DataTables, filtered by $filters (date, employee, shift, status, notes: the
     * fields above the table). Each row is the table's cells as HTML.
     */
    public function rows(array $filters, string $today): array
    {
        $where = $this->where;
        $params = $this->params;
        $date = $filters['date'];
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $where[] = 'es.work_date = ?';
            $params[] = $date;
        }
        $like = static fn (string $value): string => '%' . addcslashes(mb_substr($value, 0, 80), '%_\\') . '%';
        if ($filters['employee'] !== '') {
            $where[] = "CONCAT(e.first_name, ' ', e.last_name) LIKE ?";
            $params[] = $like($filters['employee']);
        }
        if ($filters['shift'] !== '') {
            $where[] = '(s.shift_code LIKE ? OR s.name LIKE ?)';
            array_push($params, $like($filters['shift']), $like($filters['shift']));
        }
        if (in_array($filters['status'], ['scheduled', 'rest_day', 'completed', 'absent'], true)) {
            $where[] = 'es.status = ?';
            $params[] = $filters['status'];
        }
        if ($filters['notes'] !== '') {
            $where[] = 'es.notes LIKE ?';
            $params[] = $like($filters['notes']);
        }
        return hr_dt_query(
            'es.work_date, es.status, es.notes, e.first_name, e.last_name, d.name AS department, s.shift_code, s.name AS shift_name, s.start_time, s.end_time',
            self::FROM,
            implode(' AND ', $where),
            $params,
            [
                ['order' => 'es.work_date', 'search' => null],
                ['order' => 'e.first_name, e.last_name', 'search' => "CONCAT(e.first_name, ' ', e.last_name)"],
                ['order' => 's.shift_code', 'search' => 's.shift_code'],
                ['order' => 's.start_time', 'search' => null],
                ['order' => 'es.status', 'search' => null],
                ['order' => 'es.notes', 'search' => 'es.notes'],
            ],
            'es.work_date DESC, e.first_name',
            static function (array $row) use ($today): array {
                [$label, $tone] = self::statusBadge((string) $row['status']);
                $ts = strtotime($row['work_date']);
                return [
                    '<span class="vs-date' . ($row['work_date'] === $today ? ' vs-today-mark' : '') . '"><strong>' . date('M j, Y', $ts) . '</strong><small>' . date('l', $ts) . '</small></span>',
                    htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) . (!empty($row['department']) ? '<span class="vs-sub">' . htmlspecialchars($row['department']) . '</span>' : ''),
                    '<strong>' . htmlspecialchars($row['shift_code']) . '</strong> <span class="vs-sub" style="display:inline">' . htmlspecialchars($row['shift_name']) . '</span>',
                    '<span class="vs-time">' . date('g:i A', strtotime($row['start_time'])) . ' – ' . date('g:i A', strtotime($row['end_time'])) . '</span>',
                    '<span class="hr-badge ' . $tone . '">' . htmlspecialchars($label) . '</span>',
                    '<span class="vs-notes">' . ($row['notes'] !== null && $row['notes'] !== '' ? htmlspecialchars($row['notes']) : '—') . '</span>',
                ];
            }
        );
    }

    /** The tiles, counted by MySQL: all schedules, today, the next 7 days, rest days and people. */
    public function stats(string $today, string $weekEnd): array
    {
        return hr_one("SELECT COUNT(*) AS total, COALESCE(SUM(es.work_date = ?), 0) AS today,
                                    COALESCE(SUM(es.work_date BETWEEN ? AND ?), 0) AS week, COALESCE(SUM(es.status = 'rest_day'), 0) AS rest,
                                    COUNT(DISTINCT es.employee_id) AS people
                               FROM " . self::FROM . ' WHERE ' . implode(' AND ', $this->where), array_merge([$today, $today, $weekEnd], $this->params)) ?: [];
    }
}
