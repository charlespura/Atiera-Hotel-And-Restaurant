<?php
/**
 * HR3 Timesheet report (timesheet.view, department scope): one employee's timesheets for a date range, with the
 * totals. Managers pick from their department, HR from everyone. ?download_pdf=1 downloads the protected PDF
 * (app/Support/export.php).
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/fin.php'; // erp_stat()

use Mpdf\Mpdf;

require_once APP_ROOT . '/vendor/autoload.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

$userId = $_SESSION['user_id'] ?? null;
$accessScope = hr_view_scope('timesheet.approve'); // 'all', 'department' or 'own'
$userDeptId = $accessScope === 'department' ? hr_val('SELECT department_id FROM employees WHERE user_id = ? LIMIT 1', [(string) $userId]) : null;

date_default_timezone_set('Asia/Manila');

// The employees this person reports on.
$employeeList = [];
if ($accessScope === 'all') {
    $employeeList = hr_all("SELECT user_id, CONCAT(first_name,' ',last_name) AS full_name FROM employees ORDER BY first_name");
} elseif ($accessScope === 'department' && $userDeptId) {
    $employeeList = hr_all("SELECT user_id, CONCAT(first_name,' ',last_name) AS full_name FROM employees WHERE department_id = ? ORDER BY first_name", [(string) $userDeptId]);
}

$selectedUserId = (string) ($_GET['employee_id'] ?? '');
$startDate = (string) ($_GET['start_date'] ?? '');
$endDate = (string) ($_GET['end_date'] ?? '');
$where = [];
$params = [];
if ($accessScope === 'department' && $userDeptId) {
    $where[] = 'e.department_id = ?';
    $params[] = (string) $userDeptId;
} elseif ($accessScope === 'own') {
    $where[] = 't.user_id = ?'; // no employees to report on: never someone else's timesheets
    $params[] = (string) $userId;
}
if ($selectedUserId !== '') {
    $where[] = 't.user_id = ?';
    $params[] = $selectedUserId;
}
if ($startDate && $endDate) {
    $where[] = 't.period_start BETWEEN ? AND ?';
    array_push($params, $startDate, $endDate);
} elseif ($startDate) {
    $where[] = 't.period_start >= ?';
    $params[] = $startDate;
} elseif ($endDate) {
    $where[] = 't.period_start <= ?';
    $params[] = $endDate;
}
$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$rows = hr_all("SELECT t.*, CONCAT(e.first_name,' ',e.last_name) AS employee_name
                  FROM timesheet t INNER JOIN employees e ON t.user_id = e.user_id
                  $whereSQL
                 ORDER BY t.period_start DESC", $params);
$totalHours = array_sum(array_map(static fn ($r) => (float) $r['total_hours'], $rows));

// Generate PDF HTML
function generateReportHTML($rows, $employeeName, $startDate, $endDate, $totalHours)
{
    $html = '<!DOCTYPE html>
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; }
            .header { text-align: center; margin-bottom: 30px; }
            .header img { width: 100px; height: auto; margin-bottom: 10px; }
            .hotel-name { font-size: 20px; font-weight: bold; color: #333; margin-bottom: 5px; }
            .report-title { font-size: 24px; font-weight: bold; color: #2563eb; margin-bottom: 20px; text-align: center; }
            .info-section { background: #f3f4f6; padding: 15px; border-radius: 8px; margin-bottom: 25px; }
            .info-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; }
            .info-item { font-size: 14px; }
            .info-item strong { color: #374151; }
            table { width: 100%; border-collapse: collapse; margin: 20px 0; }
            th { background-color: #2563eb; color: white; padding: 12px; font-size: 14px; }
            td { padding: 10px; border: 1px solid #e5e7eb; font-size: 13px; }
            tr:nth-child(even) { background-color: #f9fafb; }
            .total-section { text-align: right; font-size: 16px; font-weight: bold; margin-top: 20px; padding: 15px; background: #f3f4f6; border-radius: 8px; }
        </style>
    </head>
    <body>';

    $html .= '<div class="header">
        <img src="../picture/logo2.png">
        <div class="hotel-name">ATIÉRA Hotel and Restaurant</div>
    </div>';

    $html .= '<div class="report-title">Timesheet Report</div>';

    $html .= '<div class="info-section">
        <div class="info-grid">
            <div class="info-item"><strong>Employee:</strong> ' . htmlspecialchars($employeeName) . '</div>
            <div class="info-item"><strong>Period:</strong> ' . htmlspecialchars($startDate) . ' → ' . htmlspecialchars($endDate) . '</div>
        </div>
    </div>';

    $html .= '<table>
        <thead>
            <tr>
                <th>Period</th>
                <th>Total Hours</th>
                <th>Overtime</th>
                <th>Undertime</th>
                <th>Break</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>';

    if ($rows) {
        foreach ($rows as $row) {
            $hours = floor($row['total_hours']);
            $minutes = round(($row['total_hours'] - $hours) * 60);
            $html .= '<tr>
                <td>' . htmlspecialchars($row['period_start']) . ' → ' . htmlspecialchars($row['period_end']) . '</td>
                <td>' . $hours . ' hrs ' . $minutes . ' mins</td>
                <td>' . number_format($row['overtime_hours'] ?? 0, 1) . ' hrs</td>
                <td>' . number_format($row['undertime_hours'] ?? 0, 1) . ' hrs</td>
                <td>' . number_format($row['break_hours'] ?? 0, 1) . ' hrs</td>
                <td>' . htmlspecialchars($row['status']) . '</td>
            </tr>';
        }
    } else {
        $html .= '<tr><td colspan="6" style="text-align:center; padding: 20px;">No records found</td></tr>';
    }

    $html .= '</tbody></table>';

    $totalHoursInt = floor($totalHours);
    $totalMinutes = round(($totalHours - $totalHoursInt) * 60);
    $html .= '<div class="total-section">Total Hours Worked: ' . $totalHoursInt . ' hrs ' . $totalMinutes . ' mins</div>';

    $html .= '</body></html>';
    return $html;
}

if (isset($_GET['download_pdf']) && $selectedUserId) {
    $employeeName = '';
    foreach ($employeeList as $emp) {
        if ($emp['user_id'] == $selectedUserId) {
            $employeeName = $emp['full_name'];
            break;
        }
    }

    $html = generateReportHTML($rows, $employeeName, $startDate, $endDate, $totalHours);

    $mpdf = new Mpdf([
        'format' => 'A4',
        'margin_left' => 15,
        'margin_right' => 15,
        'margin_top' => 20,
        'margin_bottom' => 20,
        'tempDir' => app_mpdf_temp_dir()
    ]);

    // One-time password, watermark and export register (Settings > Export protection).
    require_once APP_ROOT . '/app/Support/export.php';
    $hrExport = hr_export_begin('timesheet_report', 'pdf', 'Timesheet report');
    hr_export_protect_mpdf($mpdf, $hrExport);

    $employeeFileName = preg_replace("/[^a-zA-Z0-9_-]/", "_", $employeeName);
    $filename = "Timesheet_Report_{$employeeFileName}_" . date("Y-m-d") . ".pdf";

    $mpdf->WriteHTML($html);
    hr_export_finish_mpdf($mpdf, $hrExport, $filename, ['rows' => count($rows), 'filters' => ['Employee' => $employeeName, 'From' => $startDate, 'To' => $endDate]]);
}

$selectedName = '';
foreach ($employeeList as $emp) {
    if ($emp['user_id'] === $selectedUserId) {
        $selectedName = $emp['full_name'];
        break;
    }
}
if ($selectedName === '' && $rows) {
    $selectedName = (string) ($rows[0]['employee_name'] ?? '');
}
$sumOt = array_sum(array_map(static fn ($r) => (float) ($r['overtime_hours'] ?? 0), $rows));
$sumUt = array_sum(array_map(static fn ($r) => (float) ($r['undertime_hours'] ?? 0), $rows));
$approvedCount = count(array_filter($rows, static fn ($r) => $r['status'] === 'Approved'));
$fmtHours = static function ($value): string {
    $value = (float) $value;
    $h = floor($value);
    $m = round(($value - $h) * 60);
    return $h . 'h ' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) . 'm';
};
$employeeMap = [];
foreach ($employeeList as $emp) {
    if (!empty($emp['user_id'])) { // no login account, so no timesheets
        $employeeMap[(string) $emp['user_id']] = (string) $emp['full_name'];
    }
}
$rangeNote = $startDate || $endDate ? ($startDate ? hr_date($startDate) : 'Start') . ' – ' . ($endDate ? hr_date($endDate) : 'today') : 'All dates';
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Timesheet report'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Timesheet', 'timesheet'); ?>

<?php if ($selectedUserId !== ''): ?>
<div class="hr-grid hr-grid-4">
  <?= erp_stat('Total hours', $fmtHours($totalHours), count($rows) . ' timesheet(s)') ?>
  <?= erp_stat('Overtime', number_format($sumOt, 1) . 'h', $rangeNote) ?>
  <?= erp_stat('Undertime', number_format($sumUt, 1) . 'h', $rangeNote) ?>
  <?= erp_stat('Approved', $approvedCount . ' / ' . count($rows), 'Timesheets approved') ?>
</div>
<?php endif; ?>

<section class="hr-card">
  <div class="hr-card-title"><?= $selectedUserId !== '' ? hr_e($selectedName ?: 'Timesheet records') : 'Timesheet report' ?>
    <small><?= $selectedUserId !== '' ? hr_e($rangeNote) : 'Pick an employee and a date range' ?></small></div>
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_options_map($employeeMap, $selectedUserId, true, 'Select employee…') ?></select></label>
    <label class="hr-field"><span>From</span><input type="date" name="start_date" value="<?= hr_e($startDate) ?>"></label>
    <label class="hr-field"><span>To</span><input type="date" name="end_date" value="<?= hr_e($endDate) ?>"></label>
    <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Show report</button></div>
  </form>

  <?php if ($selectedUserId !== ''): ?>
    <div class="ui-table-scroll"><table class="ui-table" data-order='[[0, "desc"]]'><thead><tr><th>Period</th><th class="hr-num">Total hours</th><th class="hr-num">Overtime</th><th class="hr-num">Undertime</th><th class="hr-num">Break</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($rows as $row): $ot = (float) ($row['overtime_hours'] ?? 0);
        $ut = (float) ($row['undertime_hours'] ?? 0); ?>
      <tr>
        <td data-label="Period" data-order="<?= hr_e($row['period_start']) ?>" style="white-space:nowrap"><?= hr_e(hr_date($row['period_start'])) ?><?= $row['period_end'] && $row['period_end'] !== $row['period_start'] ? ' – ' . hr_e(hr_date($row['period_end'])) : '' ?></td>
        <td data-label="Total hours" class="hr-num" data-order="<?= (float) $row['total_hours'] ?>"><strong><?= $fmtHours($row['total_hours']) ?></strong></td>
        <td data-label="Overtime" class="hr-num" data-order="<?= $ot ?>"><?= number_format($ot, 2) ?> h</td>
        <td data-label="Undertime" class="hr-num" data-order="<?= $ut ?>"><?= number_format($ut, 2) ?> h</td>
        <td data-label="Break" class="hr-num"><?= number_format((float) ($row['break_hours'] ?? 0), 2) ?> h</td>
        <td data-label="Status"><?= hr_badge((string) $row['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows) {
        echo hr_empty(6, 'No timesheets found for this employee and dates.');
    } ?>
    </tbody></table></div>
    <?php if ($rows): ?><p class="hr-muted" style="margin:12px 0 0">Total hours worked: <strong><?= $fmtHours($totalHours) ?></strong></p><?php endif; ?>
  <?php else: ?>
    <div class="hr-empty">No employee selected. Choose an employee and a date range above, then select Show report.</div>
  <?php endif; ?>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
