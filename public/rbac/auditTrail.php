<?php
/**
 * Audit trail: every add, change, delete, approve, reject, sign-in and sign-out, by whom and when.
 * Read-only: entries cannot be edited or deleted here (see app/Support/audit.php).
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/audit.php';
require_once APP_ROOT . '/app/Support/datatables.php';

if (!hr_can('audit.view')) {
    hr_forbidden('Only administrators can open the audit trail.');
}

$ready = (bool) hr_one("SHOW COLUMNS FROM user_audit_logs LIKE 'action_group'");
$mobileChannelUsed = false;
try {
    $mobileChannelUsed = (bool) hr_val("SELECT 1 FROM user_audit_logs WHERE actor_type = 'mobile' LIMIT 1");
} catch (Throwable $error) {
    $mobileChannelUsed = false;
}
$channels = ['user' => 'Web'];
if ($mobileChannelUsed) {
    $channels['mobile'] = 'Mobile app';
}
$channels += ['external' => 'Outside system', 'system' => 'System', 'guest' => 'Not signed in', 'applicant' => 'Applicant'];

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
$where = ['l.created_at >= ?', 'l.created_at < (? + INTERVAL 1 DAY)'];
$params = [$from . ' 00:00:00', $to];
if ($filters['q'] !== '') {
    $like = '%' . $filters['q'] . '%';
    $where[] = '(l.description LIKE ? OR l.action LIKE ? OR l.actor_name LIKE ? OR l.page LIKE ? OR l.ip_address LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($filters['actor'] !== '') {
    // What this person did, plus sign-in attempts on their account.
    $where[] = "(l.actor_user_id = ? OR (l.target_user_id = ? AND l.module = 'auth'))";
    array_push($params, $filters['actor'], $filters['actor']);
}
if ($filters['module'] !== '') {
    $where[] = 'l.module = ?';
    $params[] = $filters['module'];
}
if ($filters['group'] !== '' && (isset($groups[$filters['group']]) || $filters['group'] === 'other')) {
    $where[] = 'l.action_group = ?';
    $params[] = $filters['group'];
}
if ($filters['status'] !== '') {
    $where[] = 'l.status = ?';
    $params[] = $filters['status'];
}
if ($filters['channel'] !== '') {
    $where[] = 'l.actor_type = ?';
    $params[] = $filters['channel'];
}
$whereSql = implode(' AND ', $where);
$columns = 'l.audit_id, l.created_at, l.actor_user_id, l.target_user_id, l.action, l.action_group, l.module, l.description, l.status,
            l.actor_type, l.actor_name, l.actor_role, l.method, l.page, l.ip_address, l.user_agent';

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

/* ---------------- Rows for the table (server-side DataTables, app/Support/datatables.php) ---------------- */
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

