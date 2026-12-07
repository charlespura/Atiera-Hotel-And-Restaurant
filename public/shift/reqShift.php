<?php
/**
 * HR3 Shift requests (schedule.request, own scope). The rules live in app/Support/hr3/shift_requests.php:
 *   change of rest day, swap with a co-worker (the co-worker accepts first, then the manager), extra shift.
 *   An employee files for themselves; an approver (schedule.manage, department or all) files for someone in their
 *   department, and approves or rejects pending requests there, never their own. An approval changes the schedule
 *   once. Requests are cancelled while pending, never deleted. Tabs: mine, to approve, all of my scope.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once __DIR__ . '/../../app/Support/hr3/shift_requests.php';
require_once APP_ROOT . '/app/Support/fin.php'; // erp_tabs(), erp_stat()
hr_require_any('schedule.request', 'schedule.manage');

$me = (string) ($_SESSION['employee_id'] ?? '');
$isApprover = hr_scope_at_least('schedule.manage', 'department');
$typeLabels = ['day_off' => 'Change of rest day', 'swap' => 'Swap with a co-worker', 'extra_shift' => 'Extra shift'];
$typeLabel = static fn ($t): string => $typeLabels[hr3sr_type((string) $t)] ?? ucwords(str_replace('_', ' ', (string) $t));

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('request_id');
    $result = null;
    if ($action === 'file') {
        $result = hr3sr_file([
            'employee_id' => $isApprover ? hr_in('employee_id', $me) : $me,
            'request_type' => hr_in('request_type'), 'request_date' => hr_in('request_date'),
            'other_date' => hr_in('other_date'), 'shift_id' => hr_in('shift_id'),
            'swap_employee_id' => hr_in('swap_employee_id'), 'notes' => mb_substr(hr_in('notes'), 0, 1000),
        ]);
    } elseif ($action === 'approve' || $action === 'reject') {
        $result = hr3sr_decide($id, $action === 'approve', mb_substr(hr_in('review_note'), 0, 500));
    } elseif ($action === 'peer_accept' || $action === 'peer_decline') {
        $result = hr3sr_peer($id, $action === 'peer_accept');
    } elseif ($action === 'cancel') {
        // One request, or the ones ticked in the list (pending only; decided ones stay for the record).
        $ids = array_values(array_filter(array_map('strval', (array) ($_POST['request_ids'] ?? [$id]))));
        $done = 0;
        $last = '';
        foreach ($ids as $one) {
            $r = hr3sr_cancel($one);
            $done += $r['ok'] ? 1 : 0;
            $last = $r['message'];
        }
        $result = ['ok' => $done > 0, 'message' => $done > 1 ? "$done requests cancelled." : ($last ?: 'Nothing was cancelled.')];
    }
    if ($result) {
        hr_flash($result['ok'] ? 'success' : 'warning', $result['message'] . (!empty($result['warnings']) ? ' ' . implode(' ', (array) $result['warnings']) : ''));
    }
    hr_redirect(hr_in('back') === 'list' || $id === '' || $action === 'file' ? hr_self(['tab' => hr_in('tab') ?: null]) : hr_self(['id' => $id]));
}

$select = "SELECT r.*, rt.type_name AS request_type, rt.behavior_key AS request_behavior, rs.status_name AS status, s.shift_code, s.name AS shift_name, s.start_time, s.end_time,
                  CONCAT(e.first_name, ' ', e.last_name) AS employee_name, d.name AS department, e.department_id,
                  CONCAT(w.first_name, ' ', w.last_name) AS swap_name
             FROM employee_shift_requests r
             JOIN employees e ON e.employee_id = r.employee_id
             LEFT JOIN departments d ON d.department_id = e.department_id
             LEFT JOIN employees w ON w.employee_id = r.swap_employee_id
             LEFT JOIN shifts s ON s.shift_id = r.shift_id
             LEFT JOIN request_types rt ON rt.type_id = r.request_type_id
             LEFT JOIN request_statuses rs ON rs.status_id = r.status_id";
[$scopeSql, $scopeParams] = hr_scope_filter('schedule.manage', 'e');
$visible = static function (array $r) use ($me, $isApprover): bool {
    return (string) $r['employee_id'] === $me || (string) ($r['swap_employee_id'] ?? '') === $me || ($isApprover && hr_can('schedule.manage', hr_target($r)));
};
$detail = static function (array $r): string {
    $parts = [];
    if (!empty($r['other_date'])) {
        $parts[] = 'Works instead on ' . hr_date($r['other_date']);
    }
    if (!empty($r['swap_employee_id'])) {
        $parts[] = 'Swap with ' . ($r['swap_name'] ?: 'co-worker') . ' (' . strtolower((string) $r['peer_status']) . ')';
    }
    return implode(' · ', $parts);
};
$shiftText = static fn (array $r): string => $r['shift_id'] ? $r['shift_code'] . ' ' . $r['shift_name'] . ' (' . date('g:i A', strtotime($r['start_time'])) . ' – ' . date('g:i A', strtotime($r['end_time'])) . ')' : '—';
$waitsForPeer = static fn (array $r): bool => hr3sr_type((string) $r['request_type'], $r['request_behavior'] ?? null) === 'swap' && $r['peer_status'] !== 'Accepted';

$view = null;
if (hr_get('id') !== '') {
    $view = hr_one("$select WHERE r.request_id = ?", [hr_get('id')]);
    if (!$view || !$visible($view)) {
        hr_forbidden();
    }
}

$mine = hr_all("$select WHERE r.employee_id = ? OR r.swap_employee_id = ? ORDER BY r.created_at DESC", [$me, $me]);
$scoped = $isApprover ? hr_all("$select WHERE $scopeSql ORDER BY r.created_at DESC", $scopeParams) : [];
$toApprove = array_values(array_filter($scoped, static fn ($r) => $r['status'] === 'pending' && (string) $r['employee_id'] !== $me));
$tabs = ['mine' => ['My requests', count($mine)]];
if ($isApprover) {
    $tabs['approve'] = ['To approve', count($toApprove)];
    $tabs['all'] = ['All requests', null];
}
$tab = erp_current_tab($tabs);
$rows = ['mine' => $mine, 'approve' => $toApprove, 'all' => $scoped][$tab];
$statBase = $isApprover ? $scoped : $mine;
$count = static fn (string $s): int => count(array_filter($statBase, static fn ($r) => $r['status'] === $s));

$requestTypes = hr_all('SELECT type_name, behavior_key FROM request_types WHERE is_active = 1 ORDER BY type_name');
$shifts = hr_all('SELECT shift_id, shift_code, name AS shift_name, start_time, end_time FROM shifts WHERE is_active = 1 ORDER BY start_time');
$coworkers = hr_all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees
                      WHERE status IN (1, 2) AND department_id = (SELECT department_id FROM employees WHERE employee_id = ?) AND employee_id <> ?
                      ORDER BY first_name", [$me, $me]);
$actions = static function (array $r, string $back = '') use ($me, $isApprover, $waitsForPeer): string {
    $id = hr_e($r['request_id']);
    $hidden = hr_csrf_field() . '<input type="hidden" name="request_id" value="' . $id . '">' . ($back !== '' ? '<input type="hidden" name="back" value="list"><input type="hidden" name="tab" value="' . hr_e($back) . '">' : '');
    $html = '';
    if ($r['status'] !== 'pending') {
        return '';
    }
    if ((string) ($r['swap_employee_id'] ?? '') === $me && $r['peer_status'] === 'Pending') {
        $html .= '<form method="post" class="hr-inline-form">' . $hidden
            . '<button class="ui-action ui-action-approve" type="submit" name="action" value="peer_accept">Accept swap</button>'
            . '<button class="ui-action ui-action-reject" type="submit" name="action" value="peer_decline">Decline</button></form>';
    }
    if ($isApprover && (string) $r['employee_id'] !== $me && hr_can('schedule.manage', hr_target($r))) {
        $html .= $waitsForPeer($r) ? hr_badge('Waiting for co-worker')
            : '<form method="post" class="hr-inline-form" style="flex-wrap:wrap">' . $hidden
                . '<input class="hr-input" name="review_note" maxlength="500" placeholder="Note (optional)" aria-label="Note for this decision" style="max-width:160px">'
                . '<button class="ui-action ui-action-approve" type="submit" name="action" value="approve">Approve</button>'
                . '<button class="ui-action ui-action-reject" type="submit" name="action" value="reject">Reject</button></form>';
    }
    if ((string) $r['employee_id'] === $me || ($isApprover && hr_can('schedule.manage', hr_target($r)))) {
        $html .= '<form method="post" class="hr-inline-form">' . $hidden . '<input type="hidden" name="action" value="cancel">'
            . '<button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Cancel this request?" data-ui-confirm-message="The pending request of '
            . hr_e($r['employee_name']) . ' for ' . hr_e(hr_date($r['request_date'])) . ' will be cancelled." data-ui-confirm-accept="Cancel request">Cancel</button></form>';
    }
    return $html;
};
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Shift requests'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and schedule', 'shift'); ?>

<?php if ($view): $acts = $actions($view); ?>
<div class="hr-split">
  <section class="hr-card">
    <div class="hr-card-title"><?= hr_e($typeLabel($view['request_type'])) ?> · <?= hr_e($view['employee_name']) ?> <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Back to shift requests</a></small></div>
    <dl class="hr-kv">
      <dt>Status</dt><dd><?= hr_badge(ucfirst((string) $view['status'])) ?></dd>
      <dt>Employee</dt><dd><?= hr_e($view['employee_name']) ?><?= $view['department'] ? ' · ' . hr_e($view['department']) : '' ?></dd>
      <dt>Request date</dt><dd><?= hr_e(hr_date($view['request_date'])) ?> (<?= date('l', strtotime($view['request_date'])) ?>)</dd>
      <dt>Type</dt><dd><?= hr_e($typeLabel($view['request_type'])) ?></dd>
      <dt>Shift</dt><dd><?= hr_e($shiftText($view)) ?></dd>
      <?php if ($detail($view) !== ''): ?><dt>Details</dt><dd><?= hr_e($detail($view)) ?></dd><?php endif; ?>
      <dt>Notes</dt><dd><?= hr_e($view['notes'] ?: '—') ?></dd>
      <dt>Submitted</dt><dd><?= hr_e(hr_datetime($view['created_at'])) ?></dd>
      <?php if (!empty($view['approved_at'])): ?><dt>Decided</dt><dd><?= hr_e(hr_datetime($view['approved_at'])) ?></dd><?php endif; ?>
      <?php if (!empty($view['review_note'])): ?><dt>Decision note</dt><dd><?= hr_e($view['review_note']) ?></dd><?php endif; ?>
    </dl>
  </section>
  <aside class="hr-card">
    <div class="hr-card-title">Decision</div>
    <?php if ($acts !== ''): ?><div class="hr-actions"><?= $acts ?></div>
    <?php else: ?><p class="hr-muted" style="margin:0"><?= $view['status'] === 'pending' ? 'Waiting for the approver.' : 'This request was ' . hr_e($view['status']) . '. Decided requests are kept for the record.' ?></p><?php endif; ?>
  </aside>
</div>
<?php else: ?>

<div class="hr-grid hr-grid-3">
  <?= erp_stat('Pending', (string) $count('pending'), $isApprover ? 'Waiting for a decision' : 'Your requests in review') ?>
  <?= erp_stat('Approved', (string) $count('approved'), 'Applied to the schedule') ?>
  <?= erp_stat('Rejected', (string) $count('rejected'), 'Kept for the record') ?>
</div>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title"><?= hr_e($tabs[$tab][0]) ?>
      <?php if ($tab !== 'mine'): ?><small><button class="ui-action ui-action-delete" type="submit" form="bulkCancel" data-ui-confirm="Cancel the ticked requests?" data-ui-confirm-message="Ticked pending requests are cancelled. Decided requests are kept for the record." data-ui-confirm-accept="Cancel requests">Cancel ticked</button></small><?php endif; ?></div>
    <?= erp_tabs($tabs, $tab) ?>
    <?php if ($tab !== 'mine'): ?><form method="post" id="bulkCancel"><?= hr_csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="back" value="list"><input type="hidden" name="tab" value="<?= hr_e($tab) ?>"></form><?php endif; ?>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr>
      <?php if ($tab !== 'mine'): ?><th></th><?php endif; ?><th>Employee</th><th>Request date</th><th>Type</th><th>Shift</th><th>Details</th><th>Status</th><th>Submitted</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <?php if ($tab !== 'mine'): ?><td data-label=""><?php if ($r['status'] === 'pending'): ?><input type="checkbox" name="request_ids[]" form="bulkCancel" value="<?= hr_e($r['request_id']) ?>" aria-label="Tick the request of <?= hr_e($r['employee_name']) ?>"><?php endif; ?></td><?php endif; ?>
        <td data-label="Employee"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $r['request_id']])) ?>"><strong><?= hr_e($r['employee_name']) ?></strong></a><?= $r['department'] ? '<br><small class="hr-muted">' . hr_e($r['department']) . '</small>' : '' ?></td>
        <td data-label="Request date" data-order="<?= hr_e($r['request_date']) ?>"><?= hr_e(hr_date($r['request_date'])) ?><br><small class="hr-muted"><?= date('l', strtotime($r['request_date'])) ?></small></td>
        <td data-label="Type"><?= hr_e($typeLabel($r['request_type'])) ?></td>
        <td data-label="Shift"><?= hr_e($shiftText($r)) ?></td>
        <td data-label="Details"><?= hr_e(trim($detail($r) . ($r['notes'] ? ' · ' . $r['notes'] : ''), ' ·') ?: '—') ?><?= $r['review_note'] ? '<br><small class="hr-muted">Note: ' . hr_e($r['review_note']) . '</small>' : '' ?></td>
        <td data-label="Status"><?= hr_badge(ucfirst((string) $r['status'])) ?></td>
        <td data-label="Submitted" data-order="<?= hr_e($r['created_at']) ?>"><?= hr_e(hr_datetime($r['created_at'])) ?></td>
        <td data-label=""><div class="hr-actions"><?= $actions($r, $tab) ?></div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows) {
        echo hr_empty($tab !== 'mine' ? 9 : 8, $tab === 'approve' ? 'Nothing waiting for your decision.' : 'No shift requests yet.');
    } ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
    <div class="hr-card-title">New shift request <small>Swaps need the co-worker's OK first</small></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="file">
      <?php if ($isApprover): ?>
        <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_employee_options('schedule.manage', $me) ?></select></label>
      <?php endif; ?>
      <div class="hr-form-row">
        <label class="hr-field"><span>Request date</span><input type="date" name="request_date" required></label>
        <label class="hr-field"><span>Request type<?php if (hr_scope_at_least('schedule.manage', 'department')): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=shift_request_type')) ?>">Manage types</a><?php endif; ?></span><select name="request_type" required><option value="">Select type</option>
          <?php foreach ($requestTypes as $t): ?><option value="<?= hr_e($t['type_name']) ?>"><?= hr_e($typeLabel($t['type_name'])) ?></option><?php endforeach; ?></select></label>
      </div>
      <label class="hr-field"><span>Shift (extra shift, or the day worked instead)</span><select name="shift_id"><option value="">No shift</option>
        <?php foreach ($shifts as $s): ?><option value="<?= hr_e($s['shift_id']) ?>"><?= hr_e($shiftText($s)) ?></option><?php endforeach; ?></select></label>
      <label class="hr-field"><span>Work instead on (change of rest day, same week)</span><input type="date" name="other_date" min="<?= date('Y-m-d') ?>"></label>
      <label class="hr-field"><span>Swap with (swap only)</span><select name="swap_employee_id"><option value="">Select co-worker</option>
        <?php foreach ($coworkers as $c): ?><option value="<?= hr_e($c['employee_id']) ?>"><?= hr_e($c['name']) ?></option><?php endforeach; ?></select></label>
      <label class="hr-field"><span>Notes</span><textarea name="notes" rows="2" maxlength="1000" placeholder="Reason or details for the approver"></textarea></label>
      <p class="hr-muted" style="margin:0">To be absent without working another day, file leave instead.<?= $isApprover ? ' A request you file for someone else is approved at once.' : '' ?></p>
      <button class="ui-button ui-button-primary" type="submit">Submit request</button>
    </form>
  </aside>
</div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
