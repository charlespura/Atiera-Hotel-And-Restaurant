<?php
/**
 * adm/administrative/visitors.php, drawn by app/Http/Controllers/Adm/Administrative/VisitorsController.php.
 *
 * Values from the controller: $board, $canManage, $date, $hosts, $inside, $log, $mine, $q, $time.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Visitors | Visitor log'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Visitors | Visitor log', 'adm_visitors'); ?>

<div class="hr-split hr-split-form">
  <div>
    <?php if ($canManage): ?>
    <section class="hr-card">
      <div class="hr-card-title"><span>Front desk <small><?= $inside ?> inside now</small></span>
        <form method="get" class="hr-inline-form"><label class="hr-muted">Day <input class="hr-input" type="date" name="date" value="<?= hr_e($date) ?>" onchange="this.form.submit()"></label></form></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Visitor</th><th>Host and purpose</th><th>Expected</th><th>In / out</th><th>Status</th><th>Front desk</th></tr></thead><tbody>
      <?php foreach ($board as $v): ?>
        <tr>
          <td data-label="Visitor"><strong><?= hr_e($v['visitor_name']) ?></strong><br><small class="hr-muted"><?= hr_e($v['company'] ?? '') ?><?= $v['source'] === 'Interview' ? ' · interview' : '' ?></small></td>
          <td data-label="Host"><?= hr_e($v['host_name']) ?><br><small class="hr-muted"><?= hr_e($v['purpose']) ?></small></td>
          <td data-label="Expected"><?= hr_date($v['expected_at'], 'M j') ?> <?= $time($v['expected_at']) ?></td>
          <td data-label="In / out"><?= $time($v['checked_in_at']) ?> – <?= $time($v['checked_out_at']) ?><?= $v['badge_no'] ? '<br><small class="hr-muted">Badge ' . hr_e($v['badge_no']) . ($v['id_type'] ? ' · ' . hr_e($v['id_type']) : '') . '</small>' : '' ?></td>
          <td data-label="Status"><?= hr_badge($v['status']) ?></td>
          <td data-label="Front desk">
            <?php if ($v['status'] === 'Expected'): ?>
              <form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="visit_id" value="<?= hr_e($v['visit_id']) ?>"><input type="hidden" name="date" value="<?= hr_e($date) ?>">
                <input class="hr-input" name="badge_no" maxlength="20" placeholder="Badge no." style="width:100px" aria-label="Badge number">
                <select class="hr-input" name="id_type" aria-label="ID shown"><?= hr_options(hr_configurable_type_values('visitor_id_type'), null, true, 'ID shown…') ?></select>
                <button class="ui-action ui-action-approve" name="action" value="check_in">Check in</button>
                <button class="ui-action ui-action-delete" name="action" value="cancel">Cancel</button></form>
            <?php elseif ($v['status'] === 'Inside'): ?>
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="visit_id" value="<?= hr_e($v['visit_id']) ?>"><input type="hidden" name="date" value="<?= hr_e($date) ?>">
                <button class="ui-action" name="action" value="check_out">Check out</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$board) {
          echo hr_empty(6, 'No visitors expected this day.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <section class="hr-card">
      <div class="hr-card-title">My visitors <small>You are the host · last 30 days and upcoming</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Visitor</th><th>Purpose</th><th>Expected</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($mine as $v): ?>
        <tr><td data-label="Visitor"><?= hr_e($v['visitor_name']) ?><br><small class="hr-muted"><?= hr_e($v['company'] ?? '') ?></small></td><td data-label="Purpose"><?= hr_e($v['purpose']) ?></td>
          <td data-label="Expected"><?= hr_datetime($v['expected_at']) ?></td><td data-label="Status"><?= hr_badge($v['status']) ?></td>
          <td data-label=""><?php if ($v['status'] === 'Expected'): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="visit_id" value="<?= hr_e($v['visit_id']) ?>">
            <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel this visit?" data-ui-confirm-accept="Cancel visit">Cancel</button></form><?php endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$mine) {
          echo hr_empty(5, 'No visitors.');
      } ?>
      </tbody></table></div>
    </section>

    <?php if ($canManage): ?>
    <section class="hr-card">
      <div class="hr-card-title">Visitor log</div>
      <form method="get" class="hr-inline-form" style="margin-bottom:12px"><input class="hr-input" name="q" value="<?= hr_e($q) ?>" placeholder="Search visitor, company or host" aria-label="Search the visitor log">
        <button class="ui-button ui-button-secondary" type="submit">Search</button></form>
      <?php if ($q !== ''): ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Visitor</th><th>Host</th><th>Date</th><th>In / out</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($log as $v): ?>
        <tr><td data-label="Visitor"><?= hr_e($v['visitor_name']) ?><br><small class="hr-muted"><?= hr_e($v['company'] ?? '') ?></small></td><td data-label="Host"><?= hr_e($v['host_name']) ?></td>
          <td data-label="Date"><?= hr_date($v['expected_at']) ?></td><td data-label="In / out"><?= $time($v['checked_in_at']) ?> – <?= $time($v['checked_out_at']) ?></td><td data-label="Status"><?= hr_badge($v['status']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$log) {
          echo hr_empty(5, 'No visits found.');
      } ?>
      </tbody></table></div>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <?php if (hr_can('visitor.register')): ?>
  <aside class="hr-card">
    <div class="hr-card-title"><?= $canManage ? 'Register a visitor' : 'Pre-register my visitor' ?></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="register">
      <label class="hr-field"><span>Visitor name</span><input name="visitor_name" required maxlength="128"></label>
      <label class="hr-field"><span>Company (optional)</span><input name="company" maxlength="128"></label>
      <label class="hr-field"><span>Mobile (optional)</span><input name="phone" maxlength="32" inputmode="tel"></label>
      <label class="hr-field"><span>Purpose</span><input name="purpose" required maxlength="255" placeholder="For example: supplier meeting, delivery"></label>
      <?php if ($canManage): ?><label class="hr-field"><span>Host</span><select name="host_employee_id"><?= hr_options_map(['' => 'Me'] + $hosts, '') ?></select></label><?php endif; ?>
      <label class="hr-field"><span>Expected</span><input type="datetime-local" name="expected_at" value="<?= date('Y-m-d\TH:i', strtotime('+1 hour')) ?>"></label>
      <?php if ($canManage): ?>
        <label class="hr-check"><input type="checkbox" name="walk_in" value="1"><span>Walk-in: check in now</span></label>
        <label class="hr-field"><span>Badge no. (walk-in)</span><input name="badge_no" maxlength="20"></label>
        <label class="hr-field"><span>ID shown (walk-in)<?php if (hr_scope('visitor.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=visitor_id_type')) ?>">Manage types</a><?php endif; ?></span><select name="id_type"><?= hr_options(hr_configurable_type_values('visitor_id_type'), null, true, 'Choose…') ?></select><small class="hr-muted">Only the type of ID is recorded, not the number.</small></label>
      <?php endif; ?>
      <button class="ui-button ui-button-primary" type="submit"><?= $canManage ? 'Register' : 'Pre-register' ?></button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
