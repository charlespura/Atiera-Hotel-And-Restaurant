<?php
/**
 * HR3 Cut-off review (timesheet.approve, department scope): the semi-monthly pay periods (1–15 and 16 to the end of
 * the month) with their timesheet status. ?period=YYYY-MM-DD (the first day) shows each employee's hours in that
 * period. Approving or rejecting a period decides every Pending timesheet in it that the approver may decide: their
 * department (or all for HR), never their own, never on a date whose payroll is approved (hr3_timesheet_decide()).
 * ?view_pdf / ?download_pdf: the protected PDF of the filtered period totals (app/Support/export.php).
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

$accessScope = hr_view_scope('timesheet.approve'); // 'all', 'department' or 'own'
$userName = $_SESSION['user_name'] ?? 'Guest';
$userId = $_SESSION['user_id'] ?? null;

date_default_timezone_set('Asia/Manila');

require_once APP_ROOT . '/app/Support/hr3/notifications.php'; // HR3 notifications (no database triggers)

// Timesheets come from the shared HR3 rules (app/Support/hr3/time.php); only Pending ones are recalculated.
require_once APP_ROOT . '/app/Support/hr3/time.php';
$timesheetsSince = (string) hr_val('SELECT NOW()'); // database time on the connection that makes the timesheets (hr_db())
try {
    hr3_timesheet_sync($accessScope === 'own' ? ['user_id' => (string) $userId] : []);
} catch (Throwable $error) {
    error_log('Timesheet sync failed: ' . $error->getMessage());
}
hr3_timesheets_waiting($timesheetsSince); // approvers hear about new timesheets, at most once a day per department

// --- FILTERS ---
$filters = [];
$params = [];
$where = "";

// Employee filter
$employeeSearch = $_GET['employee_name'] ?? '';
if ($accessScope === 'own') {
    $filters[] = "t.user_id = ?";
    $params[] = (string) $userId;
} elseif ($employeeSearch) {
    $filters[] = "CONCAT(e.first_name,' ',e.last_name) LIKE ?";
    $params[] = '%' . $employeeSearch . '%';
}

// Department filter
$selectedDept = $_GET['department'] ?? '';
if ($selectedDept) {
    $filters[] = "e.department_id = ?";
    $params[] = (string) $selectedDept;
}

// Position filter
$selectedPos = $_GET['position'] ?? '';
if ($selectedPos) {
    $filters[] = "e.position_id = ?";
    $params[] = (string) $selectedPos;
}

// Status filter
$selectedStatus = $_GET['status'] ?? '';
if ($selectedStatus) {
    $filters[] = "t.status = ?";
    $params[] = (string) $selectedStatus;
}

// Date range filter
$startDate = $_GET['start_date'] ?? '';
$endDate = $_GET['end_date'] ?? '';
if ($startDate && $endDate) {
    $filters[] = "t.period_start BETWEEN ? AND ?";
    array_push($params, (string) $startDate, (string) $endDate);
} elseif ($startDate) {
    $filters[] = "t.period_start >= ?";
    $params[] = (string) $startDate;
} elseif ($endDate) {
    $filters[] = "t.period_start <= ?";
    $params[] = (string) $endDate;
}

if (!empty($filters)) {
    $where = "WHERE " . implode(" AND ", $filters);
}

// Fetch timesheets
$sql = "
SELECT 
    t.user_id,
    CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
    d.name AS department_name,
    p.title AS position_title,
    
    -- Semi-monthly pay periods: 1-15 and 16 to the last day of the month
    IF(DAY(t.period_start) <= 15, DATE_FORMAT(t.period_start, '%Y-%m-01'), DATE_FORMAT(t.period_start, '%Y-%m-16')) AS period_start_15,
    IF(DAY(t.period_start) <= 15, DATE_FORMAT(t.period_start, '%Y-%m-15'), LAST_DAY(t.period_start)) AS period_end_15,
    
    -- Sum the work data
    SUM(t.total_hours) AS total_hours,
    SUM(t.overtime_hours) AS overtime_hours,
    SUM(t.undertime_hours) AS undertime_hours,
    SUM(t.break_hours) AS break_hours,
    
    -- Derive a status (if all approved, approved; if any pending, pending)
    CASE 
        WHEN SUM(CASE WHEN t.status='Rejected' THEN 1 ELSE 0 END) > 0 THEN 'Rejected'
        WHEN SUM(CASE WHEN t.status='Pending' THEN 1 ELSE 0 END) > 0 THEN 'Pending'
        ELSE 'Approved'
    END AS status

FROM timesheet t
INNER JOIN employees e ON t.user_id = e.user_id
LEFT JOIN departments d ON e.department_id = d.department_id
LEFT JOIN positions p ON e.position_id = p.position_id
$where
GROUP BY 
    t.user_id,
    period_start_15,
    period_end_15
ORDER BY 
    period_start_15 DESC
";

$timesheetRows = hr_all($sql, $params);

// Function to generate PDF HTML
function generateTimesheetHTML(array $rows)
{
    $totalWorkedHours = 0; // Initialize cumulative total
    $html = '
    <div style="text-align:center; margin-bottom:20px;">
        <img src="../picture/logo2.png" style="width:100px; height:auto; margin-bottom:10px;">
        <div style="font-size:18px; font-weight:bold;">ATIÉRA Hotel and Restaurant</div>
    </div>
    <h2 style="text-align:center; margin-bottom:15px;">Timesheet Report</h2>
    <table border="1" cellpadding="5" cellspacing="0" width="100%">
        <thead>
            <tr style="background-color:#f2f2f2;">
                <th>Employee</th><th>Department</th><th>Position</th><th>Period</th>
                <th>Total Hours</th><th>Overtime</th><th>Undertime</th><th>Break</th><th>Status</th>
            </tr>
        </thead>
        <tbody>';

    if ($rows) {
        foreach ($rows as $row) {
            $totalHours = floatval($row['total_hours']);
            $totalWorkedHours += $totalHours; // accumulate total

            $hours = floor($totalHours);
            $minutes = round(($totalHours - $hours) * 60);

            $html .= '<tr>
                <td>'.htmlspecialchars($row['employee_name']).'</td>
                <td>'.htmlspecialchars($row['department_name'] ?? 'N/A').'</td>
                <td>'.htmlspecialchars($row['position_title'] ?? 'N/A').'</td>
                <td>'.htmlspecialchars($row['period_start_15'] ?? $row['period_start'] ?? '').' → '.htmlspecialchars($row['period_end_15'] ?? $row['period_end'] ?? '').'</td>
                <td>'.$hours.' hrs '.$minutes.' mins</td>
                <td>'.($row['overtime_hours'] ?? 0).' hrs</td>
                <td>'.($row['undertime_hours'] ?? 0).' hrs</td>
                <td>'.($row['break_hours'] ?? 0).' hrs</td>
                <td>'.htmlspecialchars($row['status']).'</td>
            </tr>';
        }
    } else {
        $html .= '<tr><td colspan="9" style="text-align:center;">No records found</td></tr>';
    }

    $html .= '</tbody></table>';

    // Add cumulative total hours at the bottom
    $totalHrs = floor($totalWorkedHours);
    $totalMins = round(($totalWorkedHours - $totalHrs) * 60);

    $html .= '<p style="text-align:right; font-weight:bold; margin-top:10px;">
                Total Hours Worked: '.$totalHrs.' hrs '.$totalMins.' mins
              </p>';

    return $html;
}

// --- HANDLE PDF VIEW ---
if (isset($_GET['view_pdf'])) {
    $html = generateTimesheetHTML($timesheetRows);
    // Add buttons inside the PDF view (optional)
    $html .= '
    <div style="margin-top:20px; text-align:center;">
        <a href="timesheet15day.php" style="padding:8px 15px; background:#3490dc; color:#fff; text-decoration:none; border-radius:4px;">Back</a>
        <a href="timesheet15day.php?download_pdf=1" style="padding:8px 15px; background:#38c172; color:#fff; text-decoration:none; border-radius:4px;">Download PDF</a>
    </div>';

    $mpdf = new Mpdf(['format' => 'A4','margin_left' => 10,'margin_right' => 10,'margin_top' => 15,'margin_bottom' => 15,'tempDir' => app_mpdf_temp_dir()]);
    require_once APP_ROOT . '/app/Support/export.php'; // one-time password, watermark, export register
    $hrExport = hr_export_begin('timesheet_report', 'pdf', '15-day timesheet report');
    hr_export_protect_mpdf($mpdf, $hrExport);
    $mpdf->WriteHTML($html);
    hr_export_finish_mpdf($mpdf, $hrExport, 'timesheet_report.pdf');
}

// --- HANDLE PDF DOWNLOAD ---
if (isset($_GET['download_pdf'])) {
    $html = generateTimesheetHTML($timesheetRows); // <-- generate HTML again for download

    $mpdf = new Mpdf(['format' => 'A4','margin_left' => 10,'margin_right' => 10,'margin_top' => 15,'margin_bottom' => 15,'tempDir' => app_mpdf_temp_dir()]);
    require_once APP_ROOT . '/app/Support/export.php'; // one-time password, watermark, export register
    $hrExport = hr_export_begin('timesheet_report', 'pdf', '15-day timesheet report');
    hr_export_protect_mpdf($mpdf, $hrExport);
    $mpdf->WriteHTML($html);
    hr_export_finish_mpdf($mpdf, $hrExport, 'timesheet_report.pdf');
}


$canEdit = in_array(hr_scope('timesheet.approve'), ['department', 'all'], true);

// Approve / reject a whole period: every PENDING timesheet of the period that this approver may decide.
if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('timesheet_action'); // Approved or Rejected
    $periodStart = hr_date_in('period_start_15');
    $periodEnd = hr_date_in('period_end_15');
    if (!$canEdit) {
        hr_flash('danger', 'You are not authorized to review timesheets.');
    } elseif (in_array($action, ['Approved', 'Rejected'], true) && $periodStart && $periodEnd) {
        // Their department (or all for HR), not their own, not on a date with an approved payroll (hr3_timesheet_decide()).
        [$scopeSql, $scopeArgs] = hr_scope_filter('timesheet.approve', 'e');
        $ids = array_column(hr_all(
            "SELECT t.timesheet_id FROM timesheet t JOIN employees e ON e.user_id = t.user_id
                                     WHERE t.status = 'Pending' AND t.period_start BETWEEN ? AND ? AND $scopeSql",
            [$periodStart, $periodEnd, ...$scopeArgs]
        ), 'timesheet_id');
        $changing = hr3_timesheets_changing($ids, $action, true);
        $decided = hr3_timesheet_decide($ids, $action);
        hr3_timesheets_decided(array_values(array_intersect($changing, $decided['changed']))); // one message per employee
        app_audit('timesheet.period.' . ['Approved' => 'approve', 'Rejected' => 'reject'][$action], ['description' => $action . " pending timesheets from $periodStart to $periodEnd (" . count($decided['changed']) . ' changed)', 'details' => ['period_start' => $periodStart, 'period_end' => $periodEnd, 'status' => $action, 'changed' => $decided['changed'], 'skipped' => $decided['skipped']]]);

        $skippedCount = count($decided['skipped']);
        hr_flash($decided['changed'] ? 'success' : 'danger', $decided['changed']
            ? count($decided['changed']) . " pending timesheet(s) from $periodStart to $periodEnd set to $action." . ($skippedCount ? " $skippedCount skipped (your own, or the payroll is approved)." : '')
            : 'No pending timesheets you can decide in that period.');
    } else {
        hr_flash('danger', 'Invalid action or missing period range.');
    }
    hr_redirect(hr_self(hr_in('back') === 'detail' && $periodStart ? ['period' => $periodStart] : []));
}

// The pay periods this person sees: their own timesheets, or those of the employees they approve.
[$periodScopeSql, $periodScopeArgs] = $accessScope === 'own' ? ['t.user_id = ?', [(string) $userId]] : hr_scope_filter('timesheet.approve', 'e');
$periods = hr_all("SELECT IF(DAY(t.period_start) <= 15, DATE_FORMAT(t.period_start, '%Y-%m-01'), DATE_FORMAT(t.period_start, '%Y-%m-16')) AS period_start_15,
                          IF(DAY(t.period_start) <= 15, DATE_FORMAT(t.period_start, '%Y-%m-15'), LAST_DAY(t.period_start)) AS period_end_15,
                          GROUP_CONCAT(DISTINCT t.status) AS statuses, COUNT(*) AS timesheets, COUNT(DISTINCT t.user_id) AS people,
                          COALESCE(SUM(t.status = 'Pending'), 0) AS pending, COALESCE(SUM(t.total_hours), 0) AS hours
                     FROM timesheet t JOIN employees e ON e.user_id = t.user_id
                    WHERE $periodScopeSql
                    GROUP BY period_start_15, period_end_15
                    ORDER BY period_start_15 DESC", $periodScopeArgs);
$periodLabel = static function (string $start, string $end): string {
    $s = strtotime($start);
    $e = strtotime($end);
    return date(date('Y', $s) === date('Y', $e) ? 'M j' : 'M j, Y', $s) . ' – ' . date(date('Y-m', $s) === date('Y-m', $e) ? 'j, Y' : 'M j, Y', $e);
};
$periodStatus = static function (string $statuses): string {
    $unique = array_unique(array_map('trim', explode(',', $statuses)));
    return count($unique) === 1 ? (string) reset($unique) : 'Mixed';
};

// One period's employees (?period=): employees see their own row, department approvers their department (and themselves), HR everyone.
$detail = null;
$detailRows = [];
$viewStart = hr_get('period');
if (preg_match('/^\d{4}-\d{2}-(01|16)$/', $viewStart)) {
    $viewEnd = substr($viewStart, -2) === '01' ? substr($viewStart, 0, 8) . '15' : date('Y-m-t', strtotime($viewStart));
    foreach ($periods as $p) {
        if ($p['period_start_15'] === $viewStart) {
            $detail = $p;
        }
    }
    $detail ??= ['period_start_15' => $viewStart, 'period_end_15' => $viewEnd, 'statuses' => '', 'timesheets' => 0, 'people' => 0, 'pending' => 0, 'hours' => 0];
    $employeeScope = $accessScope === 'own' ? ' AND t.user_id = ?' : ($accessScope === 'department' ? ' AND (e.department_id = ? OR t.user_id = ?)' : '');
    $detailParams = $accessScope === 'own' ? [$viewStart, $viewEnd, (string) $userId]
        : ($accessScope === 'department' ? [$viewStart, $viewEnd, (string) ($_SESSION['department_id'] ?? ''), (string) $userId] : [$viewStart, $viewEnd]);
    $detailRows = hr_all("SELECT COALESCE(NULLIF(TRIM(CONCAT_WS(' ', NULLIF(e.first_name, ''), NULLIF(e.last_name, ''))), ''), 'N/A') AS employee_name,
                                 d.name AS department_name, p.title AS position_title,
                                 SUM(t.total_hours) AS total_hours, SUM(t.overtime_hours) AS overtime, SUM(t.undertime_hours) AS undertime,
                                 COUNT(DISTINCT DATE(t.period_start)) AS days_worked,
                                 CASE WHEN SUM(t.status = 'Rejected') > 0 THEN 'Rejected' WHEN SUM(t.status = 'Pending') > 0 THEN 'Pending' ELSE 'Approved' END AS status
                            FROM timesheet t
                            LEFT JOIN employees e ON e.user_id = t.user_id
                            LEFT JOIN departments d ON d.department_id = e.department_id
                            LEFT JOIN positions p ON p.position_id = e.position_id
                           WHERE DATE(t.period_start) BETWEEN ? AND ?$employeeScope
                           GROUP BY t.user_id, e.first_name, e.last_name, d.name, p.title
                           ORDER BY e.last_name ASC", $detailParams);
}

$decideForms = static function (array $p, string $label, string $back) use ($canEdit): string {
    if (!$canEdit || !(int) $p['pending']) {
        return '';
    }
    $out = '';
    foreach (['Approved' => ['Approve', 'ui-action-approve'], 'Rejected' => ['Reject', 'ui-action-reject']] as $action => [$verb, $class]) {
        $out .= '<form method="post" class="hr-inline-form">' . hr_csrf_field()
            . '<input type="hidden" name="period_start_15" value="' . hr_e($p['period_start_15']) . '"><input type="hidden" name="period_end_15" value="' . hr_e($p['period_end_15']) . '">'
            . '<input type="hidden" name="back" value="' . hr_e($back) . '"><button class="ui-action ' . $class . '" type="submit" name="timesheet_action" value="' . $action . '"'
            . ' data-ui-confirm="' . $verb . ' ' . hr_e($label) . '?" data-ui-confirm-message="Every Pending timesheet in this period that you may decide is ' . strtolower($action) . '. Your own and payroll-approved dates are skipped."'
            . ' data-ui-confirm-accept="' . $verb . ' period" data-ui-confirm-tone="' . ($action === 'Approved' ? 'success' : 'danger') . '">' . $verb . '</button></form>';
    }
    return $out;
};
$pendingPeriods = count(array_filter($periods, static fn ($p) => (int) $p['pending'] > 0));
$current = date('j') <= 15 ? date('Y-m-01') : date('Y-m-16');
$currentPeriod = null;
foreach ($periods as $p) {
    if ($p['period_start_15'] === $current) {
        $currentPeriod = $p;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Cut-off review'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Timesheet', 'timesheet'); ?>

<?php if ($detail): $label = $periodLabel($detail['period_start_15'], $detail['period_end_15']); ?>
  <div class="hr-grid hr-grid-4">
    <?= erp_stat('Employees', (string) count($detailRows), $label) ?>
    <?= erp_stat('Timesheets', (string) (int) $detail['timesheets'], 'In this period') ?>
    <?= erp_stat('Pending', (string) (int) $detail['pending'], $canEdit ? 'Waiting for a decision' : 'In review') ?>
    <?= erp_stat('Total hours', number_format((float) $detail['hours'], 1) . 'h', 'All timesheets in the period') ?>
  </div>
  <section class="hr-card">
    <div class="hr-card-title"><?= hr_e($label) ?> <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">All periods</a></small></div>
    <?php if ($canEdit && (int) $detail['pending']): ?><div class="hr-actions" style="margin-bottom:12px"><?= $decideForms($detail, $label, 'detail') ?></div><?php endif; ?>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Department</th><th>Position</th><th class="hr-num">Days worked</th><th class="hr-num">Total hours</th><th class="hr-num">Overtime</th><th class="hr-num">Undertime</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($detailRows as $emp): ?>
      <tr>
        <td data-label="Employee"><strong><?= hr_e($emp['employee_name']) ?></strong></td>
        <td data-label="Department"><?= hr_e($emp['department_name'] ?? 'N/A') ?></td>
        <td data-label="Position"><?= hr_e($emp['position_title'] ?? 'N/A') ?></td>
        <td data-label="Days worked" class="hr-num"><?= (int) $emp['days_worked'] ?> days</td>
        <td data-label="Total hours" class="hr-num"><?= number_format((float) $emp['total_hours'], 2) ?> hrs</td>
        <td data-label="Overtime" class="hr-num"><?= number_format((float) $emp['overtime'], 2) ?> hrs</td>
        <td data-label="Undertime" class="hr-num"><?= number_format((float) $emp['undertime'], 2) ?> hrs</td>
        <td data-label="Status"><?= hr_badge((string) $emp['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$detailRows) {
        echo hr_empty(8, 'No employee records found for this period.');
    } ?>
    </tbody></table></div>
  </section>
<?php else: ?>
  <div class="hr-grid hr-grid-3">
    <?= erp_stat('Pay periods', (string) count($periods), ['all' => 'All departments', 'department' => 'My department', 'own' => 'My timesheets'][$accessScope]) ?>
    <?= erp_stat('With pending timesheets', (string) $pendingPeriods, $canEdit ? 'Waiting for a decision' : 'In review') ?>
    <?= erp_stat('This period', $currentPeriod ? $periodStatus((string) $currentPeriod['statuses']) : '—', $periodLabel($current, date('j') <= 15 ? date('Y-m-15') : date('Y-m-t'))) ?>
  </div>
  <section class="hr-card">
    <div class="hr-card-title">Pay periods <small>Approving or rejecting a period applies to its Pending timesheets. Open a period to review employee hours first.</small></div>
    <div class="ui-table-scroll"><table class="ui-table" data-order='[[0, "desc"]]'><thead><tr><th>Period</th><th class="hr-num">Employees</th><th class="hr-num">Timesheets</th><th class="hr-num">Pending</th><th class="hr-num">Total hours</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($periods as $p): $label = $periodLabel($p['period_start_15'], $p['period_end_15']);
        $status = $periodStatus((string) $p['statuses']); ?>
      <tr>
        <td data-label="Period" data-order="<?= hr_e($p['period_start_15']) ?>"><a class="hr-link" href="<?= hr_e(hr_self(['period' => $p['period_start_15']])) ?>"><strong><?= hr_e($label) ?></strong></a>
          <br><small class="hr-muted"><?= (int) ((strtotime($p['period_end_15']) - strtotime($p['period_start_15'])) / 86400) + 1 ?> calendar days</small></td>
        <td data-label="Employees" class="hr-num"><?= (int) $p['people'] ?></td>
        <td data-label="Timesheets" class="hr-num"><?= (int) $p['timesheets'] ?></td>
        <td data-label="Pending" class="hr-num"><?= (int) $p['pending'] ?></td>
        <td data-label="Total hours" class="hr-num"><?= number_format((float) $p['hours'], 1) ?>h</td>
        <td data-label="Status"><?= $status === 'Mixed' ? '<span class="hr-badge hr-badge-neutral" title="This period contains more than one approval status">Mixed</span>' : hr_badge($status) ?></td>
        <td data-label=""><div class="hr-actions"><a class="ui-action ui-action-view" href="<?= hr_e(hr_self(['period' => $p['period_start_15']])) ?>">View</a><?= $decideForms($p, $label, 'list') ?></div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$periods) {
        echo hr_empty(7, 'No timesheet periods yet. Periods appear here when timesheet records are available.');
    } ?>
    </tbody></table></div>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
