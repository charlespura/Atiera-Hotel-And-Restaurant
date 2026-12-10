<?php
/**
 * shared/helpdesk/dashboard.php, drawn by app/Http/Controllers/Shared/Helpdesk/DashboardController.php.
 *
 * Values from the controller: $categories (most used), $departments (open and overdue per department), $handlers, $summary.
 */

$hours = static fn ($minutes): string => $minutes === null ? '—' : round(((float) $minutes) / 60, 1) . ' h';
$stat = static fn (string $label, string $value, string $note = ''): string => '<div class="hr-stat"><div class="hr-stat-label">' . hr_e($label) . '</div><div class="hr-stat-value">'
    . hr_e($value) . '</div>' . ($note !== '' ? '<div class="hr-stat-note">' . hr_e($note) . '</div>' : '') . '</div>';
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Helpdesk | Dashboard'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Helpdesk | Dashboard', 'shared_helpdesk'); ?>

<div class="hr-grid hr-grid-4">
  <?= $stat('Open requests', (string) $summary['open_count']) ?>
  <?= $stat('All requests', (string) $summary['total']) ?>
  <?= $stat('Average time to resolve', $hours($summary['avg_resolution_minutes']), 'Time on hold not counted') ?>
  <?= $stat('Past target time', $summary['breach_percent'] . '%', $summary['breaches'] . ' of ' . $summary['total'] . ' requests') ?>
</div>

<div class="hr-grid hr-grid-2">
  <section class="hr-card">
    <div class="hr-card-title">By department</div>
    <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Department</th><th class="hr-num">Open</th><th class="hr-num">Past target</th></tr></thead><tbody>
    <?php foreach ($departments as $d): ?><tr><td data-label="Department"><?= hr_e($d['name']) ?></td><td data-label="Open" class="hr-num"><?= (int) $d['open_tickets'] ?></td><td data-label="Past target" class="hr-num"><?= (int) $d['breached_tickets'] ?></td></tr><?php endforeach; ?>
    <?php if (!$departments) {
        echo hr_empty(3, 'No departments.');
    } ?>
    </tbody></table></div>
  </section>
  <section class="hr-card">
    <div class="hr-card-title">Most requested</div>
    <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Category</th><th>Department</th><th class="hr-num">Requests</th></tr></thead><tbody>
    <?php foreach ($categories as $c): ?><tr><td data-label="Category"><?= hr_e($c['name']) ?></td><td data-label="Department"><?= hr_e($c['department_name']) ?></td><td data-label="Requests" class="hr-num"><?= (int) $c['total'] ?></td></tr><?php endforeach; ?>
    <?php if (!$categories) {
        echo hr_empty(3, 'No requests yet.');
    } ?>
    </tbody></table></div>
  </section>
</div>

<section class="hr-card">
  <div class="hr-card-title">Who resolves requests <small>Resolved count and average time from request to fix</small></div>
  <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Staff member</th><th class="hr-num">Resolved</th><th class="hr-num">Average time</th></tr></thead><tbody>
  <?php foreach ($handlers as $h): ?><tr><td data-label="Staff member"><?= hr_e($h['name']) ?></td><td data-label="Resolved" class="hr-num"><?= (int) $h['resolved_count'] ?></td><td data-label="Average time" class="hr-num"><?= hr_e($hours($h['avg_resolution_minutes'])) ?></td></tr><?php endforeach; ?>
  <?php if (!$handlers) {
      echo hr_empty(3, 'No resolved requests yet.');
  } ?>
  </tbody></table></div>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
