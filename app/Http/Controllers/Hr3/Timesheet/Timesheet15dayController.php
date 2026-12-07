<?php

/**
 * HR3 Cut-off review (/hr3/timesheet/timesheet15day.php through public/router.php, which signs the user in first). The periods, totals and
 * decisions are in app/Hr3/Timesheet/PayPeriodService.php; the page is resources/views/hr3/timesheet/timesheet15day.php.
 * timesheet.approve, department scope: the semi-monthly pay periods (1–15 and 16 to the end of
 * the month) with their timesheet status. ?period=YYYY-MM-DD (the first day) shows each employee's hours in that
 * period. Approving or rejecting a period decides every Pending timesheet in it that the approver may decide: their
 * department (or all for HR), never their own, never on a date whose payroll is approved (hr3_timesheet_decide()).
 * ?view_pdf / ?download_pdf: the protected PDF of the filtered period totals (app/Support/system/export.php).
 */

use Atiera\Hr3\Timesheet\PayPeriodService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/fin/fin.php'; // erp_stat()
require_once APP_ROOT . '/vendor/autoload.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . app_url('/index.php'));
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

$payPeriods = new PayPeriodService();

// The protected PDF of the filtered period totals.
if (isset($_GET['view_pdf']) || isset($_GET['download_pdf'])) {
    $timesheetRows = $payPeriods->totals($accessScope, (string) $userId, [
        'employee_name' => $_GET['employee_name'] ?? '', 'department' => $_GET['department'] ?? '', 'position' => $_GET['position'] ?? '',
        'status' => $_GET['status'] ?? '', 'start_date' => $_GET['start_date'] ?? '', 'end_date' => $_GET['end_date'] ?? '',
    ]);
    $html = PayPeriodService::reportHtml($timesheetRows);
    if (isset($_GET['view_pdf'])) {
        $html .= '
    <div style="margin-top:20px; text-align:center;">
        <a href="timesheet15day.php" style="padding:8px 15px; background:#3490dc; color:#fff; text-decoration:none; border-radius:4px;">Back</a>
        <a href="timesheet15day.php?download_pdf=1" style="padding:8px 15px; background:#38c172; color:#fff; text-decoration:none; border-radius:4px;">Download PDF</a>
    </div>';
    }
    $payPeriods->sendPdf($html);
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
        [$type, $message] = $payPeriods->decidePeriod($action, $periodStart, $periodEnd);
        hr_flash($type, $message);
    } else {
        hr_flash('danger', 'Invalid action or missing period range.');
    }
    hr_redirect(hr_self(hr_in('back') === 'detail' && $periodStart ? ['period' => $periodStart] : []));
}

// The pay periods this person sees: their own timesheets, or those of the employees they approve.
$periods = $payPeriods->periods($accessScope, (string) $userId);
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
    $detailRows = $payPeriods->employeesIn($viewStart, $viewEnd, $accessScope, (string) $userId, (string) ($_SESSION['department_id'] ?? ''));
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

require APP_ROOT . '/resources/views/hr3/timesheet/timesheet15day.php';
