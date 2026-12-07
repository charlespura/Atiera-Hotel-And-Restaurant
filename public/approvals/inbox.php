<?php
/**
 * My approvals: everything waiting for my decision, from every department (app/Support/approvals.php).
 * Each item opens the page where it is decided. Also: my backup approver, and (HR3 Admin) everyone's backups.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/approvals.php';

$me = hr_me();
$canManage = hr_can('approval.delegate.manage');
$isApprover = (bool) approvals_permissions_of((string) $me['user_id']);

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $approver = hr_in('approver_user_id', (string) $me['user_id']);
    if ($approver !== $me['user_id'] && !$canManage) {
        hr_forbidden();
    }
    if ($action === 'set_backup') {
        $backup = hr_in('backup_user_id');
        $from = hr_date_in('starts_on');
        $to = hr_date_in('ends_on');
        $error = approvals_backup_error($approver, $backup);
        if (!$error && ($from xor $to)) {
            $error = 'Give both dates, or leave both empty (the backup then covers only while you are on approved leave).';
        } elseif (!$error && $from && $to < $from) {
            $error = 'The end date is before the start date.';
        }
        if ($error) {
            hr_flash('danger', $error);
        } else {
            $before = hr_one('SELECT backup_user_id, starts_on, ends_on FROM approval_delegations WHERE approver_user_id = ?', [$approver]);
            hr_exec(
                'INSERT INTO approval_delegations (approver_user_id, backup_user_id, starts_on, ends_on, set_by) VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE backup_user_id = VALUES(backup_user_id), starts_on = VALUES(starts_on), ends_on = VALUES(ends_on), set_by = VALUES(set_by)',
                [$approver, $backup, $from, $to, $me['user_id']]
            );
            hr_audit(
                'approvals.backup.set',
                ['approver_user_id' => $approver, 'backup_user_id' => $backup, 'starts_on' => $from, 'ends_on' => $to],
                $approver,
                ['before' => $before ?? [], 'after' => ['backup_user_id' => $backup, 'starts_on' => $from, 'ends_on' => $to]]
            );
            $names = array_column(hr_all("SELECT u.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name FROM users u JOIN employees e ON e.user_id = u.user_id WHERE u.user_id IN (?, ?)", [$approver, $backup]), 'name', 'user_id');
            hr_notify(
                'employee',
                $backup,
                null,
                'approval_delegations',
                $approver,
                'You are a backup approver',
                ($names[$approver] ?? 'An approver') . ' named you as backup approver' . ($from ? ' from ' . hr_date($from) . ' to ' . hr_date($to) : ' while they are on approved leave')
                . '. Their approvals appear in My approvals then.',
                true,
                false
            );
            if ($approver !== $me['user_id']) {
                hr_notify('employee', $approver, null, 'approval_delegations', $approver, 'Backup approver changed', 'HR set ' . ($names[$backup] ?? 'a colleague') . ' as your backup approver.', true, false);
            }
            hr_flash('success', ($names[$backup] ?? 'The backup') . ' is now the backup approver for ' . ($approver === $me['user_id'] ? 'you' : ($names[$approver] ?? 'this approver')) . '.');
        }
    }
    if ($action === 'remove_backup') {
        if (hr_exec('DELETE FROM approval_delegations WHERE approver_user_id = ?', [$approver])) {
            hr_audit('approvals.backup.remove', ['approver_user_id' => $approver], $approver);
            hr_flash('info', 'Backup approver removed.');
        }
    }
    hr_redirect(hr_self());
}

$groups = approvals_for_me();
$total = array_sum(array_column($groups, 'count'));
$escalate = approvals_escalation_days();
$oldest = 0;
$byDepartment = [];
foreach ($groups as $group) {
    $byDepartment[$group['department']][] = $group;
    foreach ($group['items'] as $item) {
        $oldest = max($oldest, approvals_age($item['since']));
    }
}
ksort($byDepartment);
$mine = hr_one("SELECT d.*, CONCAT(e.first_name, ' ', e.last_name) AS backup_name FROM approval_delegations d JOIN employees e ON e.user_id = d.backup_user_id WHERE d.approver_user_id = ?", [(string) $me['user_id']]);
$coversMe = hr_all("SELECT CONCAT(e.first_name, ' ', e.last_name) AS name FROM approval_delegations d JOIN employees e ON e.user_id = d.approver_user_id WHERE d.backup_user_id = ?", [(string) $me['user_id']]);
$choices = $isApprover ? approvals_backup_choices((string) $me['user_id']) : [];
$covering = (array) ($_SESSION['covering'] ?? []);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('My approvals'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('My approvals'); ?>

<?php foreach ($covering as [$name, $until]): ?>
  <div class="hr-alert hr-alert-info">You are covering for <strong><?= hr_e($name) ?></strong> until <?= hr_date($until) ?>: their approvals are included below and you can decide them on their pages.</div>
<?php endforeach; ?>

<div class="hr-grid hr-grid-3">
  <div class="hr-stat"><div class="hr-stat-label">Waiting for me</div><div class="hr-stat-value"><?= $total ?></div><div class="hr-stat-note"><?= count($groups) ?> kind(s) of request</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Oldest</div><div class="hr-stat-value"><?= $total ? $oldest . ' day' . ($oldest === 1 ? '' : 's') : '—' ?></div>
    <div class="hr-stat-note">After <?= $escalate ?> days it goes to the company-wide approvers</div></div>
  <div class="hr-stat"><div class="hr-stat-label">My backup</div><div class="hr-stat-value" style="font-size:20px"><?= $mine ? hr_e($mine['backup_name']) : ($isApprover ? 'None' : '—') ?></div>
    <div class="hr-stat-note"><?= $mine ? ($mine['starts_on'] ? hr_date($mine['starts_on']) . ' – ' . hr_date($mine['ends_on']) : 'While I am on approved leave') : ($isApprover ? 'Name one below' : 'You do not approve anything') ?></div></div>
</div>

<div class="hr-split hr-split-form">
  <div>
    <?php foreach ($byDepartment as $department => $list): ?>
      <section class="hr-card">
        <div class="hr-card-title"><?= hr_e($department) ?> <small><?= array_sum(array_column($list, 'count')) ?> waiting</small></div>
        <?php foreach ($list as $group): ?>
          <h3 class="hr-section-title" style="margin-top:6px"><?= hr_e($group['label']) ?> · <?= (int) $group['count'] ?>
            <?php if ($group['link']): ?><a class="hr-link" style="font-weight:400;font-size:13px" href="<?= hr_e($group['link']) ?>">Open the page to decide →</a><?php endif; ?></h3>
          <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Who</th><th>Request</th><th class="hr-num">Amount</th><th>Waiting</th></tr></thead><tbody>
          <?php foreach ($group['items'] as $item): $age = approvals_age($item['since']); ?>
            <tr>
              <td data-label="Who"><?= hr_e($item['who'] ?? '—') ?></td>
              <td data-label="Request"><?= hr_e($item['what'] ?? '') ?></td>
              <td data-label="Amount" class="hr-num"><?= $item['amount'] !== null ? hr_money($item['amount']) : '' ?></td>
              <td data-label="Waiting"><?= $age >= $escalate ? hr_badge('Overdue') . ' ' : '' ?><?= $age === 0 ? 'Today' : $age . ' day' . ($age === 1 ? '' : 's') ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($group['count'] > count($group['items'])): ?><tr><td colspan="4" class="hr-muted">and <?= $group['count'] - count($group['items']) ?> more on the page</td></tr><?php endif; ?>
          </tbody></table></div>
        <?php endforeach; ?>
      </section>
    <?php endforeach; ?>
    <?php if (!$groups): ?>
      <section class="hr-card"><p class="hr-empty" style="margin:0">Nothing is waiting for your decision.</p></section>
    <?php endif; ?>

    <?php if ($canManage): $all = approvals_delegations(); ?>
    <section class="hr-card">
      <div class="hr-card-title">Backup approvers <small>Everyone's backups. A backup covers while the approver is on approved leave, or between the dates given.</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Approver</th><th>Backup</th><th>When</th><th>Today</th><th></th></tr></thead><tbody>
      <?php foreach ($all as $d): $active = $d['on_leave_until'] || ($d['starts_on'] && $d['starts_on'] <= date('Y-m-d') && $d['ends_on'] >= date('Y-m-d')); ?>
        <tr><td data-label="Approver"><?= hr_e($d['approver_name']) ?><br><small class="hr-muted"><?= hr_e($d['approver_department'] ?? '') ?></small></td>
          <td data-label="Backup"><?= hr_e($d['backup_name']) ?></td>
          <td data-label="When"><?= $d['starts_on'] ? hr_date($d['starts_on']) . ' – ' . hr_date($d['ends_on']) : 'While on approved leave' ?></td>
          <td data-label="Today"><?= $active ? hr_badge('Active') : '<span class="hr-muted">Not covering</span>' ?></td>
          <td data-label=""><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="approver_user_id" value="<?= hr_e($d['approver_user_id']) ?>">
            <button class="ui-action ui-action-delete" name="action" value="remove_backup" data-ui-confirm="Remove this backup approver?" data-ui-confirm-accept="Remove">Remove</button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$all) {
          echo hr_empty(5, 'No backup approvers yet.');
      } ?>
      </tbody></table></div>
      <form method="post" class="hr-inline-form" style="margin-top:12px;flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="action" value="set_backup">
        <select class="hr-input" name="approver_user_id" required aria-label="Approver"><?= hr_options_map(array_column(approvals_approvers(), 'name', 'user_id'), null, true, 'Approver…') ?></select>
        <select class="hr-input" name="backup_user_id" required aria-label="Backup"><?= hr_options_map(array_column(hr_all("SELECT u.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name FROM users u JOIN employees e ON e.user_id = u.user_id WHERE u.is_active = 1 AND e.status IN (1, 2) ORDER BY name"), 'name', 'user_id'), null, true, 'Backup…') ?></select>
        <input class="hr-input" type="date" name="starts_on" aria-label="From (optional)"><input class="hr-input" type="date" name="ends_on" aria-label="To (optional)">
        <button class="ui-button ui-button-secondary" type="submit">Set backup</button>
      </form>
    </section>
    <?php endif; ?>
  </div>

  <aside class="hr-card">
    <div class="hr-card-title">My backup approver</div>
    <?php if (!$isApprover): ?>
      <p class="hr-muted" style="margin:0">You do not approve requests, so you do not need a backup.<?= $coversMe ? ' You are the backup for ' . hr_e(implode(', ', array_column($coversMe, 'name'))) . '.' : '' ?></p>
    <?php else: ?>
      <p class="hr-muted" style="margin-top:0">While you are on approved leave, your backup can approve what is waiting for you. Choose someone in your department, or someone who already approves the same requests company-wide (such as HR).</p>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="set_backup">
        <label class="hr-field"><span>Backup</span><select name="backup_user_id" required>
          <option value="">Choose…</option>
          <?php foreach ($choices as $c): ?><option value="<?= hr_e($c['user_id']) ?>"<?= $mine && $mine['backup_user_id'] === $c['user_id'] ? ' selected' : '' ?>><?= hr_e($c['name'] . ' · ' . ($c['department_name'] ?? '')) ?></option><?php endforeach; ?>
        </select></label>
        <label class="hr-field"><span>Also from (optional)</span><input type="date" name="starts_on" value="<?= hr_e($mine['starts_on'] ?? '') ?>"></label>
        <label class="hr-field"><span>To</span><input type="date" name="ends_on" value="<?= hr_e($mine['ends_on'] ?? '') ?>">
          <small class="hr-muted">For a trip or training that is not leave. Leave both empty to cover only approved leave.</small></label>
        <button class="ui-button ui-button-primary" type="submit"><?= $mine ? 'Change backup' : 'Save backup' ?></button>
      </form>
      <?php if ($mine): ?>
        <form method="post" style="margin-top:8px"><?= hr_csrf_field() ?><button class="ui-action ui-action-delete" name="action" value="remove_backup" data-ui-confirm="Remove your backup approver?" data-ui-confirm-accept="Remove">Remove my backup</button></form>
      <?php endif; ?>
      <?php if ($coversMe): ?><p class="hr-muted">You are the backup for <?= hr_e(implode(', ', array_column($coversMe, 'name'))) ?>.</p><?php endif; ?>
    <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
