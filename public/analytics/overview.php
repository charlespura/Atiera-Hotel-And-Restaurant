<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php';
hr_require('analytics.view');

$main = hr_main();
// Managers see their department; HR admins see everything.
$deptOnly = hr_scope('analytics.view') !== 'all';
$dept = $_SESSION['department_id'] ?? '';
$e = $deptOnly ? ' AND e.department_id = ?' : '';
$p = $deptOnly ? [$dept] : [];
$days = in_array((int) hr_get('days'), [30, 90, 365], true) ? (int) hr_get('days') : 90;

$headcount = (int) hr_val("SELECT COUNT(*) FROM employees e WHERE e.status IN (1, 2)$e", $p);
$newHires = (int) hr_val("SELECT COUNT(*) FROM employees e WHERE e.hire_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)$e", [$days, ...$p]);
$separated = (int) hr_val("SELECT COUNT(*) FROM separations s JOIN employees e ON e.employee_id = s.employee_id WHERE s.status = 'Completed' AND s.completed_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)$e", [$days, ...$p]);
$turnover = $headcount > 0 ? round($separated / ($headcount + $separated) * 100, 1) : 0;

$rq = $deptOnly ? ' AND jr.department_id = ?' : '';
$openPostings = (int) hr_val("SELECT COUNT(*) FROM job_postings jp JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id WHERE jp.status = 'Published'$rq", $p);
$stages = hr_all("SELECT a.stage, COUNT(*) n FROM applications a JOIN job_postings jp ON jp.posting_id = a.posting_id JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
                   WHERE a.created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)$rq GROUP BY a.stage", [$days, ...$p]);
$stageCounts = array_column($stages, 'n', 'stage');
$stageOrder = ['New', 'Screening', 'Shortlisted', 'Assessment', 'Interview', 'Offer', 'Hired', 'Rejected', 'Withdrawn'];
$timeToHire = hr_val("SELECT ROUND(AVG(DATEDIFF(h.changed_at, a.created_at)), 1) FROM applications a JOIN application_stage_history h ON h.application_id = a.application_id AND h.to_stage = 'Hired'
                       JOIN job_postings jp ON jp.posting_id = a.posting_id JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id WHERE h.changed_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)$rq", [$days, ...$p]);
$offers = hr_one("SELECT SUM(o.status = 'Accepted') accepted, SUM(o.status IN ('Accepted', 'Declined')) answered FROM job_offers o JOIN applications a ON a.application_id = o.application_id
                   JOIN job_postings jp ON jp.posting_id = a.posting_id JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id WHERE o.created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)$rq", [$days, ...$p]);
$acceptance = $offers && $offers['answered'] ? round($offers['accepted'] / $offers['answered'] * 100) : null;

