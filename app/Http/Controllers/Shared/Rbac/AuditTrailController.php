<?php

/**
 * Audit trail: every add, change, delete, approve, reject, sign-in and sign-out, by whom and when.
 * Read-only: entries cannot be edited or deleted here (see app/Support/system/audit.php).
 * (/shared/rbac/audit-trail.php through public/router.php, which signs the user in first.)
 * The queries are in app/Shared/Rbac/AuditTrailService.php; the page is resources/views/shared/rbac/audit-trail.php.
 */

use Atiera\Shared\Rbac\AuditTrailService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/system/audit.php';
require_once APP_ROOT . '/app/Support/system/datatables.php';

if (!hr_can('audit.view')) {
    hr_forbidden('Only administrators can open the audit trail.');
}

$audit = new AuditTrailService();
$ready = $audit->ready();
$channels = $audit->channels();

/* ---------------- Filters ---------------- */
$validDate = static fn (string $value): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false;
$from = hr_get('from');
$to = hr_get('to');
if (!$validDate($from)) {
    $from = date('Y-m-d', strtotime('-29 days'));
}
if (!$validDate($to)) {
    $to = date('Y-m-d');
}
if ($from > $to) {
    [$from, $to] = [$to, $from];
}
$filters = [
    'q' => mb_substr(hr_get('q'), 0, 100),
    'actor' => hr_get('actor'),
    'module' => hr_get('module'),
    'group' => hr_get('group'),
    'status' => in_array(hr_get('status'), ['success', 'failed'], true) ? hr_get('status') : '',
    'channel' => array_key_exists(hr_get('channel'), $channels) ? hr_get('channel') : '',
    'from' => $from,
    'to' => $to,
];
$groups = app_audit_groups();
[$whereSql, $params] = $audit->where($filters, $groups);
$columns = AuditTrailService::COLUMNS;

$groupLabel = static function (?string $group) use ($groups): string {
    return $groups[$group][0] ?? 'Other';
};
$groupBadge = static function (?string $group) use ($groupLabel): string {
    $tone = ['create' => 'success', 'approve' => 'success', 'update' => 'info', 'delete' => 'danger', 'reject' => 'warning', 'login' => 'purple'][$group] ?? 'neutral';
    return '<span class="hr-badge hr-badge-' . $tone . '">' . hr_e($groupLabel($group)) . '</span>';
};
$who = static function (array $row): string {
    return (string) ($row['actor_name'] ?: ($row['actor_user_id'] ?: 'Unknown'));
};

$query = array_filter($filters, static fn ($value) => $value !== '');

/** The table's cells for one entry (also used for the DataTables rows below). */
$cells = static function (array $row) use ($query, $from, $to, $who, $channels, $groupBadge): array {
    $user = $row['actor_user_id']
        ? '<a class="hr-link" href="' . hr_e(hr_self(['actor' => $row['actor_user_id'], 'from' => $from, 'to' => $to])) . '" title="Show everything this user did">' . hr_e($who($row)) . '</a>'
        : '<strong>' . hr_e($who($row)) . '</strong>';
    $role = trim(($row['actor_role'] ?? '') . ($row['actor_type'] !== 'user' ? ' · ' . ($channels[$row['actor_type']] ?? $row['actor_type']) : ''), ' ·');
    return [
        '<span style="white-space:nowrap">' . hr_e(date('M j, Y', strtotime($row['created_at']))) . '<br><small class="hr-muted">' . hr_e(date('g:i:s A', strtotime($row['created_at']))) . '</small></span>',
        $user . '<br><small class="hr-muted">' . hr_e($role) . '</small>',
        $groupBadge($row['action_group']),
        hr_e(app_audit_module_label($row['module'])),
        '<a class="hr-link" style="font-weight:500" href="' . hr_e(hr_self($query + ['id' => $row['audit_id']])) . '">' . hr_e($row['description'] ?: $row['action']) . '</a>',
        $row['status'] === 'failed' ? '<span class="hr-badge hr-badge-danger">Failed</span>' : '<span class="hr-badge hr-badge-success">Success</span>',
        '<small>' . hr_e($row['ip_address'] ?: '—') . '</small>',
    ];
};

/* ---------------- Rows for the table (server-side DataTables, app/Support/system/datatables.php) ---------------- */
if ($ready && hr_dt_requested()) {
    hr_dt_send(hr_dt_query($columns, 'user_audit_logs l', $whereSql, $params, [
        ['order' => 'l.created_at', 'search' => null],
        ['order' => 'l.actor_name', 'search' => 'l.actor_name'],
        ['order' => 'l.action_group', 'search' => 'l.action'],
        ['order' => 'l.module', 'search' => 'l.module'],
        ['order' => 'l.description', 'search' => 'l.description'],
        ['order' => 'l.status', 'search' => null],
        ['order' => 'l.ip_address', 'search' => 'l.ip_address'],
    ], 'l.created_at DESC, l.audit_id DESC', $cells));
}

/* ---------------- Exports (PDF / Excel / CSV, app/Support/system/export.php) ---------------- */
$export = hr_get('export');
if ($ready && in_array($export, ['csv', 'pdf', 'xlsx'], true)) {
    require_once APP_ROOT . '/app/Support/system/export.php';
    $hrExport = hr_export_begin('audit_trail', $export, 'Audit trail');
    $limit = $export === 'pdf' ? 2000 : 20000;
    $rows = $audit->entries($whereSql, $params, $limit);
    $table = [];
    foreach ($rows as $row) {
        $table[] = [date('Y-m-d H:i:s', strtotime($row['created_at'])), $who($row) . ($row['actor_role'] ? "\n" . $row['actor_role'] : ''),
            $channels[$row['actor_type']] ?? $row['actor_type'], $groupLabel($row['action_group']), app_audit_module_label($row['module']),
            (string) $row['description'], $row['status'] === 'failed' ? 'Failed' : 'Success', (string) $row['ip_address']];
    }
    $filterLabels = ['q' => 'Search', 'actor' => 'User', 'module' => 'Module', 'group' => 'Action type', 'status' => 'Result', 'channel' => 'Channel', 'from' => 'From', 'to' => 'To'];
    $shown = [];
    foreach (array_filter($filters) as $name => $value) {
        $shown[$filterLabels[$name] ?? $name] = $name === 'actor' ? (app_audit_user_lookup($value)['name'] ?? $value) : ($name === 'module' ? app_audit_module_label($value) : $value);
    }
    hr_export_table(
        $hrExport,
        'Audit trail',
        ['Date and time', 'User', 'Channel', 'Action type', 'Module', 'What happened', 'Result', 'IP address'],
        $table,
        ['filters' => $shown, 'subtitle' => date('M j, Y', strtotime($from)) . ' to ' . date('M j, Y', strtotime($to))]
    );
}

/* ---------------- One entry ---------------- */
$entry = null;
$names = ['employee' => [], 'user' => []];
if ($ready && hr_get('id') !== '') {
    [$entry, $names] = $audit->entry(hr_get('id'));
}

/* ---------------- List (rows come from ?dt=1 above) ---------------- */
$total = 0;
$stats = ['total' => 0, 'logins' => 0, 'decisions' => 0, 'failed' => 0];
$users = [];
$modules = [];
if ($ready) {
    $stats = $audit->stats($whereSql, $params, $stats);
    $total = (int) $stats['total'];
    $users = $audit->users();
    $modules = $audit->modules();
}


require APP_ROOT . '/resources/views/shared/rbac/audit-trail.php';
