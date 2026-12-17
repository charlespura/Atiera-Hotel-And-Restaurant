<?php

namespace App\Hr3\Shift;

use App\Models\User;
use App\Support\Access;
use App\Support\Db;
use App\Support\Exports\ProtectedExport;
use Carbon\CarbonImmutable;
use Mpdf\Mpdf;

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
    public function __construct(private Access $access, private ProtectedExport $exports) {}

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
    public function sendPdf(array $report): never
    {
        $export = $this->exports->begin('shift_report', 'pdf', 'Shift report');
        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'default_font_size' => 9,
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 12,
            'margin_bottom' => 14,
            'tempDir' => ProtectedExport::pdfTempDirectory(),
        ]);
        $this->exports->protectMpdf($pdf, $export);
        $pdf->WriteHTML($this->pdfHtml($report));
        $this->exports->finishMpdf($pdf, $export, 'ShiftReport_'.CarbonImmutable::today()->format('Ymd').'.pdf', [
            'rows' => count($report['rows']),
            'filters' => $this->filters($report),
        ]);
    }

    /** @param ShiftReport $report */
    public function sendExcel(array $report): never
    {
        $export = $this->exports->begin('shift_report', 'xlsx', 'Shift report');
        $columns = ['Employee', ...array_map(static fn (string $day): string => CarbonImmutable::parse($day)->format('D, M j'), $report['days'])];
        $rows = array_map(static fn (array $row): array => [
            $row['name'],
            ...array_map(static fn (array $cell): string => $cell[1] === '' ? $cell[0] : $cell[0]."\nNote: ".$cell[1], $row['cells']),
        ], $report['rows']);

        $this->exports->table($export, 'Shift report', $columns, $rows, ['filters' => $this->filters($report)]);
    }

    /**
     * @param  ShiftReport  $report
     * @return array<string, string>
     */
    private function filters(array $report): array
    {
        return [
            'Department' => $report['department'],
            'Position' => $report['position'] ?: 'All positions',
            'Week' => $report['days'][0],
        ];
    }

    /** @param ShiftReport $report */
    private function pdfHtml(array $report): string
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $logo = public_path('picture/logo.png');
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
