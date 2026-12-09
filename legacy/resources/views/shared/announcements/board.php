<?php
/**
 * shared/announcements/board.php, drawn by app/Http/Controllers/Shared/Announcements/BoardController.php.
 *
 * Values from the controller: $acks, $audience, $departments, $feed, $manageScope, $managed, $report.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($report ? 'Acknowledgments' : 'Announcements'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Announcements', 'announcements'); ?>

<?php if ($report): $acked = count(array_intersect_key($acks, array_column($audience, null, 'employee_id'))); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Announcements</a></p>
  <section class="hr-card">
    <div class="hr-card-title"><?= hr_e($report['title']) ?> <small><?= $acked ?> of <?= count($audience) ?> acknowledged · <?= hr_e($report['department_id'] ? 'department' : 'everyone') ?></small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Department</th><th>Read and acknowledged</th></tr></thead><tbody>
    <?php foreach ($audience as $p): ?>
      <tr><td data-label="Employee"><?= hr_e($p['name']) ?></td><td data-label="Department"><?= hr_e($p['department_name'] ?? '—') ?></td>
        <td data-label="Acknowledged"><?= isset($acks[$p['employee_id']]) ? hr_badge('Acknowledged') . ' ' . hr_datetime($acks[$p['employee_id']]) : hr_badge('Pending') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$audience) {
        echo hr_empty(3, 'No active employees in this audience.');
    } ?>
    </tbody></table></div>
  </section>
<?php else: ?>

<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="hr-card-title">For you <small><?= count(array_filter($feed, static fn ($a) => $a['requires_ack'] && !$a['acknowledged_at'])) ?> to acknowledge</small></div>
      <?php foreach ($feed as $a): $pending = $a['requires_ack'] && !$a['acknowledged_at']; ?>
        <article class="hr-card" style="box-shadow:none;margin-top:12px<?= $pending ? ';border-color:var(--accent)' : '' ?>">
          <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between">
            <h2 style="margin:0;font-size:17px;font-weight:700"><?= hr_e($a['title']) ?></h2>
            <span><?= hr_badge($a['category']) ?> <?= $pending ? hr_badge('Pending') : '' ?></span>
          </div>
          <p class="hr-muted" style="margin:4px 0 10px"><?= hr_e($a['posted_by_name']) ?> · <?= hr_datetime($a['published_at']) ?> · <?= hr_e($a['department_name'] ?? 'Everyone') ?><?= $a['expires_on'] ? ' · until ' . hr_date($a['expires_on']) : '' ?></p>
          <div class="careers-prose"><?= hr_e($a['body']) ?></div>
          <div class="hr-actions" style="margin-top:12px">
            <?php if ($a['attachment_path']): ?><a class="ui-action ui-action-view" href="<?= hr_e(hr_self(['file' => $a['announcement_id']])) ?>" data-native-navigation target="_blank" rel="noopener">Open attachment (PDF)</a><?php endif; ?>
            <?php if ($pending): ?>
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="ack"><input type="hidden" name="announcement_id" value="<?= hr_e($a['announcement_id']) ?>">
                <button class="ui-button ui-button-primary" type="submit">I have read and understood this</button></form>
            <?php elseif ($a['acknowledged_at']): ?>
              <span class="hr-muted">You acknowledged this on <?= hr_datetime($a['acknowledged_at']) ?>.</span>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
      <?php if (!$feed): ?><p class="hr-muted">No announcements right now.</p><?php endif; ?>
    </section>

    <?php if ($manageScope): ?>
    <section class="hr-card">
      <div class="hr-card-title">Posted <small><?= $manageScope === 'all' ? 'all announcements' : 'your department' ?></small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Title</th><th>For</th><th>Posted</th><th>Acknowledged</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($managed as $a): ?>
        <tr>
          <td data-label="Title"><?= hr_e($a['title']) ?><br><small class="hr-muted"><?= hr_e($a['category']) ?> · <?= hr_e($a['posted_by_name']) ?></small></td>
          <td data-label="For"><?= hr_e($a['department_name'] ?? 'Everyone') ?></td>
          <td data-label="Posted"><?= hr_date($a['published_at']) ?></td>
          <td data-label="Acknowledged"><?= $a['requires_ack'] ? (int) $a['acks'] . ' of ' . (int) $a['audience'] : '<span class="hr-muted">Not required</span>' ?></td>
          <td data-label="Status"><?= hr_badge($a['status']) ?></td>
          <td data-label="">
            <?php if ($a['requires_ack']): ?><a class="ui-action ui-action-view" href="<?= hr_e(hr_self(['report' => $a['announcement_id']])) ?>">Who read it</a><?php endif; ?>
            <?php if ($a['status'] === 'Published'): ?>
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="archive"><input type="hidden" name="announcement_id" value="<?= hr_e($a['announcement_id']) ?>">
                <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Archive this announcement?" data-ui-confirm-message="Employees will no longer see it. Acknowledgments are kept." data-ui-confirm-accept="Archive">Archive</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$managed) {
          echo hr_empty(6, 'Nothing posted yet.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

  <?php if ($manageScope): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Post an announcement or policy</div>
    <form method="post" enctype="multipart/form-data" class="hr-form announcement-post-form" data-native-navigation><?= hr_csrf_field() ?><input type="hidden" name="action" value="post">
      <label class="hr-field"><span>Title</span><input name="title" required maxlength="200"></label>
      <div class="hr-field">
        <div class="announcement-type-heading">
          <label class="hr-label" for="announcementCategory">Type</label>
          <?php if (hr_scope('announcement.manage') === 'all'): ?><a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=announcement_category')) ?>">Manage types</a><?php endif; ?>
        </div>
        <select id="announcementCategory" name="category"><?= hr_options(hr_configurable_type_values('announcement_category'), 'Announcement') ?></select>
      </div>
      <label class="hr-field"><span>For</span>
        <?php if ($manageScope === 'all'): ?><select name="department_id"><?= hr_options_map(['' => 'Everyone'] + $departments, '') ?></select>
        <?php else: ?><input value="My department only" disabled><?php endif; ?></label>
      <label class="hr-field"><span>Show until (optional)</span><input type="date" name="expires_on" min="<?= date('Y-m-d') ?>"></label>
      <label class="hr-field"><span>Message</span><textarea name="body" rows="5" required maxlength="20000"></textarea></label>
      <label class="hr-field"><span>Attachment (optional)</span><input type="file" name="attachment" accept=".pdf"><small class="hr-muted">PDF, up to 5 MB. For example the full policy.</small></label>
      <label class="hr-check"><input type="checkbox" name="requires_ack" value="1"><span>Employees must click "I have read this" (use for policies)</span></label>
      <button class="ui-button ui-button-primary" type="submit">Post and notify</button>
    </form>
  </aside>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
