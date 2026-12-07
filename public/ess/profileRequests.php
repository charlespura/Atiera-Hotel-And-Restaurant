<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/profile.php';
hr_require_any('ess.profile.update', 'ess.request.approve');

$me = hr_me();
$fields = profile_request_fields();
$labels = array_map(static fn (array $field): string => $field[0], $fields);

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'request') {
        hr_require('ess.profile.update');
        [$type, $message] = profile_request_submit($me, hr_in('field_name'), hr_in('new_value'), hr_in('reason'));
        hr_flash($type, $message);
    }
    if (in_array($action, ['approve', 'reject'], true)) {
        $request = hr_one('SELECT r.*, e.department_id, e.user_id FROM ess_change_requests r JOIN employees e ON e.employee_id = r.employee_id WHERE r.request_id = ?', [hr_in('request_id')]);
        if (!$request || $request['status'] !== 'Pending') {
            hr_flash('warning', 'This request is no longer pending.');
        } else {
            hr_require('ess.request.approve', hr_target($request));
            if ($request['employee_id'] === $me['employee_id']) {
                hr_flash('danger', 'You cannot approve your own request.');
            } else {
                hr_tx(function () use ($request, $action, $me) {
                    if ($action === 'approve') {
                        profile_request_apply($request);
                    }
                    hr_exec(
                        'UPDATE ess_change_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE request_id = ?',
                        [$action === 'approve' ? 'Approved' : 'Rejected', $me['user_id'], $request['request_id']]
                    );
                });
                if ($request['user_id']) {
                    hr_notify(
                        'employee',
                        $request['user_id'],
                        null,
                        'ess_change_requests',
                        $request['request_id'],
                        'Profile change ' . ($action === 'approve' ? 'approved' : 'rejected'),
                        profile_request_label($request['field_name']) . ' change was ' . ($action === 'approve' ? 'approved' : 'rejected') . '.'
                    );
                }
                hr_flash('success', 'Request ' . ($action === 'approve' ? 'approved and applied.' : 'rejected.'));
            }
        }
    }
    hr_redirect(hr_self());
}

$mine = hr_all('SELECT * FROM ess_change_requests WHERE employee_id = ? ORDER BY created_at DESC', [$me['employee_id'] ?? '']);
$queue = [];
if (hr_can('ess.request.approve')) {
    [$where, $params] = hr_scope_filter('ess.request.approve');
    $queue = hr_all("SELECT r.*, CONCAT(e.first_name, ' ', e.last_name) AS name FROM ess_change_requests r JOIN employees e ON e.employee_id = r.employee_id
                      WHERE r.status = 'Pending' AND r.employee_id <> ? AND $where ORDER BY r.created_at", [$me['employee_id'] ?? '', ...$params]);
}
$employee = hr_employee($me['employee_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Profile requests'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Self-Service', 'ess'); ?>

<div class="hr-split hr-split-form">
  <div>
    <?php if ($queue): ?>
    <section class="hr-card">
      <div class="hr-card-title">Waiting for your approval</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Change</th><th>Reason</th><th></th></tr></thead><tbody>
      <?php foreach ($queue as $r): ?>
        <tr><td data-label="Employee"><?= hr_e($r['name']) ?></td>
          <td data-label="Change"><?= hr_e(profile_request_label($r['field_name'])) ?>: <s class="hr-muted"><?= hr_e($r['old_value'] ?: '—') ?></s> → <strong><?= hr_e($r['new_value']) ?></strong></td>
          <td data-label="Reason"><?= hr_e($r['reason'] ?: '—') ?></td>
          <td data-label=""><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="request_id" value="<?= hr_e($r['request_id']) ?>">
            <button class="ui-action ui-action-approve" name="action" value="approve">Approve</button><button class="ui-action ui-action-reject" name="action" value="reject">Reject</button></form></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
    <section class="hr-card">
      <div class="hr-card-title">My requests</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Detail</th><th>New value</th><th>Requested</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($mine as $r): ?>
        <tr><td data-label="Detail"><?= hr_e(profile_request_label($r['field_name'])) ?></td><td data-label="New value"><?= hr_e($r['new_value']) ?></td><td data-label="Requested"><?= hr_date($r['created_at']) ?></td><td data-label="Status"><?= hr_badge($r['status']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$mine) {
          echo hr_empty(4, 'No requests yet.');
      } ?>
      </tbody></table></div>
    </section>
  </div>
  <?php if (hr_can('ess.profile.update') && $employee): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Request a change</div>
    <dl class="hr-kv" style="margin-bottom:14px"><?php foreach ($labels as $field => $label): ?><dt><?= hr_e($label) ?></dt><dd><?= hr_e($employee[$field] ?: '—') ?></dd><?php endforeach; ?></dl>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="request">
      <label class="hr-field"><span>Detail</span><select name="field_name" required><?= hr_options_map($labels, hr_in('field'), true) ?></select></label>
      <label class="hr-field"><span>New value</span><input name="new_value" required maxlength="254"></label>
      <label class="hr-field"><span>Reason</span><input name="reason" maxlength="500"></label>
      <button class="ui-button ui-button-primary" type="submit">Send request</button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
