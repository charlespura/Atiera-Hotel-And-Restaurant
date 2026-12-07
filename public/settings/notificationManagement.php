<?php
/**
 * Settings → Notification Management (administrators): every notification, with its alerts switch.
 * "Alerts" are the email, Discord and browser pop-up messages; the bell inside ATIERA always shows a notification.
 *   - One notification: turn its alerts off or on (only that notification).
 *   - A department (notification_department_status): turning it off also turns off that department's existing
 *     notifications. New ones use the same switch through the shared PHP writer (app/Support/notification_writer.php).
 *     Each person can also choose Bell / Email / Discord per department (Settings → Notification Preferences).
 * Rows show what people need (type, who it is about, who received it) instead of table names and IDs.
 * Filters run in SQL; names are looked up once per table, not once per row.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php'; // form token and flash messages
require_once APP_ROOT . '/app/Support/notification_preferences.php'; // departments and their alert switches
require_once APP_ROOT . '/app/Support/datatables.php'; // the notifications table loads one page at a time

// The shared database connection (app/Support/db.php); $Main and $empConn are the same connection.
$Main = hr_db();
$empConn = $Main;

if (!hr_scope_at_least('user.manage', 'all')) {
    hr_forbidden('Only administrators can manage notification alerts.');
}

const NOTIFICATION_TYPES = [
    'employee_schedules' => 'Schedule', 'employee_shift_requests' => 'Shift request', 'leave_requests' => 'Leave request',
    'employee_leave_balance' => 'Leave balance', 'timesheet' => 'Timesheet', 'attendance_anomalies' => 'Attendance issue',
    'attendance_exceptions' => 'Attendance exception', 'attendance_corrections' => 'Attendance correction', 'timesheet_cutoffs' => 'Timesheet cut-off',
    'claims' => 'Claim', 'overtime_requests' => 'Overtime', 'ob_requests' => 'Official business', 'employees' => 'Employee record',
    'rest_table_bookings' => 'Table booking', 'hotel_reservations' => 'Room reservation', 'hotel_hk_tasks' => 'Housekeeping task',
    'hotel_feedback' => 'Guest feedback', 'facility_reservations' => 'Facility booking', 'purchase_requests' => 'Purchase request',
    'purchase_orders' => 'Purchase order', 'stock_requests' => 'Stock request', 'maintenance_orders' => 'Maintenance',
    'assets' => 'Asset', 'receiving_reports' => 'Delivery received', 'fin_vouchers' => 'Payment voucher',
    'fin_journal' => 'Journal entry', 'rest_orders' => 'Restaurant order', 'rest_qr_orders' => 'QR order', 'rest_events' => 'Banquet inquiry', 'suppliers' => 'Supplier accreditation', 'applicant_documents' => 'Applicant document', 'fleet_trips' => 'Trip', 'account_security' => 'Sign-in security', 'security_alerts' => 'Security alert', 'test' => 'Test',
    // HR1, HR2, HR4 and ADM
    'document_requests' => 'Document request', 'announcements' => 'Announcement', 'visitors' => 'Visitor',
    'applications' => 'Job application', 'interviews' => 'Interview', 'job_offers' => 'Job offer', 'job_requisitions' => 'Job requisition',
    'probation_reviews' => 'Probation review', 'appraisals' => 'Appraisal', 'my_appraisal' => 'My appraisal', 'recognitions' => 'Recognition',
    'courses' => 'Course', 'training_sessions' => 'Training session', 'ess_change_requests' => 'Profile change request',
    'employee_job_history' => 'Job change', 'payroll_periods' => 'Payroll', 'payslips' => 'Payslip', 'employee_bank_changes' => 'Bank account change', 'employee_loans' => 'Loan or cash advance', 'approval_escalations' => 'Approval waiting too long', 'approval_delegations' => 'Backup approver',
    'compensation_adjustments' => 'Pay adjustment', 'benefit_enrollments' => 'Benefit enrollment', 'diag_requests' => 'Diagnostic check-up', 'separations' => 'Separation',
    'onboarding_tasks' => 'Onboarding task', 'competency_assessments' => 'Competency rating', 'succession_plans' => 'Succession plan',
];
// Notification source => [table in the main database, its id column]: which employee the notification is about.
const NOTIFICATION_EMPLOYEE_SOURCES = [
    'employee_schedules' => ['employee_schedules', 'schedule_id'], 'leave_requests' => ['leave_requests', 'leave_request_id'],
    'employee_shift_requests' => ['employee_shift_requests', 'request_id'], 'employee_leave_balance' => ['employee_leave_balance', 'id'],
    'claims' => ['claims', 'claim_id'], 'attendance_anomalies' => ['attendance_anomalies', 'id'],
];

function notification_type_label(string $source): string
{
    return NOTIFICATION_TYPES[$source] ?? ucfirst(str_replace('_', ' ', $source));
}

/** Rows of "SELECT … WHERE column IN (…)" for a list of ids (none when the list is empty). */
function notification_lookup(mysqli $db, string $sql, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('strval', $ids), 'strlen')));
    if (!$ids) {
        return [];
    }
    $stmt = $db->prepare(sprintf($sql, implode(',', array_fill(0, count($ids), '?'))));
    $stmt->bind_param(str_repeat('s', count($ids)), ...$ids);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

