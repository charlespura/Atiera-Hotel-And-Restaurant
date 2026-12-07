<?php
/**
 * hr3/leave/assign-leave.php, drawn by app/Http/Controllers/Hr3/Leave/AssignLeaveController.php.
 *
 * Values from the controller: $isApprover, $me, $myBalances, $requests, $showForm, $stats, $tab, $tabs, $typeOptions, $view.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($view ? 'Leave request #' . (int) $view['leave_request_id'] : 'Leave requests'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Leave management', 'leave'); ?>

<?php if ($view): ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self($mine ? [] : ['tab' => $view['status'] === 'Pending' ? 'approve' : 'all'])) ?>">← Leave requests</a></p>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($view['leave_name']) ?> <?= hr_badge($view['status']) ?></span>
        <small>#<?= (int) $view['leave_request_id'] ?> · <?= hr_e($view['employee_name']) ?></small></div>
      <?php foreach ($warnings as $warning): ?><div class="hr-alert hr-alert-warning"><?= hr_e($warning) ?></div><?php endforeach; ?>
      <dl class="hr-kv">
        <dt>Employee</dt><dd><?= hr_e($view['employee_name']) ?> <small class="hr-muted"><?= hr_e($view['department_name'] ?? '') ?></small></dd>
        <dt>Dates</dt><dd><?= hr_e(hr3n_dates_text($view['start_date'], $view['end_date'])) ?></dd>
        <dt>Days</dt><dd><?= $view['days_text'] ?> work day(s)<?= $view['half_day'] ? ' · half day, ' . ($view['half_day'] === 'AM' ? 'morning' : 'afternoon') : '' ?></dd>
        <dt>Reason</dt><dd><?= hr_e($view['reason'] ?: '—') ?></dd>
        <dt>Attachment</dt><dd><?= $view['attachment'] ? '<a class="hr-link" href="' . hr_e(hr3_file_url('leave', (string) $view['leave_request_id'])) . '" target="_blank" rel="noopener">View attachment</a>' : 'None' ?></dd>
        <?php if ($view['review_note']): ?><dt>Approver's note</dt><dd><?= hr_e($view['review_note']) ?></dd><?php endif; ?>
        <?php if ($view['cancel_reason']): ?><dt>Cancelled because</dt><dd><?= hr_e($view['cancel_reason']) ?></dd><?php endif; ?>
      </dl>
      <ol class="hr-timeline" style="display:flex;gap:24px;flex-wrap:wrap;margin-top:12px">
        <li style="border:0">Filed <time><?= hr_datetime($view['created_at']) ?></time></li>
        <li style="border:0"><?= $view['status'] === 'Rejected' ? 'Rejected' : 'Approved' ?> <time><?= $view['approved_date'] ? hr_e($view['approver_name'] ?? '') . ' · ' . hr_datetime($view['approved_date']) : ($view['status'] === 'Pending' ? 'waiting' : '—') ?></time></li>
        <?php if ($view['status'] === 'Cancelled'): ?><li style="border:0">Cancelled <time><?= hr_e($view['canceller_name'] ?? '') ?> · <?= hr_datetime($view['cancelled_at']) ?></time></li><?php endif; ?>
      </ol>
    </section>

    <aside class="hr-card">
      <?php if ($canDecide): ?>
        <div class="hr-card-title">Decision</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="leave_request_id" value="<?= (int) $view['leave_request_id'] ?>">
          <label class="hr-field"><span>Note (shown to the employee)</span><textarea name="review_note" rows="2" maxlength="500"></textarea></label>
          <p class="hr-muted" style="margin:0">Approving checks the days and the balance again and takes the days from the <?= (int) ($view['balance_year'] ?: substr($view['start_date'], 0, 4)) ?> balance.</p>
          <div class="hr-actions"><button class="ui-button ui-button-primary" name="action" value="approve">Approve</button>
            <button class="ui-button ui-button-secondary" name="action" value="reject">Reject</button></div>
        </form>
      <?php else: ?>
        <div class="hr-card-title">Status</div>
        <p class="hr-muted"><?= hr_e(match ($view['status']) {
            'Pending' => $mine ? 'Waiting for your approver.' : 'Waiting for the approver of ' . ($view['department_name'] ?? 'the department') . '.',
            'Approved' => 'Approved. The days are on the timesheet as leave.',
            'Rejected' => 'Rejected. No days were taken from the balance.',
            default => 'Cancelled. Approved days went back to the balance.'
        }) ?></p>
      <?php endif; ?>
      <?php if ($canCancel): ?>
        <form method="post" class="hr-form" style="margin-top:16px"><?= hr_csrf_field() ?><input type="hidden" name="leave_request_id" value="<?= (int) $view['leave_request_id'] ?>">
          <label class="hr-field"><span>Reason for cancelling<?= $view['status'] === 'Approved' ? '' : ' (optional)' ?></span>
            <input name="cancel_reason" maxlength="500"<?= $view['status'] === 'Approved' ? ' required' : '' ?>></label>
          <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel this leave?"
            data-ui-confirm-message="The request is kept for the record. Approved days go back to the balance, its timesheet days are removed and absences it covered become unexcused again."
            data-ui-confirm-accept="Cancel leave">Cancel leave</button>
        </form>
      <?php endif; ?>
    </aside>
  </div>

<?php else: ?>
  <?php if ($isApprover): ?>
  <div class="hr-grid hr-grid-3">
    <?= erp_stat('Employees', (string) $stats['employees'], hr_scope('leave.approve') === 'all' ? 'Active, all departments' : 'Active, your department') ?>
    <?= erp_stat('Leave requests', (string) $stats['total']) ?>
    <?= erp_stat('Pending', (string) $stats['pending'], 'Waiting for a decision') ?>
    <?= erp_stat('Approved', (string) $stats['approved']) ?>
    <?= erp_stat('Rejected', (string) $stats['rejected']) ?>
    <?= erp_stat('Upcoming', (string) $stats['upcoming'], 'Approved, from today') ?>
  </div>
  <?php endif; ?>

  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title">Leave requests <small>Only work days count; rest days and holidays do not</small></div>
      <?= erp_tabs($tabs, $tab) ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Request</th><?= $tab !== 'mine' ? '<th>Employee</th>' : '' ?><th>Dates</th><th class="hr-num">Days</th><th>Status</th><th>Approved by</th><th></th></tr></thead><tbody>
      <?php foreach ($requests as $r): ?>
        <tr>
          <td data-label="Request"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $r['leave_request_id']])) ?>"><strong><?= hr_e($r['leave_name']) ?></strong></a>
            <br><small class="hr-muted">#<?= (int) $r['leave_request_id'] ?> · filed <?= hr_date($r['created_at']) ?><?= $r['attachment'] ? ' · attachment' : '' ?></small></td>
          <?php if ($tab !== 'mine'): ?><td data-label="Employee"><?= hr_e($r['employee_name']) ?><br><small class="hr-muted"><?= hr_e($r['department_name'] ?? '') ?></small></td><?php endif; ?>
          <td data-label="Dates"><?= hr_e(hr3n_dates_text($r['start_date'], $r['end_date'])) ?>
            <?php /* The approver sees blackout dates and short staffing before deciding (hr3_leave_coverage()). */ ?>
            <?php foreach ($r['coverage'] as $coverageWarning): ?>
              <br><small style="color:var(--warning-text)">⚠ <?= hr_e($coverageWarning) ?></small>
            <?php endforeach; ?></td>
          <td data-label="Days" class="hr-num"><?= $r['days_text'] ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?><?= $r['review_note'] || $r['cancel_reason'] ? '<br><small class="hr-muted">' . hr_e($r['cancel_reason'] ?: $r['review_note']) . '</small>' : '' ?></td>
          <td data-label="Approved by"><?= hr_e($r['approver_name'] ?: '—') ?></td>
          <td data-label="">
            <?php if ($tab === 'approve' && hr3_can_decide('leave.approve', $r)): ?>
              <form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="leave_request_id" value="<?= (int) $r['leave_request_id'] ?>">
                <input type="hidden" name="back" value="list"><input type="hidden" name="tab" value="approve">
                <input class="hr-input" name="review_note" maxlength="500" placeholder="Note" aria-label="Note for <?= hr_e($r['employee_name']) ?>">
                <button class="ui-action ui-action-approve" name="action" value="approve">Approve</button>
                <button class="ui-action ui-action-reject" name="action" value="reject">Reject</button>
              </form>
            <?php else: ?><a class="ui-action ui-action-view" href="<?= hr_e(hr_self(['id' => $r['leave_request_id']])) ?>">Open</a><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$requests) {
          echo hr_empty($tab !== 'mine' ? 7 : 6, $tab === 'approve' ? 'Nothing waiting for you.' : 'No leave requests yet.');
      } ?>
      </tbody></table></div>
    </section>

    <aside>
      <?php if ($showForm): ?>
      <section class="hr-card">
        <div class="hr-card-title">File leave <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Close</a></small></div>
        <form method="post" enctype="multipart/form-data" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="file">
          <?php if ($isApprover): ?>
            <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= $employeeOptions ?></select>
              <small class="hr-muted">Leave you file for someone in your department is approved at once. Your own leave goes to your approver.</small></label>
          <?php endif; ?>
          <label class="hr-field"><span>Leave type<?php if (hr_scope_at_least('leave.approve', 'department')): ?> · <a class="hr-link" href="<?= hr_e(app_url('/hr3/leave/leave-type.php')) ?>">Manage types</a><?php endif; ?></span><select name="leave_type_id" required><?= hr_options_map($typeOptions, null, true, 'Select type…') ?></select>
            <?php if (!$typeOptions): ?><small class="hr-muted">You have no leave available to file. HR gives leave balances.</small><?php endif; ?></label>
          <div class="hr-form-row">
            <label class="hr-field"><span>From</span><input type="date" name="start_date" required></label>
            <label class="hr-field"><span>To</span><input type="date" name="end_date" required></label>
          </div>
          <label class="hr-field"><span>Duration</span><select name="half_day"><?= hr_options_map(['' => 'Full day(s)', 'AM' => 'Half day: morning (0.5 day, start date only)', 'PM' => 'Half day: afternoon (0.5 day, start date only)']) ?></select></label>
          <label class="hr-field"><span>Reason</span><textarea name="reason" rows="2" maxlength="1000"></textarea></label>
          <label class="hr-field"><span>Attachment (optional)</span><input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png">
            <small class="hr-muted">PDF, JPG or PNG up to 5 MB, for example a medical certificate. Some leave types need one.</small></label>
          <button class="ui-button ui-button-primary" type="submit">File leave</button>
        </form>
      </section>
      <?php endif; ?>

      <?php if ($myBalances): ?>
      <section class="hr-card">
        <div class="hr-card-title">My <?= date('Y') ?> balance <?php if (hr_can('leave.view')): ?><small><a class="hr-link" href="<?= hr_e(app_url('/hr3/leave/leave-balance.php')) ?>">Details</a></small><?php endif; ?></div>
        <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Leave type</th><th class="hr-num">Left</th><th class="hr-num">Of</th></tr></thead><tbody>
        <?php foreach ($myBalances as $b): ?>
          <tr><td data-label="Leave type"><?= hr_e($b['leave_name']) ?></td><td data-label="Left" class="hr-num"><strong><?= hr3_num((float) $b['total_days'] - (float) $b['used_days']) ?></strong></td>
            <td data-label="Of" class="hr-num"><?= hr3_num((float) $b['total_days']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      </section>
      <?php endif; ?>

      <?php if (!$showForm): ?>
      <section class="hr-card">
        <div class="hr-card-title">How leave works</div>
        <ol class="hr-timeline">
          <li>File leave with the dates, and an attachment when the leave type needs one.</li>
          <li>Your department's approver approves or rejects it and sees who else is off those days.</li>
          <li>Approved leave takes the days from your balance and shows on your timesheet.</li>
          <li>Cancel pending leave any time, or approved leave before it starts; the days come back.</li>
        </ol>
        <a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['new' => 1])) ?>">+ File leave</a>
      </section>
      <?php endif; ?>
    </aside>
  </div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
