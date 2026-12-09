<?php
/**
 * hr2/ess/home.php, drawn by app/Http/Controllers/Hr2/Ess/HomeController.php.
 *
 * Values from the controller: $balances, $benefits, $courses, $employee, $icon, $kudos, $label, $me, $path, $payslip, $probation, $quick, $separation, $sessions, $shifts, $tasks, $toAcknowledge.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Self-Service'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Self-Service', 'ess'); ?>

<section class="hr-card">
  <div class="hr-card-title">Hello, <?= hr_e($employee['first_name'] ?? $me['name']) ?> <small><?= hr_e($employee['position_title'] ?? '') ?> · <?= hr_e($employee['department_name'] ?? '') ?> · <?= hr_e($employee['contract_name'] ?? '') ?> since <?= hr_date($employee['hire_date'] ?? null) ?></small></div>
  <div class="hr-actions">
    <?php foreach ($quick as [$path, $label, $icon]): if (!app_page_exists($path)) {
        continue;
    } ?>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(app_url($path)) ?>"><i data-lucide="<?= $icon ?>"></i><?= hr_e($label) ?></a>
    <?php endforeach; ?>
  </div>
  <?php if ($toAcknowledge): ?><div class="hr-alert hr-alert-info" style="margin-top:12px"><?= $toAcknowledge ?> announcement(s) or policies need your "I have read this". <a class="hr-link" href="<?= hr_e(app_url('/shared/announcements/board.php')) ?>">Read them now</a></div><?php endif; ?>
  <?php if ($separation): ?><div class="hr-alert hr-alert-warning" style="margin-top:12px">Your separation is <?= hr_e($separation['status']) ?>. Last day: <?= hr_date($separation['last_day']) ?>.</div><?php endif; ?>
</section>

<div class="hr-grid hr-grid-4">
  <div class="hr-stat"><div class="hr-stat-label">Latest net pay</div><div class="hr-stat-value"><?= $payslip ? hr_money($payslip['net_pay']) : '—' ?></div>
    <div class="hr-stat-note"><?= $payslip ? hr_e($payslip['name']) . ' · <a class="hr-link" href="' . hr_e(app_url('/hr2/ess/payslips.php?id=' . rawurlencode($payslip['payslip_id']))) . '">view</a>' : 'No released payslip yet' ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Next shift</div><div class="hr-stat-value" style="font-size:18px"><?= $shifts ? hr_date($shifts[0]['work_date'], 'D, M j') : '—' ?></div>
    <div class="hr-stat-note"><?= $shifts ? hr_e($shifts[0]['name'] . ' ' . substr($shifts[0]['start_time'], 0, 5) . '–' . substr($shifts[0]['end_time'], 0, 5)) : 'No shift in the next 7 days' ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Open onboarding tasks</div><div class="hr-stat-value"><?= count($tasks) ?></div><div class="hr-stat-note"><?= $probation ? 'Probation review month ' . (int) $probation['review_month'] . ' due ' . hr_date($probation['due_date']) : 'No probation review pending' ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Recognitions received</div><div class="hr-stat-value"><?= $kudos ?></div><div class="hr-stat-note"><a class="hr-link" href="<?= hr_e(app_url('/hr1/recognition/wall.php')) ?>">Recognition wall</a></div></div>
</div>

<div class="hr-grid hr-grid-3">
  <section class="hr-card">
    <div class="hr-card-title">Leave balances <small>HR3</small></div>
    <?php foreach ($balances as $b): $left = max(0, $b['total_days'] - $b['used_days']); ?>
      <div class="hr-bar-row"><span><?= hr_e($b['leave_name']) ?></span><div class="hr-progress"><span style="width:<?= $b['total_days'] > 0 ? round($left / $b['total_days'] * 100) : 0 ?>%"></span></div><span><?= rtrim(rtrim(number_format($left, 1), '0'), '.') ?></span></div>
    <?php endforeach; ?>
    <?php if (!$balances): ?><p class="hr-muted">No leave balances yet.</p><?php endif; ?>
  </section>
  <section class="hr-card">
    <div class="hr-card-title">This week's shifts <small>HR3</small></div>
    <?php foreach ($shifts as $s): ?><div class="hr-bar-row" style="grid-template-columns:110px 1fr"><span><?= hr_date($s['work_date'], 'D, M j') ?></span><span><?= hr_e($s['name']) ?> · <?= substr($s['start_time'], 0, 5) ?>–<?= substr($s['end_time'], 0, 5) ?></span></div><?php endforeach; ?>
    <?php if (!$shifts): ?><p class="hr-muted">No shifts scheduled.</p><?php endif; ?>
  </section>
  <section class="hr-card">
    <div class="hr-card-title">To do</div>
    <?php foreach ($tasks as $t): ?><div class="hr-tile"><strong><?= hr_e($t['title']) ?></strong><span>Onboarding · due <?= hr_date($t['due_date']) ?></span></div><?php endforeach; ?>
    <?php foreach ($courses as $c): ?><a class="hr-tile" href="<?= hr_e(app_url('/hr2/learning/course.php?id=' . rawurlencode($c['course_id']))) ?>"><strong><?= hr_e($c['title']) ?></strong><span>Course · <?= hr_e($c['status']) ?><?= $c['is_mandatory'] ? ' · required' : '' ?></span></a><?php endforeach; ?>
    <?php foreach ($sessions as $s): ?><div class="hr-tile"><strong><?= hr_e($s['title']) ?></strong><span>Training · <?= hr_datetime($s['starts_at']) ?> · <?= hr_e($s['location']) ?></span></div><?php endforeach; ?>
    <?php if (!$tasks && !$courses && !$sessions): ?><p class="hr-muted">You are all caught up.</p><?php endif; ?>
  </section>
</div>

<?php if ($benefits): ?>
<section class="hr-card"><div class="hr-card-title">My benefits <small>HR4</small></div>
  <div class="hr-actions"><?php foreach ($benefits as $b): ?><span><?= hr_e($b['name']) ?> <?= hr_badge($b['status']) ?></span><?php endforeach; ?></div></section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
