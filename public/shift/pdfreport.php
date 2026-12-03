<?php
/**
 * HR3 Shift report: one position's week, ready to print or download as a PDF (shift/exportpdf.php). Opened from the
 * Roster's "PDF" link. schedule.manage only: department scope sees its own department, company-wide scope any
 * department (app/Support/hr3/roster.php, hr3_shift_report()).
 */
require_once __DIR__ . '/../../bootstrap/app.php'; // sign-in, form token, permissions, audit trail and page access
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/hr3/roster.php';
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}

$department = hr3_shift_report_department((string) ($_GET['department'] ?? ''));
$position = (string) ($_GET['role'] ?? '');
$weekStart = (string) ($_GET['week_start'] ?? '');
$monday = hr3_week_start(preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart) ? $weekStart : 'today');
$report = hr3_shift_report($department, $position, $monday);
$keep = ['department' => $department, 'role' => $position];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Shift report'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and schedule', 'shift'); ?>

<section class="hr-card">
  <div class="hr-card-title">Shift report</div>
  <dl class="hr-kv">
    <dt>Department</dt><dd><?= hr_e($report['department'] ?: '—') ?></dd>
    <dt>Position</dt><dd><?= hr_e($report['position'] ?: '—') ?></dd>
    <dt>Week</dt><dd><?= hr_e(hr_date($report['days'][0])) ?> – <?= hr_e(hr_date($report['days'][6])) ?></dd>
  </dl>
  <div class="hr-actions hr-no-print" style="margin-top:12px">
      <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self($keep + ['week_start' => date('Y-m-d', strtotime("$monday -7 days"))])) ?>" aria-label="Previous week">‹ Previous</a>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self($keep + ['week_start' => date('Y-m-d', strtotime("$monday +7 days"))])) ?>" aria-label="Next week">Next ›</a>
      <button type="button" class="ui-button ui-button-secondary" onclick="window.print()">Print</button>
      <form class="hr-inline-form" method="post" action="<?= hr_e(app_url('/shift/exportpdf.php')) ?>" target="_blank"><?= hr_csrf_field() ?>
        <input type="hidden" name="department" value="<?= hr_e($department) ?>">
        <input type="hidden" name="role" value="<?= hr_e($position) ?>">
        <input type="hidden" name="week_start" value="<?= hr_e($monday) ?>">
        <button type="submit" class="ui-button ui-button-primary">Download PDF</button>
      </form>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(app_url('/shift/assignShift.php') . '?' . http_build_query($keep + ['week_start' => $monday])) ?>">Back to roster</a>
  </div>
</section>

<section class="hr-card">
  <div class="ui-table-scroll"><table class="ui-table" data-no-datatable>
    <thead><tr>
      <th style="min-width:180px">Employee</th>
      <?php foreach ($report['days'] as $day): ?>
        <th class="text-center"><?= hr_e(date('D', strtotime($day))) ?><br><small class="hr-muted"><?= hr_e(date('M j', strtotime($day))) ?></small></th>
      <?php endforeach; ?>
    </tr></thead>
    <tbody>
    <?php if (!$report['rows']): ?>
      <?= hr_empty(8, $position === '' ? 'Pick a position on the Roster first.' : 'No employees found for this position.') ?>
    <?php endif; ?>
    <?php foreach ($report['rows'] as $row): ?>
      <tr>
        <td><?= hr_e($row['name']) ?></td>
        <?php foreach ($row['cells'] as [$label, $note]): ?>
          <td class="text-center"><?= hr_e($label) ?><?php if ($note !== ''): ?><br><small class="hr-muted"><?= hr_e($note) ?></small><?php endif; ?></td>
        <?php endforeach; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
