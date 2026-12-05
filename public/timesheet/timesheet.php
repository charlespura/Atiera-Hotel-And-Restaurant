<?php
/**
 * HR3 Timesheets: one timesheet per worked (or leave) day, made from attendance and approved leave by the shared
 * HR3 rules (hr3_timesheet_sync(), app/Support/hr3/time.php). Everyone sees their own; timesheet.approve
 * (department or all) reviews and approves or rejects Pending timesheets, one or many (hr3_timesheet_decide():
 * never your own, only Pending, never on a date whose payroll is approved).
 * Without dates the list shows the last 31 days. ?id= highlights one timesheet (by timesheet or schedule id).
 * ?export=pdf|excel|csv downloads the filtered list through the protected export (app/Support/export.php).
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/fin.php'; // erp_stat()
require_once APP_ROOT . '/config/heartbeat.php';
updateModuleHeartbeat('TimeSheet');

use Mpdf\Mpdf;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/app/Support/hr3/timesheet_export.php'; // generateTimesheetHTML(), generateTimesheetExcel()

if (!isset($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

$accessScope = hr_view_scope('timesheet.approve'); // 'all', 'department' or 'own'
$userName = $_SESSION['user_name'] ?? 'Guest';
$userId = $_SESSION['user_id'] ?? null;
$userDepartmentId = $_SESSION['department_id'] ?? null;
$canEdit = $accessScope !== 'own';

date_default_timezone_set('Asia/Manila');

require_once APP_ROOT . '/app/Support/hr3/notifications.php'; // HR3 notifications (no database triggers)

// Timesheets are made from attendance and approved leave by the shared HR3 rules (app/Support/hr3/time.php):
// late, undertime and overtime against the shift, and only Pending timesheets are ever recalculated.
require_once APP_ROOT . '/app/Support/hr3/time.php';
$timesheetsSince = (string) hr_val('SELECT NOW()'); // database time on the connection that makes the timesheets (hr_db())
try {
    hr3_timesheet_sync($accessScope === 'own' ? ['user_id' => (string) $userId] : []);
} catch (Throwable $error) {
    error_log('Timesheet sync failed: ' . $error->getMessage());
}
hr3_timesheets_waiting($timesheetsSince); // approvers hear about new timesheets, at most once a day per department

// Approve / reject one timesheet or the ticked ones: timesheet.approve for the employee's department, never your own,
// only Pending, never on a date whose payroll is approved (hr3_timesheet_decide()).
if (hr_is_post()) {
    hr_csrf_check();
    $postAction = hr_in('decision');
    $postIds = array_values(array_filter((array) ($_POST['timesheet_ids'] ?? [hr_in('timesheet_id')]), 'is_string'));
    $note = mb_substr(hr_in('review_note'), 0, 255);
    if (!$canEdit) {
        hr_flash('danger', 'You do not approve timesheets.');
    } elseif (!in_array($postAction, ['Approved', 'Rejected'], true)) {
        hr_flash('danger', 'Choose approve or reject.');
    } elseif (!$postIds || $postIds === ['']) {
        hr_flash('danger', 'Tick at least one timesheet.');
    } else {
        $changing = hr3_timesheets_changing($postIds, $postAction, true);
        $timesheetPost = hr3_timesheet_decide($postIds, $postAction, $note);
        hr3_timesheets_decided(array_values(array_intersect($changing, $timesheetPost['changed'])), null, trim($note) ?: null);
        if ($timesheetPost['changed']) {
            app_audit('timesheet.' . (count($postIds) > 1 ? 'bulk' : 'timesheet') . '.' . ['Approved' => 'approve', 'Rejected' => 'reject'][$postAction], [
                'description' => $postAction . ' ' . count($timesheetPost['changed']) . ' timesheet(s)',
                'details' => ['timesheet_ids' => $timesheetPost['changed'], 'skipped' => $timesheetPost['skipped'], 'status' => $postAction],
            ]);
        }
        $skipped = array_count_values($timesheetPost['skipped']);
        $why = implode('; ', array_map(static fn ($reason, $n) => "$n skipped: $reason", array_keys($skipped), $skipped));
        hr_flash($timesheetPost['changed'] ? 'success' : 'danger', ($timesheetPost['changed']
            ? count($timesheetPost['changed']) . ' timesheet(s) ' . strtolower($postAction) . '.'
            : 'Nothing changed.') . ($why !== '' ? ' ' . ucfirst($why) . '.' : ''));
    }
    hr_redirect((string) ($_SERVER['REQUEST_URI'] ?? hr_self()));
}

// --- FILTERS ---
$filters = [];
$params = [];
if ($accessScope === 'own') {
    $filters[] = 't.user_id = ?';             // employees: only their own
    $params[] = (string) $userId;
} elseif ($accessScope === 'department' && $userDepartmentId) {
    $filters[] = 'e.department_id = ?';       // managers: their department
    $params[] = (string) $userDepartmentId;
}
if (!empty($_GET['employee_name'])) {
    $filters[] = "CONCAT(e.first_name,' ',e.last_name) LIKE ?";
    $params[] = '%' . $_GET['employee_name'] . '%';
}
if (!empty($_GET['department'])) {
    $filters[] = 'e.department_id = ?';
    $params[] = (string) $_GET['department'];
}
if (!empty($_GET['position'])) {
    $filters[] = 'e.position_id = ?';
    $params[] = (string) $_GET['position'];
}
if (!empty($_GET['status'])) {
    $filters[] = 't.status = ?';
    $params[] = (string) $_GET['status'];
}
// Without dates the page shows the last 31 days, not every timesheet ever (the page grew to megabytes and slowed
// down every month). Pick older dates in the filter to see them.
if (empty($_GET['start_date']) && empty($_GET['end_date']) && empty($_GET['id'])) {
    $_GET['start_date'] = date('Y-m-d', strtotime('-31 days'));
    $_GET['end_date'] = date('Y-m-d');
}
$validDate = static fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
foreach (['start_date', 'end_date'] as $key) {
    if (!empty($_GET[$key]) && !$validDate($_GET[$key])) {
        unset($_GET[$key]);
    }
}
if (!empty($_GET['start_date']) && empty($_GET['end_date'])) {
    $_GET['end_date'] = date('Y-m-d');
}
if (!empty($_GET['start_date']) && !empty($_GET['end_date'])) {
    $filters[] = 't.period_start BETWEEN ? AND ?';
    array_push($params, $_GET['start_date'], $_GET['end_date']);
}
$requestedId = (string) ($_GET['id'] ?? '');
if ($requestedId !== '') {
    $filters[] = '(t.timesheet_id = ? OR t.schedule_id = ?)';
    array_push($params, $requestedId, $requestedId);
}
$where = $filters ? 'WHERE ' . implode(' AND ', $filters) : '';

$sql = "SELECT t.*, CONCAT(e.first_name, ' ', e.last_name) AS employee_name, d.name AS department_name, p.title AS position_title
          FROM timesheet t
          INNER JOIN employees e ON t.user_id = e.user_id
          LEFT JOIN departments d ON e.department_id = d.department_id
          LEFT JOIN positions p ON e.position_id = p.position_id
          $where
         ORDER BY t.period_start DESC";
$rows = hr_all($sql, $params);
$departments = hr_all('SELECT department_id, name FROM departments');

// Handle PDF/Excel exports
if(isset($_GET['export'])) {
    $exportType = $_GET['export'];
    
    // Re-fetch the data with all filters for export
    $exportSql = "
    SELECT 
        t.*, 
        CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
        d.name AS department_name,
        p.title AS position_title
    FROM timesheet t
    INNER JOIN employees e ON t.user_id = e.user_id
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN positions p ON e.position_id = p.position_id
    $where
    ORDER BY t.period_start DESC
    ";
    
    $exportRows = hr_all($exportSql, $params);
    
    // Collect active filters for display
    $activeFilters = [
        'employee' => $_GET['employee_name'] ?? '',
        'department' => $_GET['department'] ?? '',
        'position' => $_GET['position'] ?? '',
        'status' => $_GET['status'] ?? '',
        'from' => isset($_GET['start_date']) && !empty($_GET['start_date']) ? date('M d, Y', strtotime($_GET['start_date'])) : '',
        'to' => isset($_GET['end_date']) && !empty($_GET['end_date']) ? date('M d, Y', strtotime($_GET['end_date'])) : ''
    ];
    
    // One-time password, watermark and export register (Settings > Export protection).
    require_once APP_ROOT . '/app/Support/export.php';
    $hrExport = hr_export_begin('timesheet_report', $exportType === 'excel' ? 'xlsx' : (string) $exportType, 'Timesheet report');
    $hrMeta = ['rows' => count($exportRows), 'filters' => array_filter($activeFilters)];

    if ($exportType == 'pdf') {
        // Generate PDF
        $html = generateTimesheetHTML($exportRows, $activeFilters, $accessScope, $userName);

        // Generate PDF with LONG BOND PAPER - PORTRAIT settings
        $mpdf = new Mpdf([
            'format' => 'LEGAL',
            'orientation' => 'P',
            'margin_left' => 15,
            'margin_right' => 15,
            'margin_top' => 35,
            'margin_bottom' => 25,
            'margin_header' => 8,
            'margin_footer' => 8,
            'tempDir' => app_mpdf_temp_dir()
        ]);
        hr_export_protect_mpdf($mpdf, $hrExport);

        // Set PDF metadata
        $mpdf->SetTitle('Timesheet Report - ' . date('Y-m-d'));
        $mpdf->SetKeywords('timesheet, attendance, hr, report, legal, portrait');

        $mpdf->WriteHTML($html);
        hr_export_finish_mpdf($mpdf, $hrExport, 'Timesheet_Report_' . date('Y-m-d') . '.pdf', $hrMeta);

    } elseif ($exportType == 'excel') {
        $spreadsheet = generateTimesheetExcel($exportRows, $activeFilters, $userName);
        hr_export_mark_spreadsheet($spreadsheet, $hrExport);
        $tmpXlsx = hr_export_temp_file();
        (new Xlsx($spreadsheet))->save($tmpXlsx);
        hr_export_finish_file($hrExport, $tmpXlsx, 'Timesheet_Report_' . date('Y-m-d') . '.xlsx', $hrMeta);

    } elseif ($exportType == 'csv') {
        $tmpCsv = hr_export_temp_file();
        $output = fopen($tmpCsv, 'w');

        // Add UTF-8 BOM for Excel compatibility
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        fputcsv($output, ['Timesheet report · Confidential · ' . $hrExport['id'] . ' · exported by ' . $hrExport['by'] . ' on ' . $hrExport['at']]);

        // Add headers
        fputcsv($output, ['Employee', 'Department', 'Position', 'Work Date', 'Total Hours', 'Overtime', 'Undertime', 'Break Hours', 'Status', 'Remarks']);

        // Add data
        if ($exportRows) {
            foreach ($exportRows as $row) {
                $totalHours = floatval($row['total_hours']);
                $hours = floor($totalHours);
                $minutes = round(($totalHours - $hours) * 60);
                $totalHoursFormatted = $hours . 'h ' . ($minutes > 0 ? $minutes . 'm' : '0m');

                fputcsv($output, array_map('hr_export_safe_cell', [
                    $row['employee_name'] ?? 'N/A',
                    $row['department_name'] ?? 'N/A',
                    $row['position_title'] ?? 'N/A',
                    date('Y-m-d', strtotime($row['period_start'])),
                    $totalHoursFormatted,
                    number_format($row['overtime_hours'], 2),
                    number_format($row['undertime_hours'], 2),
                    number_format($row['break_hours'], 2),
                    (string) $row['status'],
                    (string) ($row['remarks'] ?? '')
                ]));
            }
        }
        fclose($output);
        hr_export_finish_file($hrExport, $tmpCsv, 'Timesheet_Report_' . date('Y-m-d') . '.csv', $hrMeta);
    }
}

$userDeptId = (string) ($_SESSION['department_id'] ?? '');
$employeeName = (string) ($_GET['employee_name'] ?? '');
$selectedDept = (string) ($_GET['department'] ?? ($accessScope === 'department' ? $userDeptId : ''));
$selectedPos = (string) ($_GET['position'] ?? '');
$selectedStatus = (string) ($_GET['status'] ?? '');
$startDate = (string) ($_GET['start_date'] ?? '');
$endDate = (string) ($_GET['end_date'] ?? '');

// Admin sees every position; a manager only the positions in their department.
$positions = $accessScope === 'all'
    ? hr_all('SELECT position_id, title FROM positions ORDER BY title')
    : hr_all('SELECT DISTINCT p.position_id, p.title FROM positions p JOIN employees e ON e.position_id = p.position_id WHERE e.department_id = ? ORDER BY p.title', [$userDeptId]);
$departmentMap = [];
foreach ($departments as $dept) {
    if ($accessScope !== 'department' || (string) $dept['department_id'] === $userDeptId) {
        $departmentMap[(string) $dept['department_id']] = (string) $dept['name'];
    }
}
$positionMap = array_column($positions, 'title', 'position_id');

// Totals for the cards, from the filtered rows
$totalEntries = count($rows);
$totalHoursSum = array_sum(array_map(static fn ($r) => (float) $r['total_hours'], $rows));
$totalOvertime = array_sum(array_map(static fn ($r) => (float) $r['overtime_hours'], $rows));
$pendingCount = count(array_filter($rows, static fn ($r) => $r['status'] === 'Pending'));
$fmtHours = static function ($value): string {
    $value = (float) $value;
    $h = floor($value);
    $m = round(($value - $h) * 60);
    return $h . 'h ' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) . 'm';
};
$periodNote = $startDate && $endDate ? hr_date($startDate) . ' – ' . hr_date($endDate) : 'Selected timesheet';
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Timesheets'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Timesheet', 'timesheet'); ?>

<div class="hr-grid hr-grid-4">
  <?= erp_stat('Timesheets', (string) $totalEntries, $periodNote) ?>
  <?= erp_stat('Total hours', number_format($totalHoursSum, 1) . 'h', 'Average ' . ($totalEntries ? number_format($totalHoursSum / $totalEntries, 1) : '0') . 'h a day') ?>
  <?= erp_stat('Pending', (string) $pendingCount, $canEdit ? 'Waiting for a decision' : 'In review') ?>
  <?= erp_stat('Overtime', number_format($totalOvertime, 1) . 'h', 'In these timesheets') ?>
</div>

<section class="hr-card">
  <div class="hr-card-title"><?= $accessScope === 'own' ? 'My timesheets' : 'Timesheets' ?>
    <small><?= $accessScope === 'own' ? 'Made from your attendance and approved leave' : 'Review and approve daily timesheets' ?></small></div>

  <form method="get" class="hr-filters">
    <?php if ($canEdit): ?>
      <label class="hr-field"><span>Employee</span><input type="search" name="employee_name" placeholder="Name" value="<?= hr_e($employeeName) ?>"></label>
      <?php if ($accessScope === 'all'): ?>
        <label class="hr-field"><span>Department</span><select name="department"><?= hr_options_map($departmentMap, $selectedDept, true, 'All departments') ?></select></label>
      <?php endif; ?>
      <label class="hr-field"><span>Position</span><select name="position"><?= hr_options_map($positionMap, $selectedPos, true, 'All positions') ?></select></label>
    <?php endif; ?>
    <label class="hr-field"><span>Status</span><select name="status"><?= hr_options_map(['Pending' => 'Pending', 'Approved' => 'Approved', 'Rejected' => 'Rejected'], $selectedStatus, true, 'All') ?></select></label>
    <label class="hr-field"><span>From</span><input type="date" name="start_date" value="<?= hr_e($startDate) ?>"></label>
    <label class="hr-field"><span>To</span><input type="date" name="end_date" value="<?= hr_e($endDate) ?>"></label>
    <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Show</button><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>">Last 31 days</a></div>
  </form>

  <?php if ($canEdit): ?>
    <form method="post" id="bulkDecide" class="hr-actions" style="margin:4px 0 12px"><?= hr_csrf_field() ?>
      <input class="hr-input" name="review_note" maxlength="255" placeholder="Review note for the ticked (optional)" aria-label="Review note" style="flex:1 1 260px;max-width:420px;width:auto">
      <button class="ui-action ui-action-approve" type="submit" name="decision" value="Approved" data-ui-confirm="Approve the ticked timesheets?" data-ui-confirm-message="Only Pending timesheets you may decide are changed; the rest are skipped." data-ui-confirm-accept="Approve" data-ui-confirm-tone="success">Approve ticked</button>
      <button class="ui-action ui-action-reject" type="submit" name="decision" value="Rejected" data-ui-confirm="Reject the ticked timesheets?" data-ui-confirm-message="Only Pending timesheets you may decide are changed; the rest are skipped." data-ui-confirm-accept="Reject">Reject ticked</button>
    </form>
  <?php endif; ?>

  <div class="ui-table-scroll"><table class="ui-table" data-order='[[<?= $canEdit ? 2 : 1 ?>, "desc"]]'><thead><tr>
    <?php if ($canEdit): ?><th></th><?php endif; ?>
    <th>Employee</th><th>Period</th><th class="hr-num">Total hours</th><th class="hr-num">Overtime</th><th class="hr-num">Undertime</th><th class="hr-num">Break</th><th>Status</th><th>Remarks</th><?php if ($canEdit): ?><th></th><?php endif; ?>
  </tr></thead><tbody>
  <?php foreach ($rows as $row):
      $isHighlighted = $requestedId !== '' && ($row['timesheet_id'] === $requestedId || $row['schedule_id'] === $requestedId);
      $pending = $row['status'] === 'Pending';
      $ot = (float) ($row['overtime_hours'] ?? 0);
      $ut = (float) ($row['undertime_hours'] ?? 0); ?>
    <tr<?= $isHighlighted ? ' class="hr-row-highlight"' : '' ?>>
      <?php if ($canEdit): ?><td data-label=""><?php if ($pending): ?><input type="checkbox" name="timesheet_ids[]" form="bulkDecide" value="<?= hr_e($row['timesheet_id']) ?>" aria-label="Tick the timesheet of <?= hr_e($row['employee_name']) ?>"><?php endif; ?></td><?php endif; ?>
      <td data-label="Employee"><strong><?= hr_e($row['employee_name']) ?></strong><br><small class="hr-muted"><?= hr_e($row['department_name'] ?? 'N/A') ?> · <?= hr_e($row['position_title'] ?? 'N/A') ?></small></td>
      <td data-label="Period" style="white-space:nowrap" data-order="<?= hr_e($row['period_start']) ?>"><?= hr_e(hr_date($row['period_start'])) ?><?= $row['period_end'] && $row['period_end'] !== $row['period_start'] ? ' – ' . hr_e(hr_date($row['period_end'])) : '' ?></td>
      <td data-label="Total hours" class="hr-num" data-order="<?= (float) $row['total_hours'] ?>"><strong><?= $fmtHours($row['total_hours']) ?></strong></td>
      <td data-label="Overtime" class="hr-num" data-order="<?= $ot ?>"><?= number_format($ot, 2) ?> h</td>
      <td data-label="Undertime" class="hr-num" data-order="<?= $ut ?>"><?= number_format($ut, 2) ?> h</td>
      <td data-label="Break" class="hr-num"><?= number_format((float) ($row['break_hours'] ?? 0), 2) ?> h</td>
      <td data-label="Status"><?= hr_badge((string) $row['status']) ?></td>
      <td data-label="Remarks"><?= hr_e(($row['remarks'] ?? '') !== '' ? $row['remarks'] : '—') ?></td>
      <?php if ($canEdit): ?>
      <td data-label="">
        <?php if ($pending): ?>
        <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="timesheet_id" value="<?= hr_e($row['timesheet_id']) ?>">
          <button class="ui-action ui-action-approve" type="submit" name="decision" value="Approved" data-ui-confirm="Approve this timesheet?" data-ui-confirm-message="<?= hr_e($row['employee_name']) ?>, <?= hr_e(hr_date($row['period_start'])) ?>: <?= $fmtHours($row['total_hours']) ?>." data-ui-confirm-accept="Approve" data-ui-confirm-tone="success">Approve</button>
          <button class="ui-action ui-action-reject" type="submit" name="decision" value="Rejected" data-ui-confirm="Reject this timesheet?" data-ui-confirm-message="<?= hr_e($row['employee_name']) ?>, <?= hr_e(hr_date($row['period_start'])) ?>: <?= $fmtHours($row['total_hours']) ?>." data-ui-confirm-accept="Reject">Reject</button></form>
        <?php else: ?><span class="hr-muted">—</span><?php endif; ?>
      </td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows) echo hr_empty($canEdit ? 10 : 8, 'No timesheets for these filters.'); ?>
  </tbody></table></div>
  <?php if ($accessScope === 'own'): ?><p class="hr-muted" style="margin:12px 0 0">Total hours worked: <strong><?= $fmtHours($totalHoursSum) ?></strong></p><?php endif; ?>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
