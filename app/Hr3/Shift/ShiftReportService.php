<?php

namespace App\Hr3\Shift;

use App\Models\User;
use App\Support\Access;
use App\Support\Db;
use Carbon\CarbonImmutable;
use Mpdf\Mpdf;
use RuntimeException;

/**
 * @phpstan-type ShiftReportCell array{0: string, 1: string}
 * @phpstan-type ShiftReportRow array{employee_id: string, name: string, cells: list<ShiftReportCell>}
 * @phpstan-type ShiftReport array{
 *     department: string,
 *     departmentId: string,
 *     position: string,
 *     positionId: string,
 *     days: list<string>,
 *     rows: list<ShiftReportRow>
 * }
 */
final class ShiftReportService
{
    public function __construct(private Access $access) {}

    /** @return ShiftReport */
    public function report(User $user, string $requestedDepartment, string $position, string $monday): array
    {
        $scope = $this->access->scope($user, 'schedule.manage');
        $department = $scope === 'all'
            ? $requestedDepartment
            : ($scope === 'department' ? (string) ($this->access->for($user)['department_id'] ?? '') : '');
        $days = array_map(
            static fn (int $offset): string => CarbonImmutable::parse($monday)->addDays($offset)->toDateString(),
            range(0, 6),
        );
        $departmentName = $scope === 'all' && $department === ''
            ? 'All departments'
            : ($department !== '' ? (string) (Db::val('SELECT name FROM departments WHERE department_id = ?', [$department]) ?? '—') : '—');
        $positionTitle = $position !== ''
            ? (string) (Db::val('SELECT title FROM positions WHERE position_id = ?', [$position]) ?? '')
            : '';

        $employees = [];
        if ($position !== '' && ($scope === 'all' || ($scope === 'department' && $department !== ''))) {
            $where = ['e.position_id = ?'];
            $params = [$position];
            if ($department !== '') {
                $where[] = 'e.department_id = ?';
                $params[] = $department;
            }
            $employees = Db::all(
                'SELECT e.employee_id, CONCAT(e.first_name, \' \', e.last_name) AS name
                   FROM employees e
                  WHERE '.implode(' AND ', $where).'
                  ORDER BY e.first_name, e.last_name',
                $params,
            );
        }

        $ids = array_map('strval', array_column($employees, 'employee_id'));
        $schedules = [];
        if ($ids !== []) {
            foreach (Db::all(
                'SELECT es.employee_id, es.work_date, es.status, es.shift_id, es.notes,
                        s.shift_code, s.start_time, s.end_time
                   FROM employee_schedules es
                   LEFT JOIN shifts s ON s.shift_id = es.shift_id
                  WHERE es.work_date BETWEEN ? AND ?
                    AND es.employee_id IN ('.implode(',', array_fill(0, count($ids), '?')).')',
                [$days[0], $days[6], ...$ids],
            ) as $schedule) {
                $schedules[(string) $schedule['employee_id']][(string) $schedule['work_date']] = $schedule;
            }
        }

        $rows = [];
        foreach ($employees as $employee) {
            $employeeId = (string) $employee['employee_id'];
            $cells = [];
            foreach ($days as $day) {
                $schedule = $schedules[$employeeId][$day] ?? null;
                if ($schedule && $schedule['status'] === 'scheduled' && ! empty($schedule['shift_id'])) {
                    $label = (string) ($schedule['shift_code'] ?? '').' ('.
                        substr((string) ($schedule['start_time'] ?? ''), 0, 5).'–'.
                        substr((string) ($schedule['end_time'] ?? ''), 0, 5).')';
                } elseif ($schedule && $schedule['status'] === 'rest_day') {
                    $label = 'Rest day';
                } else {
                    $label = 'Off';
                }
                $cells[] = [$label, (string) ($schedule['notes'] ?? '')];
            }
            $rows[] = ['employee_id' => $employeeId, 'name' => (string) $employee['name'], 'cells' => $cells];
        }

        return [
            'department' => $departmentName,
            'departmentId' => $department,
            'position' => $positionTitle,
            'positionId' => $position,
            'days' => $days,
            'rows' => $rows,
        ];
    }

    /** @param ShiftReport $report */
    public function sendPdf(array $report): void
    {
        require_once base_path('legacy/app/System/export.php');

        $export = $this->exportContext($this->callLegacyExport('hr_export_begin', ['shift_report', 'pdf', 'Shift report']));
        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'default_font_size' => 9,
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 12,
            'margin_bottom' => 14,
            'tempDir' => $this->pdfTempDirectory(),
        ]);
        $this->callLegacyExport('hr_export_protect_mpdf', [$pdf, $export]);
        $pdf->WriteHTML($this->pdfHtml($report));

        $week = $report['days'][0];
        $this->callLegacyExport('hr_export_finish_mpdf', [
            $pdf,
            $export,
            'ShiftReport_'.CarbonImmutable::today()->format('Ymd').'.pdf',
            [
                'rows' => count($report['rows']),
                'filters' => [
                    'Department' => $report['department'],
                    'Position' => $report['position'] ?: 'All positions',
                    'Week' => $week,
                ],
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

    private function pdfTempDirectory(): string
    {
        $directory = storage_path('framework/cache/mpdf');
        if (! is_dir($directory) && ! mkdir($directory, 0770, true) && ! is_dir($directory)) {
            throw new RuntimeException('The PDF cache directory could not be created.');
        }
        if (! is_writable($directory)) {
            throw new RuntimeException('The PDF cache directory is not writable.');
        }

        return $directory;
    }

    /** @param ShiftReport $report */
    private function pdfHtml(array $report): string
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $logo = base_path('legacy/public/picture/logo.png');
        $html = '<html><head><style>body{font-family: sans-serif}h2,h3,p{text-align:center;margin:4px}table{width:100%;border-collapse:collapse;margin-top:18px}th,td{border:1px solid #777;padding:6px;text-align:center}th{background:#eee}td:first-child,th:first-child{text-align:left}.note{font-size:8pt;color:#555}</style></head><body>';
        if (is_file($logo)) {
            $html .= '<div style="text-align:center"><img src="'.$escape($logo).'" width="100"></div>';
        }
        $html .= '<h2>ATIÉRA Hotel and Restaurant</h2><h3>Shift Report</h3>'.
            '<p>Department: '.$escape((string) $report['department']).'</p>'.
            '<p>Position: '.$escape($report['position'] !== '' ? (string) $report['position'] : '—').'</p>'.
            '<p>Week: '.$escape(CarbonImmutable::parse($report['days'][0])->format('m/d/Y')).' – '.
            $escape(CarbonImmutable::parse($report['days'][6])->format('m/d/Y')).'</p>';
        $html .= '<table><thead><tr><th>Employee</th>';
        foreach ($report['days'] as $day) {
            $date = CarbonImmutable::parse($day);
            $html .= '<th>'.$escape($date->format('D')).'<br>'.$escape($date->format('m/d')).'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($report['rows'] as $row) {
            $html .= '<tr><td>'.$escape((string) $row['name']).'</td>';
            foreach ($row['cells'] as [$label, $note]) {
                $html .= '<td>'.$escape((string) $label).
                    ($note !== '' ? '<br><span class="note">Note: '.$escape((string) $note).'</span>' : '').
                    '</td>';
            }
            $html .= '</tr>';
        }
        if ($report['rows'] === []) {
            $html .= '<tr><td colspan="8" style="text-align:center">No employees found for this position.</td></tr>';
        }
        $html .= '</tbody></table></body></html>';

        return $html;
    }
}
