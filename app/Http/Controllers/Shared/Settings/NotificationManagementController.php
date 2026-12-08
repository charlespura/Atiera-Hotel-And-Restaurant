<?php

/**
 * Settings → Notification Management (administrators): every notification, with its alerts switch.
 * "Alerts" are the email, Discord and browser pop-up messages; the bell inside ATIERA always shows a notification.
 *   - One notification: turn its alerts off or on (only that notification).
 *   - A department (notification_department_status): turning it off also turns off that department's existing
 *     notifications. New ones use the same switch through the shared PHP writer (app/Shared/Notifications/notification-writer.php).
 *     Each person can also choose Bell / Email / Discord per department (Settings → Notification Preferences).
 * Rows show what people need (type, who it is about, who received it) instead of table names and IDs.
 * Filters run in SQL; names are looked up once per table, not once per row.
 * (/shared/settings/notification-management.php through public/router.php, which signs the user in first.)
 * The switches and queries are in app/Shared/Settings/NotificationAlertService.php; the page is resources/views/shared/settings/notification-management.php.
 */

use Atiera\Shared\Settings\NotificationAlertService;

require_once APP_ROOT . '/app/Support/system/hr.php'; // form token and flash messages
require_once APP_ROOT . '/app/Shared/Notifications/notification-preferences.php'; // departments and their alert switches
require_once APP_ROOT . '/app/Support/system/datatables.php'; // the notifications table loads one page at a time

$Main = hr_db(); // the shared database connection (app/Support/system/db.php)

if (!hr_scope_at_least('user.manage', 'all')) {
    hr_forbidden('Only administrators can manage notification alerts.');
}

$alerts = new NotificationAlertService($Main);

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
        $alerts->setDepartment($department, $on, (string) ($_SESSION['user_id'] ?? ''));
        hr_flash('success', 'Alerts for ' . $departments[$department] . ' are now ' . ($on ? 'on' : 'off') . '.');
    } elseif ($notificationId) {
        $alerts->setNotification($notificationId, $on);
        hr_flash('success', $on ? 'Alerts are on for that notification.' : 'Alerts are off for that notification. It still shows in the bell.');
    }
    hr_redirect($back);
}

/* ---------- Department switches and filters ---------- */
$departmentOn = $alerts->departmentAlerts();
$typeCounts = $alerts->typeCounts();
[$where, $params] = $alerts->where($filters, $departments, $typeCounts);
$e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

/* ---------- Rows for the table: server-side DataTables (app/Support/system/datatables.php), one page at a time ---------- */
if (hr_dt_requested()) {
    $about = $sentTo = null;
    /* Who each notification on this page is about, and who received it (one query per table, for this page only). */
    $prepare = static function (array $notifications) use ($alerts, &$about, &$sentTo): void {
        [$about, $sentTo] = $alerts->recipients($notifications);
    };
    $render = static function (array $n) use ($e, $departments, &$about, &$sentTo): array {
        $person = $about($n);
        $on = (bool) $n['is_enabled'];
        return [
            '<div class="notif-title">' . $e($n['title']) . '</div><div class="notif-message" title="' . $e($n['message']) . '">' . $e($n['message']) . '</div>',
            $e(NotificationAlertService::typeLabel($n['source_table'])) . '<div class="hr-muted">' . $e($departments[hr_notification_department($n['source_table'])] ?? '') . '</div>',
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
$filteredTotal = $alerts->count($where, $params);

$select = static function (string $name, array $options, string $label) use ($filters, $e): string {
    $html = '<label class="hr-field"><span>' . $e($label) . '</span><select name="' . $e($name) . '">';
    foreach ($options as $value => $text) {
        $html .= '<option value="' . $e($value) . '"' . ((string) ($filters[$name] ?? '') === (string) $value ? ' selected' : '') . '>' . $e($text) . '</option>';
    }
    return $html . '</select></label>';
};
$typeOptions = ['' => 'All types'];
foreach ($typeCounts as $row) {
    $typeOptions[$row['source_table']] = NotificationAlertService::typeLabel($row['source_table']) . ' (' . (int) $row['n'] . ')';
}

require APP_ROOT . '/resources/views/shared/settings/notification-management.php';