$filterKeys = ['type', 'department', 'alerts', 'read', 'days'];
$departments = hr_notification_departments();
$filters = array_intersect_key(array_map(static fn ($v) => is_string($v) ? trim($v) : '', $_GET), array_flip($filterKeys));
$back = hr_self(array_filter($filters, 'strlen'));

/* ---------- Alerts switches ---------- */
if (hr_is_post()) {
    hr_csrf_check();
    $on = hr_in('alerts') === 'on' ? 1 : 0;
    $department = hr_in('department');
    $notificationId = filter_var(hr_in('notification_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (isset($departments[$department])) {
        $adminId = (string) ($_SESSION['user_id'] ?? '');
        $stmt = $Main->prepare('INSERT INTO notification_department_status (department, is_enabled, updated_by) VALUES (?, ?, ?)
                                ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled), updated_by = VALUES(updated_by)');
        $stmt->bind_param('sis', $department, $on, $adminId);
        $stmt->execute();
        [$departmentSql, $departmentParams] = hr_notification_departments_sql([$department]);
        $stmt = $Main->prepare("UPDATE notifications SET is_enabled = ? WHERE $departmentSql");
        $stmt->bind_param('i' . str_repeat('s', count($departmentParams)), $on, ...$departmentParams);
        $stmt->execute();
        hr_flash('success', 'Alerts for ' . $departments[$department] . ' are now ' . ($on ? 'on' : 'off') . '.');
    } elseif ($notificationId) {
        $stmt = $Main->prepare('UPDATE notifications SET is_enabled = ? WHERE notification_id = ?');
        $stmt->bind_param('ii', $on, $notificationId);
        $stmt->execute();
        hr_flash('success', $on ? 'Alerts are on for that notification.' : 'Alerts are off for that notification. It still shows in the bell.');
    }
    hr_redirect($back);
}

/* ---------- Department switches and filters ---------- */
$departmentOn = app_notification_department_alerts($Main);
$typeCounts = $Main->query('SELECT source_table, COUNT(*) AS n FROM notifications GROUP BY source_table')->fetch_all(MYSQLI_ASSOC);
usort($typeCounts, static fn ($a, $b) => strcmp(notification_type_label($a['source_table']), notification_type_label($b['source_table'])));

$where = [];
$types = '';
$params = [];
if (in_array($filters['type'] ?? '', array_column($typeCounts, 'source_table'), true)) {
    $where[] = 'source_table = ?';
    $types .= 's';
    $params[] = $filters['type'];
}
if (isset($departments[$filters['department'] ?? ''])) {
    [$departmentSql, $departmentParams] = hr_notification_departments_sql([$filters['department']]);
    $where[] = $departmentSql;
    $types .= str_repeat('s', count($departmentParams));
    array_push($params, ...$departmentParams);
}
if (in_array($filters['alerts'] ?? '', ['on', 'off'], true)) {
    $where[] = 'is_enabled = ' . ($filters['alerts'] === 'on' ? 1 : 0);
}
if (in_array($filters['read'] ?? '', ['read', 'unread'], true)) {
    $where[] = 'is_read = ' . ($filters['read'] === 'read' ? 1 : 0);
}
if (in_array($filters['days'] ?? '', ['7', '30', '90'], true)) {
    $where[] = 'created_at >= NOW() - INTERVAL ' . (int) $filters['days'] . ' DAY';
}
$e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

/* ---------- Rows for the table: server-side DataTables (app/Support/datatables.php), one page at a time ---------- */
if (hr_dt_requested()) {
    $about = $sentTo = null;
    /* Who each notification on this page is about, and who received it (one query per table, for this page only). */
    $prepare = static function (array $notifications) use ($Main, $empConn, &$about, &$sentTo): void {
        $employeeOf = []; // "source|id" => employee_id
        $bySource = [];
        foreach ($notifications as $n) {
            $bySource[$n['source_table']][] = $n['source_id'];
        }
        foreach (NOTIFICATION_EMPLOYEE_SOURCES as $source => [$table, $idColumn]) {
            foreach (notification_lookup($Main, "SELECT `$idColumn` AS id, employee_id FROM `$table` WHERE `$idColumn` IN (%s)", $bySource[$source] ?? []) as $row) {
                $employeeOf["$source|{$row['id']}"] = $row['employee_id'];
            }
        }
        foreach ($bySource['employees'] ?? [] as $id) {
            $employeeOf["employees|$id"] = $id;
        }
        foreach ($bySource['employee_schedules'] ?? [] as $id) {
            if (preg_match('/^week:([^:]+):/', (string) $id, $match)) {
                $employeeOf["employee_schedules|$id"] = $match[1]; // one message per employee and week (app/Support/hr3/notifications.php)
            }
        }
        $timesheetUsers = [];
        foreach (notification_lookup($Main, 'SELECT timesheet_id AS id, user_id FROM timesheet WHERE timesheet_id IN (%s)', $bySource['timesheet'] ?? []) as $row) {
            $timesheetUsers["timesheet|{$row['id']}"] = $row['user_id'];
        }
        $recipientUsers = array_column($notifications, 'recipient_id'); // every notification is personal
        $people = [];       // employee_id => [name, department]
        $peopleByUser = []; // user_id => [name, department]
        $employeeSql = "SELECT e.employee_id, e.user_id, TRIM(CONCAT_WS(' ', e.first_name, e.last_name)) AS name, d.name AS department
                          FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id WHERE %s IN (%%s)";
        foreach (notification_lookup($empConn, sprintf($employeeSql, 'e.employee_id'), array_values($employeeOf)) as $row) {
            $people[$row['employee_id']] = [$row['name'], $row['department']];
        }
        foreach (notification_lookup($empConn, sprintf($employeeSql, 'e.user_id'), array_merge(array_values($timesheetUsers), $recipientUsers)) as $row) {
            $peopleByUser[$row['user_id']] = [$row['name'], $row['department']];
        }
        $usernames = array_column(notification_lookup($Main, 'SELECT user_id, username FROM users WHERE user_id IN (%s)', $recipientUsers), 'username', 'user_id');
        $about = static function (array $n) use ($employeeOf, $timesheetUsers, $people, $peopleByUser): ?array {
            $key = $n['source_table'] . '|' . $n['source_id'];
            if (isset($employeeOf[$key], $people[$employeeOf[$key]])) {
                return $people[$employeeOf[$key]];
            }
            return isset($timesheetUsers[$key]) ? ($peopleByUser[$timesheetUsers[$key]] ?? null) : null;
        };
        $sentTo = static fn (array $n): string => $peopleByUser[$n['recipient_id']][0] ?? $usernames[$n['recipient_id']] ?? 'An employee';
    };
    $render = static function (array $n) use ($e, $departments, &$about, &$sentTo): array {
        $person = $about($n);
        $on = (bool) $n['is_enabled'];
        return [
            '<div class="notif-title">' . $e($n['title']) . '</div><div class="notif-message" title="' . $e($n['message']) . '">' . $e($n['message']) . '</div>',
            $e(notification_type_label($n['source_table'])) . '<div class="hr-muted">' . $e($departments[hr_notification_department($n['source_table'])] ?? '') . '</div>',
            $person ? $e($person[0]) . ($person[1] ? '<div class="hr-muted">' . $e($person[1]) . '</div>' : '') : '<span class="hr-muted">—</span>',
            $e($sentTo($n)),
            '<span class="notif-date">' . $e(date('M j, Y', strtotime($n['created_at']))) . '<div class="hr-muted">' . $e(date('g:i A', strtotime($n['created_at']))) . '</div></span>',
            '<span class="hr-badge hr-badge-' . ($n['is_read'] ? 'neutral' : 'info') . '">' . ($n['is_read'] ? 'Read' : 'Unread') . '</span>',
            '<span class="hr-badge hr-badge-' . ($on ? 'success' : 'neutral') . ($on ? '' : ' notif-off-mark') . '">' . ($on ? 'On' : 'Off') . '</span>',
            '<form method="post">' . hr_csrf_field() . '<input type="hidden" name="notification_id" value="' . (int) $n['notification_id'] . '">'
                . '<input type="hidden" name="alerts" value="' . ($on ? 'off' : 'on') . '"><button type="submit" class="ui-button ui-button-secondary" style="white-space:nowrap"'
                . ' aria-label="Turn ' . ($on ? 'off' : 'on') . ' alerts for: ' . $e($n['title']) . '">Turn ' . ($on ? 'off' : 'on') . '</button></form>',
        ];
    };
    hr_dt_send(hr_dt_query(
        '*',
        'notifications',
        $where ? implode(' AND ', $where) : '',
        $params,
        [
            ['order' => 'title', 'search' => 'title'],
            ['order' => 'source_table', 'search' => 'message'],
            ['order' => null, 'search' => null],
            ['order' => 'recipient_id', 'search' => null],
            ['order' => 'created_at', 'search' => null],
            ['order' => 'is_read', 'search' => null],
            ['order' => 'is_enabled', 'search' => null],
            ['order' => null, 'search' => null],
        ],
        'created_at DESC, notification_id DESC',
        $render,
        null,
        $prepare
    ));
}
$filteredTotal = (int) (hr_one('SELECT COUNT(*) AS n FROM notifications' . ($where ? ' WHERE ' . implode(' AND ', $where) : ''), $params)['n'] ?? 0);

$select = static function (string $name, array $options, string $label) use ($filters, $e): string {
    $html = '<label class="hr-field"><span>' . $e($label) . '</span><select name="' . $e($name) . '">';
    foreach ($options as $value => $text) {
        $html .= '<option value="' . $e($value) . '"' . ((string) ($filters[$name] ?? '') === (string) $value ? ' selected' : '') . '>' . $e($text) . '</option>';
    }
    return $html . '</select></label>';
};
$typeOptions = ['' => 'All types'];
foreach ($typeCounts as $row) {
    $typeOptions[$row['source_table']] = notification_type_label($row['source_table']) . ' (' . (int) $row['n'] . ')';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Settings | Notification Management'); ?>
<link rel="stylesheet" href="<?= app_url() ?>/assets/css/hr-modules.css">
<style>
  .notif-groups { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
  .notif-group { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 16px; border: 1px solid var(--border); border-radius: 12px; background: var(--surface); }
  .notif-group strong { display: block; color: var(--text); }
  .notif-group form { margin: 0; }
  .notif-title { font-weight: 600; color: var(--text); }
  .notif-message { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; max-width: 420px; font-size: 13px; color: var(--muted); }
  #notificationsTable td { vertical-align: top; }
  #notificationsTable .notif-date { white-space: nowrap; }
  .notif-filters .hr-field { min-width: 165px; }
  .notif-flashes { display: grid; gap: 8px; margin-bottom: 16px; }
  #notificationsTable tr:has(.notif-off-mark) td { opacity: .62; }
  @media (max-width: 900px) { .notif-groups { grid-template-columns: 1fr; } }
</style>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Settings | Notification Management', 'settings'); ?>


      <div class="hr-page" style="max-width:none;margin-top:24px">
        <?php if (!empty($_SESSION['hr_flash'])): ?><div class="notif-flashes"><?php hr_render_flashes(); ?></div><?php endif; ?>

        <section class="hr-card">
          <h3 class="hr-card-title">Alerts by department
            <small>Alerts are the email, Discord and browser pop-up messages. The bell inside ATIERA always shows every notification. Each person can also choose per department in Notification Preferences.</small>
          </h3>
          <div class="notif-groups">
            <?php foreach ($departments as $code => $label): $on = $departmentOn[$code] ?? true; ?>
              <div class="notif-group">
                <div>
                  <strong><?= $e($label) ?></strong>
                  <span class="hr-badge hr-badge-<?= $on ? 'success' : 'neutral' ?>">Alerts <?= $on ? 'on' : 'off' ?></span>
                </div>
                <form method="post">
                  <?= hr_csrf_field() ?>
                  <input type="hidden" name="department" value="<?= $e($code) ?>">
                  <input type="hidden" name="alerts" value="<?= $on ? 'off' : 'on' ?>">
                  <button type="submit" class="ui-button ui-button-secondary" aria-label="Turn <?= $on ? 'off' : 'on' ?> alerts for <?= $e($label) ?>"
                          data-ui-confirm="Turn <?= $on ? 'off' : 'on' ?> alerts for <?= $e($label) ?>?"
                          data-ui-confirm-message="<?= $on
                              ? $e('No email, Discord or pop-up alerts for ' . $label . ' notifications, for anyone, including the ones already there. They still show in the bell.')
                              : $e('Every ' . $label . ' notification gets its alerts back, including ones turned off one by one. People who turned a channel off for themselves keep their choice.') ?>"
                          data-ui-confirm-accept="Turn <?= $on ? 'off' : 'on' ?>" data-ui-confirm-tone="<?= $on ? 'danger' : 'primary' ?>">
                    Turn <?= $on ? 'off' : 'on' ?>
                  </button>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
        </section>

        <section class="hr-card">
          <h3 class="hr-card-title">Notifications
            <small><?= number_format($filteredTotal) ?> notification<?= $filteredTotal === 1 ? '' : 's' ?>, newest first.</small>
          </h3>
          <form method="get" class="hr-filters notif-filters" style="margin-bottom:18px">
            <?= $select('type', $typeOptions, 'Type') ?>
            <?= $select('department', ['' => 'All departments'] + $departments, 'Department') ?>
            <?= $select('alerts', ['' => 'On and off', 'on' => 'Alerts on', 'off' => 'Alerts off'], 'Alerts') ?>
            <?= $select('read', ['' => 'Read and unread', 'unread' => 'Unread', 'read' => 'Read'], 'Read') ?>
            <?= $select('days', ['' => 'Any time', '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days'], 'Date') ?>
            <button type="submit" class="ui-button ui-button-primary">Apply</button>
            <?php if (array_filter($filters, 'strlen')): ?><a class="ui-button ui-button-secondary" href="notificationManagement.php">Clear</a><?php endif; ?>
          </form>

          <div class="ui-table-scroll">
            <table id="notificationsTable" class="ui-table" data-dt-server="<?= $e(hr_self(array_filter($filters, 'strlen') + ['dt' => 1])) ?>" data-page-length="25" data-order='[[4, "desc"]]'>
              <thead>
                <tr><th>Notification</th><th>Type</th><th data-orderable="false">About</th><th>Sent to</th><th>Date</th><th>Read</th><th>Alerts</th><th data-orderable="false"><span class="sr-only">Action</span></th></tr>
              </thead>
              <tbody><tr><td colspan="8">No notifications match these filters.</td></tr></tbody>
            </table>
          </div>
        </section>
      </div>
    <?php hr_shell_close(); ?>
</div>

</body>
</html>
