<?php
/**
 * hr4/analytics/overview.php, drawn by app/Http/Controllers/Hr4/Analytics/OverviewController.php.
 *
 * Values from the controller: $acceptance, $anomalies30, $attendance30, $charts, $completion, $dataTable, $days, $deptOnly, $headcount, $late30, $leave30, $mandatoryGap, $newHires, $openPostings, $payroll, $separated, $stageCounts, $stat, $timeToHire, $turnover.
 */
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