$byDept = hr_all("SELECT COALESCE(d.name, 'No department') AS label, COUNT(*) n FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
                   WHERE e.status IN (1, 2)$e GROUP BY d.name ORDER BY n DESC LIMIT 12", $p);

$attendance30 = (int) hr_val("SELECT COUNT(*) FROM $main.attendance a JOIN employees e ON e.user_id = a.user_id WHERE a.clock_in >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)$e", $p);
$anomalies30 = (int) hr_val("SELECT COUNT(*) FROM $main.attendance_anomalies x JOIN employees e ON e.employee_id = x.employee_id WHERE x.work_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)$e", $p);
$late30 = (int) hr_val("SELECT COALESCE(SUM(t.late_minutes), 0) FROM $main.timesheet t JOIN employees e ON e.user_id = t.user_id WHERE t.period_start >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)$e", $p);
$leave30 = (float) hr_val("SELECT COALESCE(SUM(l.total_days), 0) FROM $main.leave_requests l JOIN employees e ON e.employee_id = l.employee_id WHERE l.status = 'Approved' AND l.start_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)$e", $p);

$training = hr_one("SELECT COUNT(*) total, SUM(x.status = 'Completed') done FROM course_enrollments x JOIN employees e ON e.employee_id = x.employee_id WHERE e.status IN (1, 2)$e", $p);
$completion = $training && $training['total'] ? round($training['done'] / $training['total'] * 100) : null;
$mandatoryGap = (int) hr_val("SELECT COUNT(*) FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id JOIN employees e ON e.employee_id = x.employee_id
                               WHERE c.is_mandatory = 1 AND x.status <> 'Completed' AND e.status IN (1, 2)$e", $p);
$payroll = hr_all("SELECT pp.name AS label, ROUND(SUM(ps.gross_pay), 2) n FROM payroll_periods pp JOIN payslips ps ON ps.period_id = pp.period_id JOIN employees e ON e.employee_id = ps.employee_id
                    WHERE pp.status = 'Released'$e GROUP BY pp.period_id ORDER BY pp.end_date DESC LIMIT 6", $p);
$payroll = array_reverse($payroll);

$charts = [
    'stages' => ['type' => 'bar', 'labels' => $stageOrder, 'values' => array_map(static fn ($s) => (int) ($stageCounts[$s] ?? 0), $stageOrder), 'unit' => 'applications'],
    'departments' => ['type' => 'hbar', 'labels' => array_column($byDept, 'label'), 'values' => array_map('intval', array_column($byDept, 'n')), 'unit' => 'employees'],
    'payroll' => ['type' => 'line', 'labels' => array_column($payroll, 'label'), 'values' => array_map('floatval', array_column($payroll, 'n')), 'unit' => 'PHP gross'],
];
$stat = static function (string $label, $value, string $note = ''): string {
    return '<div class="hr-stat"><div class="hr-stat-label">' . hr_e($label) . '</div><div class="hr-stat-value">' . hr_e($value) . '</div>'
        . ($note !== '' ? '<div class="hr-stat-note">' . hr_e($note) . '</div>' : '') . '</div>';
};
$dataTable = static function (array $chart): string {
    $rows = '';
    foreach ($chart['labels'] as $i => $label) {
        $rows .= '<tr><td>' . hr_e($label) . '</td><td class="hr-num">' . hr_e(number_format($chart['values'][$i], $chart['unit'] === 'PHP gross' ? 2 : 0)) . '</td></tr>';
    }
    return '<details class="hr-chart-data"><summary>Show data</summary><table class="ui-table"><thead><tr><th>Label</th><th class="hr-num">' . hr_e($chart['unit']) . '</th></tr></thead><tbody>'
        . ($rows ?: '<tr><td colspan="2" class="hr-empty">No data</td></tr>') . '</tbody></table></details>';
};
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('HR analytics'); ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('HR Analytics', 'analytics'); ?>

<section class="hr-card">
  <form method="get" class="hr-filters">
    <div class="hr-pills"><?php foreach ([30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last 12 months'] as $value => $label): ?>
      <a class="hr-pill<?= $days === $value ? ' is-active' : '' ?>" href="<?= hr_e(hr_self(['days' => $value])) ?>"><?= $label ?></a><?php endforeach; ?></div>
    <span class="hr-muted"><?= $deptOnly ? 'Your department only' : 'All departments' ?> · recruitment and turnover use the selected range; HR3 figures use the last 30 days</span>
  </form>
</section>

<h3 class="hr-section-title">Workforce (HR4)</h3>
<div class="hr-grid hr-grid-4">
  <?= $stat('Active headcount', number_format($headcount)) ?>
  <?= $stat('New hires', number_format($newHires), "last $days days") ?>
  <?= $stat('Separations', number_format($separated), "last $days days") ?>
  <?= $stat('Turnover rate', $turnover . '%', 'separations ÷ (headcount + separations)') ?>
</div>
<h3 class="hr-section-title">Recruitment (HR1)</h3>
<div class="hr-grid hr-grid-4">
  <?= $stat('Open job postings', number_format($openPostings)) ?>
  <?= $stat('Applications', number_format(array_sum($stageCounts)), "last $days days") ?>
  <?= $stat('Average time to hire', $timeToHire !== null ? $timeToHire . ' days' : '—', 'application → hired') ?>
  <?= $stat('Offer acceptance', $acceptance !== null ? $acceptance . '%' : '—', 'accepted ÷ answered offers') ?>
</div>
<h3 class="hr-section-title">Operations (HR3) and development (HR2)</h3>
<div class="hr-grid hr-grid-4">
  <?= $stat('Clock-ins', number_format($attendance30), 'last 30 days') ?>
  <?= $stat('Attendance anomalies', number_format($anomalies30), number_format($late30) . ' late minutes in timesheets') ?>
  <?= $stat('Approved leave days', rtrim(rtrim(number_format($leave30, 1), '0'), '.'), 'last 30 days') ?>
  <?= $stat('Course completion', $completion !== null ? $completion . '%' : '—', $mandatoryGap . ' required course(s) not finished') ?>
</div>

<div class="hr-grid hr-grid-2" style="margin-top:16px">
  <section class="hr-card">
    <div class="hr-card-title">Applications by stage <small>last <?= $days ?> days</small></div>
    <div class="hr-chart"><canvas id="chart-stages" role="img" aria-label="Bar chart of applications by stage"></canvas></div>
    <?= $dataTable($charts['stages']) ?>
  </section>
  <section class="hr-card">
    <div class="hr-card-title">Headcount by department</div>
    <div class="hr-chart"><canvas id="chart-departments" role="img" aria-label="Bar chart of active employees by department"></canvas></div>
    <?= $dataTable($charts['departments']) ?>
  </section>
</div>
<section class="hr-card">
  <div class="hr-card-title">Gross payroll per released period <small>PHP</small></div>
  <?php if ($payroll): ?><div class="hr-chart"><canvas id="chart-payroll" role="img" aria-label="Line chart of gross payroll per period"></canvas></div><?php else: ?><p class="hr-muted">No released payroll yet.</p><?php endif; ?>
  <?= $dataTable($charts['payroll']) ?>
</section>

<script>
(function () {
  var data = <?= json_encode($charts, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var charts = [];
  function token(name, fallback) {
    var root = document.querySelector('.hr-page') || document.documentElement;
    return getComputedStyle(root).getPropertyValue(name).trim() || fallback;
  }
  function draw() {
    if (!window.Chart) return;
    charts.forEach(function (c) { c.destroy(); });
    charts = [];
    var series = token('--hr-series-1', '#2a78d6'), ink = token('--muted', '#5c6c82'), grid = token('--border', '#dce3ed'), surface = token('--surface', '#ffffff');
    var money = function (v) { return '₱' + Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    Object.keys(data).forEach(function (key) {
      var canvas = document.getElementById('chart-' + key);
      if (!canvas) return;
      var d = data[key], horizontal = d.type === 'hbar', isLine = d.type === 'line';
      var valueAxis = { beginAtZero: true, grid: { color: grid }, border: { display: false }, ticks: { color: ink, precision: 0, callback: isLine ? function (v) { return '₱' + Number(v / 1000).toLocaleString() + 'k'; } : undefined } };
      var labelAxis = { grid: { display: false }, border: { color: grid }, ticks: { color: ink } };
      charts.push(new Chart(canvas, {
        type: isLine ? 'line' : 'bar',
        data: { labels: d.labels, datasets: [{
          label: d.unit, data: d.values, backgroundColor: series, borderColor: isLine ? series : surface,
          borderWidth: isLine ? 2 : 0, borderRadius: isLine ? 0 : 4, borderSkipped: 'start', maxBarThickness: 28,
          pointRadius: isLine ? 4 : 0, pointHoverRadius: 6, pointBackgroundColor: series, pointBorderColor: surface, pointBorderWidth: 2, tension: 0
        }] },
        options: {
          maintainAspectRatio: false, indexAxis: horizontal ? 'y' : 'x',
          interaction: isLine ? { mode: 'index', intersect: false } : { mode: 'nearest', intersect: true },
          plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (ctx) { var v = horizontal ? ctx.parsed.x : ctx.parsed.y; return isLine ? money(v) : v + ' ' + d.unit; } } } },
          scales: horizontal ? { x: valueAxis, y: labelAxis } : { x: labelAxis, y: valueAxis }
        }
      }));
    });
  }
  draw();
  window.addEventListener('themeChanged', function () { setTimeout(draw, 0); });
})();
</script>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
