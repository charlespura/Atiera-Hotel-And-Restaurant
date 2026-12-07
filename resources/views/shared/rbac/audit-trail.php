<?php
/**
 * shared/rbac/audit-trail.php, drawn by app/Http/Controllers/Shared/Rbac/AuditTrailController.php.
 *
 * Values from the controller: $channels, $entry, $filters, $from, $groupBadge, $groups, $modules, $names, $query, $ready, $stats, $to, $total, $users, $who.
 */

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