/* ---------------- Exports (PDF / Excel / CSV, app/Support/export.php) ---------------- */
$export = hr_get('export');
if ($ready && in_array($export, ['csv', 'pdf', 'xlsx'], true)) {
    require_once APP_ROOT . '/app/Support/export.php';
    $hrExport = hr_export_begin('audit_trail', $export, 'Audit trail');
    $limit = $export === 'pdf' ? 2000 : 20000;
    $rows = hr_all("SELECT $columns FROM user_audit_logs l WHERE $whereSql ORDER BY l.created_at DESC LIMIT $limit", $params);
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
    $entry = hr_one("SELECT $columns, l.details FROM user_audit_logs l WHERE l.audit_id = ?", [hr_get('id')]);
    if ($entry) {
        $entry['details'] = json_decode((string) $entry['details'], true) ?: [];
        // Show names next to the IDs in the entry.
        $employeeIds = [];
        array_walk_recursive($entry['details'], static function ($value, $key) use (&$employeeIds) {
            if ($key === 'employee_id' && is_scalar($value) && $value !== '') {
                $employeeIds[(string) $value] = true;
            }
        });
        if ($employeeIds) {
            $ids = array_slice(array_keys($employeeIds), 0, 50);
            foreach (hr_all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $row) {
                $names['employee'][$row['employee_id']] = $row['name'];
            }
        }
        $userIds = array_values(array_filter(array_unique([$entry['actor_user_id'], $entry['target_user_id']])));
        if ($userIds) {
            foreach (hr_all("SELECT u.user_id, u.username, TRIM(CONCAT(IFNULL(e.first_name, ''), ' ', IFNULL(e.last_name, ''))) AS name
                               FROM users u LEFT JOIN employees e ON e.user_id = u.user_id
                              WHERE u.user_id IN (" . implode(',', array_fill(0, count($userIds), '?')) . ')', $userIds) as $row) {
                $names['user'][$row['user_id']] = ($row['name'] !== '' ? $row['name'] : $row['username']) . ' (@' . $row['username'] . ')';
            }
        }
    }
}

/* ---------------- List (rows come from ?dt=1 above) ---------------- */
$total = 0;
$stats = ['total' => 0, 'logins' => 0, 'decisions' => 0, 'failed' => 0];
$users = [];
$modules = [];
if ($ready) {
    $stats = hr_one("SELECT COUNT(*) AS total,
                            COALESCE(SUM(l.action_group = 'login' AND l.status = 'success'), 0) AS logins,
                            COALESCE(SUM(l.action_group IN ('approve', 'reject')), 0) AS decisions,
                            COALESCE(SUM(l.status = 'failed'), 0) AS failed
                       FROM user_audit_logs l WHERE $whereSql", $params) ?: $stats;
    $total = (int) $stats['total'];

    foreach (hr_all("SELECT u.user_id, u.username, TRIM(CONCAT(IFNULL(e.first_name, ''), ' ', IFNULL(e.last_name, ''))) AS name
                       FROM users u LEFT JOIN employees e ON e.user_id = u.user_id ORDER BY name, u.username") as $u) {
        $users[$u['user_id']] = ($u['name'] !== '' ? $u['name'] . ' · ' : '') . '@' . $u['username'];
    }
    $modules = app_audit_module_labels();
    foreach (hr_all("SELECT DISTINCT module FROM user_audit_logs WHERE module IS NOT NULL AND module <> ''") as $m) {
        $modules[$m['module']] = $modules[$m['module']] ?? app_audit_module_label($m['module']);
    }
    asort($modules);
}

/** A value from the details JSON, readable. */
$show = static function ($value) use ($names): string {
    if ($value === null || $value === '') {
        return '<span class="hr-muted">empty</span>';
    }
    if (is_bool($value)) {
        return $value ? 'Yes' : 'No';
    }
    if (is_array($value)) {
        return '<pre style="margin:0;white-space:pre-wrap;font-size:12px">' . hr_e(json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</pre>';
    }
    $text = hr_e((string) $value);
    if (isset($names['employee'][(string) $value])) {
        $text .= ' <span class="hr-muted">(' . hr_e($names['employee'][(string) $value]) . ')</span>';
    }
    return $text;
};
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Audit trail'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Roles & Permissions', 'rbac'); ?>

<?php if (!$ready): ?>
  <div class="hr-alert hr-alert-warning">The audit trail database update is not imported yet. Import
    <strong>database/migrations/20261124_audit_trail.sql</strong> into MySQL. Actions are already being recorded in the meantime.</div>
<?php elseif ($entry): $d = $entry['details']; ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self($query)) ?>">← Back to the audit trail</a></p>
  <section class="hr-card">
    <div class="hr-card-title"><?= hr_e($entry['description'] ?: $entry['action']) ?></div>
    <dl class="hr-kv">
      <dt>When</dt><dd><?= hr_e(date('l, M j, Y g:i:s A', strtotime($entry['created_at']))) ?></dd>
      <dt>Done by</dt><dd><strong><?= hr_e($who($entry)) ?></strong>
        <?= $entry['actor_role'] ? ' · ' . hr_e($entry['actor_role']) : '' ?>
        <?= $entry['actor_user_id'] && isset($names['user'][$entry['actor_user_id']]) ? '<br><small class="hr-muted">Account: ' . hr_e($names['user'][$entry['actor_user_id']]) . '</small>' : '' ?></dd>
      <dt>Channel</dt><dd><?= hr_e($channels[$entry['actor_type']] ?? $entry['actor_type']) ?></dd>
      <dt>Action</dt><dd><?= $groupBadge($entry['action_group']) ?> <code><?= hr_e($entry['action']) ?></code></dd>
      <dt>Module</dt><dd><?= hr_e(app_audit_module_label($entry['module'])) ?></dd>
      <dt>Result</dt><dd><?= $entry['status'] === 'failed' ? '<span class="hr-badge hr-badge-danger">Failed</span>' : '<span class="hr-badge hr-badge-success">Success</span>' ?>
        <?= isset($d['error']) ? ' ' . hr_e($d['error']) : '' ?></dd>
      <?php if ($entry['target_user_id']): ?><dt>Affected account</dt><dd><?= hr_e($names['user'][$entry['target_user_id']] ?? $entry['target_user_id']) ?></dd><?php endif; ?>
      <dt>Page</dt><dd><?= hr_e(trim(($entry['method'] ?? '') . ' ' . ($entry['page'] ?? ''))) ?: '—' ?></dd>
      <dt>IP address</dt><dd><?= hr_e($entry['ip_address'] ?: '—') ?></dd>
      <dt>Device</dt><dd><small><?= hr_e($entry['user_agent'] ?: '—') ?></small></dd>
      <?php if (!empty($d['request_id'])): ?><dt>Request</dt><dd><a class="hr-link" href="<?= hr_e(hr_self(['q' => '', 'from' => substr($entry['created_at'], 0, 10), 'to' => substr($entry['created_at'], 0, 10), 'actor' => (string) $entry['actor_user_id']])) ?>">Other actions by this user that day</a></dd><?php endif; ?>
    </dl>
  </section>

  <?php if (!empty($d['changes'])): ?>
  <section class="hr-card">
    <div class="hr-card-title">What changed</div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Field</th><th>Before</th><th>After</th></tr></thead><tbody>
    <?php foreach ($d['changes'] as $field => $change): ?>
      <tr><td data-label="Field"><strong><?= hr_e(app_audit_humanize((string) $field)) ?></strong></td>
          <td data-label="Before"><?= $show($change['from'] ?? null) ?></td><td data-label="After"><?= $show($change['to'] ?? null) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>
  <?php endif; ?>

  <?php
  $sections = ['fields' => 'Submitted data', 'query' => 'Link parameters', 'files' => 'Uploaded files'];
$rest = array_diff_key($d, $sections + ['changes' => 1, 'request_id' => 1, 'error' => 1, 'verb' => 1, 'http_status' => 1]);
if ($rest) {
    $sections = ['_rest' => 'Details'] + $sections;
    $d['_rest'] = $rest;
}
foreach ($sections as $key => $title):
    if (empty($d[$key]) || !is_array($d[$key])) {
        continue;
    } ?>
  <section class="hr-card">
    <div class="hr-card-title"><?= hr_e($title) ?> <?= $key === 'fields' ? '<small>Passwords, codes and tokens are never stored; ID numbers show only the last 4 characters</small>' : '' ?></div>
    <dl class="hr-kv">
    <?php foreach ($d[$key] as $field => $value): ?>
      <dt><?= hr_e(is_int($field) ? '#' . ($field + 1) : app_audit_humanize((string) $field)) ?></dt><dd><?= $show($value) ?></dd>
    <?php endforeach; ?>
    </dl>
  </section>
  <?php endforeach; ?>

<?php else: ?>
  <div class="hr-grid hr-grid-4">
    <div class="hr-stat"><div class="hr-stat-label">Actions</div><div class="hr-stat-value"><?= number_format((int) $stats['total']) ?></div><div class="hr-stat-note"><?= hr_e(date('M j', strtotime($from)) . ' – ' . date('M j, Y', strtotime($to))) ?></div></div>
    <div class="hr-stat"><div class="hr-stat-label">Sign-ins</div><div class="hr-stat-value"><?= number_format((int) $stats['logins']) ?></div><div class="hr-stat-note">Successful</div></div>
    <div class="hr-stat"><div class="hr-stat-label">Approvals and rejections</div><div class="hr-stat-value"><?= number_format((int) $stats['decisions']) ?></div><div class="hr-stat-note">Leave, claims, timesheets, requests…</div></div>
    <div class="hr-stat"><div class="hr-stat-label">Failed or denied</div><div class="hr-stat-value"><?= number_format((int) $stats['failed']) ?></div><div class="hr-stat-note">Wrong passwords, errors, no permission</div></div>
  </div>

  <section class="hr-card">
    <form method="get" class="hr-filters">
      <label class="hr-field"><span>Search</span><input name="q" value="<?= hr_e($filters['q']) ?>" placeholder="Name, action, page or IP"></label>
      <label class="hr-field"><span>User</span><select name="actor"><?= hr_options_map($users, $filters['actor'], true, 'Everyone') ?></select></label>
      <label class="hr-field"><span>Module</span><select name="module"><?= hr_options_map($modules, $filters['module'], true, 'All modules') ?></select></label>
      <label class="hr-field"><span>Action type</span><select name="group"><?= hr_options_map(array_map(static fn ($g) => $g[0], $groups) + ['other' => 'Other'], $filters['group'], true, 'All types') ?></select></label>
      <label class="hr-field"><span>Result</span><select name="status"><?= hr_options_map(['success' => 'Success', 'failed' => 'Failed or denied'], $filters['status'], true, 'Any result') ?></select></label>
      <label class="hr-field"><span>Channel</span><select name="channel"><?= hr_options_map($channels, $filters['channel'], true, 'Any channel') ?></select></label>
      <label class="hr-field"><span>From</span><input type="date" name="from" value="<?= hr_e($from) ?>"></label>
      <label class="hr-field"><span>To</span><input type="date" name="to" value="<?= hr_e($to) ?>"></label>
      <button class="ui-button ui-button-primary" type="submit">Filter</button>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>">Reset</a>
    </form>
  </section>

  <section class="hr-card">
    <div class="hr-card-title" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between">
      <span>Audit trail <small><?= number_format($total) ?> entries · newest first · entries cannot be edited or deleted</small></span>
      <span class="hr-actions">
        <a class="ui-action" href="<?= hr_e(hr_self($query + ['export' => 'pdf'])) ?>" target="_blank" rel="noopener"><i data-lucide="file-text" class="w-4 h-4"></i> PDF</a>
        <a class="ui-action" href="<?= hr_e(hr_self($query + ['export' => 'xlsx'])) ?>" target="_blank" rel="noopener"><i data-lucide="file-spreadsheet" class="w-4 h-4"></i> Excel</a>
        <a class="ui-action" href="<?= hr_e(hr_self($query + ['export' => 'csv'])) ?>" target="_blank" rel="noopener"><i data-lucide="file" class="w-4 h-4"></i> CSV</a>
      </span>
    </div>
    <div class="ui-table-scroll"><table class="ui-table" data-dt-server="<?= hr_e(hr_self($query + ['dt' => 1])) ?>" data-page-length="50">
      <thead><tr><th>When</th><th>User</th><th>Action</th><th>Module</th><th>What happened</th><th>Result</th><th>IP</th></tr></thead>
      <tbody><?= hr_empty(7, 'No actions match these filters.') ?></tbody></table></div>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
