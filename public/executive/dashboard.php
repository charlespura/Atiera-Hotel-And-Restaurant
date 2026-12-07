<?php
/**
 * Owner / GM dashboard: all ten departments on one screen (figures from app/Support/executive.php).
 * View only. For the General Manager, Admin and Super Admin (executive.dashboard.view).
 * The month filter scopes the tiles; a running month counts up to today and is compared with the same
 * days of the month before. The two charts show the 30 days up to the end of the chosen period (up to yesterday in a running month).
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/executive.php';
hr_require('executive.dashboard.view');

$month = preg_match('/^\d{4}-\d{2}$/', hr_get('month')) ? hr_get('month') : date('Y-m');
$from = $month . '-01';
$to = min(date('Y-m-t', strtotime($from)), date('Y-m-d'));
if ($to < $from) { // a future month: nothing has happened yet
    $to = $from;
}
$span = (int) ((strtotime($to) - strtotime($from)) / 86400);
$prevFrom = date('Y-m-01', strtotime("$from -1 month"));
$prevTo = min(date('Y-m-d', strtotime("$prevFrom +$span days")), date('Y-m-t', strtotime($prevFrom)));

$rooms = exec_rooms($from, $to);
$roomsBefore = exec_rooms($prevFrom, $prevTo);
$revenue = exec_revenue($from, $to);
$revenueBefore = exec_revenue($prevFrom, $prevTo);
$restaurant = exec_restaurant($from, $to);
$restaurantBefore = exec_restaurant($prevFrom, $prevTo);
$labor = exec_labor($from, $to);
$laborPct = $revenue['total'] > 0 ? round($labor / $revenue['total'] * 100, 1) : null;
$today = exec_today();
$money = exec_money();
$logistics = exec_logistics();
$waiting = exec_waiting();
$waitingTotal = array_sum(array_map(static fn ($list) => array_sum(array_column($list, 1)), $waiting));
$highSecurityAlerts = hr_can('security.alerts.receive') ? (int) hr_val("SELECT COUNT(*) FROM security_alerts WHERE severity = 'High' AND checked_at IS NULL") : 0;
// Tonight's room nights are posted by the night audit, so a running month's charts end yesterday (not at a false 0%).
$trend = exec_trend($to >= date('Y-m-d') ? date('Y-m-d', strtotime('-1 day')) : $to);
$periodLabel = date('F Y', strtotime($from)) . ($to < date('Y-m-t', strtotime($from)) ? ' (to ' . hr_date($to, 'M j') . ')' : '');
$tile = static function (string $label, string $value, string $note, ?string $link = null): string {
    return '<div class="hr-stat"><div class="hr-stat-label">' . hr_e($label) . '</div><div class="hr-stat-value">' . hr_e($value) . '</div>'
        . '<div class="hr-stat-note">' . hr_e($note) . ($link ? ' · <a class="hr-link" href="' . hr_e(app_url($link)) . '">Open</a>' : '') . '</div></div>';
};
$pct = static fn (?float $v): string => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.') . '%';
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('GM dashboard'); ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<style>
  .gm-legend { display: flex; gap: 16px; flex-wrap: wrap; font-size: 13px; color: var(--muted); margin: 0 0 8px; padding: 0; list-style: none; }
  .gm-legend li { display: inline-flex; align-items: center; gap: 6px; }
  .gm-legend i { width: 10px; height: 10px; border-radius: 2px; display: inline-block; }
  .gm-waiting td:last-child { white-space: nowrap; }
</style>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('GM dashboard'); ?>

<?php if ($highSecurityAlerts > 0): ?>
  <div class="hr-alert hr-alert-danger"><strong><?= $highSecurityAlerts ?> unchecked High security alert<?= $highSecurityAlerts === 1 ? '' : 's' ?>.</strong>
    <a class="hr-link" href="<?= hr_e(app_url('/settings/security_alerts.php')) ?>">Review security alerts</a></div>
<?php endif; ?>

<form method="get" class="hr-inline-form" style="margin-bottom:4px" aria-label="Period">
  <label class="hr-muted" for="gm-month">Period</label>
  <input class="hr-input" id="gm-month" type="month" name="month" value="<?= hr_e($month) ?>" max="<?= date('Y-m') ?>">
  <button class="ui-button ui-button-secondary" type="submit">Show</button>
  <span class="hr-muted"><?= hr_e($periodLabel) ?> · compared with <?= hr_date($prevFrom, 'M j') ?>–<?= hr_date($prevTo, 'M j') ?></span>
</form>

<h3 class="hr-section-title">Hotel and revenue</h3>
<div class="hr-grid hr-grid-4">
  <?= $tile('Occupancy', $pct($rooms['occupancy']), $rooms['sold'] . ' of ' . number_format($rooms['available']) . ' room nights · ' . exec_delta($rooms['occupancy'], $roomsBefore['occupancy'], false, true), '/hotel/rooms.php') ?>
  <?= $tile('ADR (average daily rate)', hr_money($rooms['adr']), exec_delta($rooms['adr'], $roomsBefore['adr'], true)) ?>
  <?= $tile('RevPAR', hr_money($rooms['revpar']), 'Room revenue per available room night · ' . exec_delta($rooms['revpar'], $roomsBefore['revpar'], true)) ?>
  <?= $tile('Total revenue', hr_money($revenue['total']), 'Without VAT · ' . exec_delta($revenue['total'], $revenueBefore['total'], true), '/financials/reports.php') ?>
</div>
<div class="hr-grid hr-grid-4">
  <?= $tile('Food and beverage', hr_money($revenue['fnb']), $restaurant['bills'] . ' bills · ' . number_format($restaurant['covers']) . ' covers · average check ' . hr_money($restaurant['average_check']), '/restaurant/pos.php') ?>
  <?= $tile('Banquets and events', hr_money($revenue['banquets']), (int) $today['events_week']['events'] . ' event(s) in the next 7 days · ' . number_format((int) $today['events_week']['guests']) . ' guests', '/restaurant/banquets.php') ?>
  <?= $tile('Labor cost', $pct($laborPct), hr_money($labor) . ' payroll for work in the period (incl. employer share) of revenue') ?>
  <?= $tile('Waiting for a decision', (string) $waitingTotal, $waitingTotal ? 'Across all departments, see below' : 'Nothing waiting anywhere') ?>
</div>

<div class="hr-grid hr-grid-2">
  <section class="hr-card">
    <div class="hr-card-title">Revenue, last 30 days <small>Without VAT, by day, from the general ledger</small></div>
    <ul class="gm-legend" aria-hidden="true">
      <li><i style="background:var(--hr-series-1)"></i>Rooms</li><li><i style="background:var(--hr-series-2)"></i>Food and beverage</li><li><i style="background:var(--hr-series-3)"></i>Banquets and other</li>
    </ul>
    <div class="hr-chart"><canvas id="gm-revenue" role="img" aria-label="Stacked bar chart of daily revenue by stream for the last 30 days"></canvas></div>
    <details class="hr-chart-data"><summary>Show as table</summary>
      <div class="ui-table-scroll"><table class="ui-table" data-export-title="Revenue last 30 days"><thead><tr><th>Day</th><th class="hr-num">Rooms</th><th class="hr-num">Food and beverage</th><th class="hr-num">Banquets and other</th><th class="hr-num">Total</th></tr></thead><tbody>
      <?php foreach ($trend['labels'] as $i => $label): ?><tr><td><?= hr_e($label) ?></td><td class="hr-num"><?= hr_money($trend['rooms'][$i]) ?></td><td class="hr-num"><?= hr_money($trend['fnb'][$i]) ?></td>
        <td class="hr-num"><?= hr_money($trend['other'][$i]) ?></td><td class="hr-num"><?= hr_money($trend['rooms'][$i] + $trend['fnb'][$i] + $trend['other'][$i]) ?></td></tr><?php endforeach; ?>
      </tbody></table></div></details>
  </section>
  <section class="hr-card">
    <div class="hr-card-title">Occupancy, last 30 days <small>Room nights sold ÷ <?= (int) $rooms['rooms'] ?> rooms</small></div>
    <div class="hr-chart"><canvas id="gm-occupancy" role="img" aria-label="Line chart of daily occupancy percent for the last 30 days"></canvas></div>
    <details class="hr-chart-data"><summary>Show as table</summary>
      <div class="ui-table-scroll"><table class="ui-table" data-export-title="Occupancy last 30 days"><thead><tr><th>Day</th><th class="hr-num">Occupancy</th></tr></thead><tbody>
      <?php foreach ($trend['labels'] as $i => $label): ?><tr><td><?= hr_e($label) ?></td><td class="hr-num"><?= $pct($trend['occupancy'][$i]) ?></td></tr><?php endforeach; ?>
      </tbody></table></div></details>
  </section>
</div>

<h3 class="hr-section-title">Today</h3>
<div class="hr-grid hr-grid-4">
  <?= $tile('In-house tonight', $today['in_house'] . ' room(s)', $pct($today['occupancy_tonight']) . ' occupancy · ' . $today['arrivals'] . ' arrival(s), ' . $today['departures'] . ' departure(s)', '/hotel/frontdesk.php') ?>
  <?= $tile('Staff', $today['clocked_in'] . ' clocked in', $today['headcount'] . ' active · ' . $today['on_leave'] . ' on leave today', '/timeAndattendance/time.php') ?>
  <?= $tile('Restaurant', $today['open_tables'] . ' open bill(s)', $today['table_bookings'] . ' table booking(s) today', '/restaurant/tables.php') ?>
  <?= $tile('Rooms out of order', (string) $today['out_of_order'], $today['trips'] . ' vehicle trip(s) today', '/hotel/housekeeping.php') ?>
</div>

<div class="hr-grid hr-grid-2">
  <section class="hr-card">
    <div class="hr-card-title">Money today <small>From the general ledger</small></div>
    <dl class="hr-kv">
      <dt>Cash and bank</dt><dd><strong><?= hr_money($money['cash']) ?></strong></dd>
      <dt>Owed by guests and companies</dt><dd><?= hr_money($money['receivables']) ?></dd>
      <dt>Owed to suppliers</dt><dd><?= hr_money($money['payables']) ?></dd>
      <dt>Service charge for staff</dt><dd><?= hr_money($money['service_charge']) ?> <small class="hr-muted">collected, waiting for the next payroll</small></dd>
      <dt>Budget used in <?= date('Y') ?></dt><dd><?= $money['budget_pct'] === null ? 'No budget set' : hr_e($pct($money['budget_pct'])) . ' · ' . hr_money($money['budget_used']) . ' of ' . hr_money($money['budget']) ?></dd>
    </dl>
    <h4 class="hr-section-title">Logistics</h4>
    <dl class="hr-kv">
      <dt>Items at or below reorder level</dt><dd><?= (int) $logistics['low_stock'] ?></dd>
      <dt>Open purchase orders</dt><dd><?= (int) $logistics['open_pos'] ?> · <?= hr_money($logistics['open_po_value']) ?></dd>
      <dt>Open work orders</dt><dd><?= (int) $logistics['work_orders'] ?></dd>
    </dl>
  </section>
  <section class="hr-card gm-waiting">
    <div class="hr-card-title">Waiting for a decision <small>Company-wide, by department · oldest in days</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Department</th><th>Kind</th><th class="hr-num">Waiting</th><th class="hr-num">Oldest</th></tr></thead><tbody>
    <?php foreach ($waiting as $department => $list): foreach ($list as $i => [$label, $count, $oldest]): ?>
      <tr><td data-label="Department"><?= $i === 0 ? '<strong>' . hr_e($department) . '</strong>' : '' ?></td><td data-label="Kind"><?= hr_e($label) ?></td>
        <td data-label="Waiting" class="hr-num"><?= $count ?></td><td data-label="Oldest" class="hr-num"><?= $oldest >= approvals_escalation_days() ? hr_badge('Overdue') . ' ' : '' ?><?= $oldest ?> d</td></tr>
    <?php endforeach; endforeach; ?>
    <?php if (!$waiting) {
        echo hr_empty(4, 'Nothing is waiting for a decision.');
    } ?>
    </tbody></table></div>
  </section>
</div>

<script>
(function () {
  var d = <?= json_encode($trend, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var charts = [];
  function token(name, fallback) {
    var root = document.querySelector('.hr-page') || document.documentElement;
    return getComputedStyle(root).getPropertyValue(name).trim() || fallback;
  }
  var money = function (v) { return '₱' + Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  function draw() {
    if (!window.Chart) return;
    charts.forEach(function (c) { c.destroy(); });
    charts = [];
    var ink = token('--muted', '#5c6c82'), grid = token('--border', '#dce3ed'), surface = token('--surface', '#ffffff');
    var colors = [token('--hr-series-1', '#2a78d6'), token('--hr-series-2', '#eb6834'), token('--hr-series-3', '#1baf7a')];
    var axisX = { stacked: true, grid: { display: false }, border: { color: grid }, ticks: { color: ink, maxRotation: 0, autoSkip: true, maxTicksLimit: 8 } };
    var bar = function (label, values, color) {
      return { label: label, data: values, backgroundColor: color, borderColor: surface, borderWidth: { top: 2 }, borderRadius: 4, borderSkipped: 'start', maxBarThickness: 18 };
    };
    charts.push(new Chart(document.getElementById('gm-revenue'), {
      type: 'bar',
      data: { labels: d.labels, datasets: [bar('Rooms', d.rooms, colors[0]), bar('Food and beverage', d.fnb, colors[1]), bar('Banquets and other', d.other, colors[2])] },
      options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
        plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': ' + money(c.parsed.y); },
          footer: function (items) { return 'Total: ' + money(items.reduce(function (s, i) { return s + i.parsed.y; }, 0)); } } } },
        scales: { x: axisX, y: { stacked: true, beginAtZero: true, grid: { color: grid }, border: { display: false },
          ticks: { color: ink, callback: function (v) { return '₱' + Number(v / 1000).toLocaleString() + 'k'; } } } } }
    }));
    charts.push(new Chart(document.getElementById('gm-occupancy'), {
      type: 'line',
      data: { labels: d.labels, datasets: [{ label: 'Occupancy', data: d.occupancy, borderColor: colors[0], backgroundColor: colors[0], borderWidth: 2, tension: 0,
        pointRadius: 0, pointHoverRadius: 5, pointHoverBorderColor: surface, pointHoverBorderWidth: 2 }] },
      options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
        plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return 'Occupancy: ' + c.parsed.y + '%'; } } } },
        scales: { x: Object.assign({}, axisX, { stacked: false }), y: { beginAtZero: true, suggestedMax: 100, grid: { color: grid }, border: { display: false },
          ticks: { color: ink, callback: function (v) { return v + '%'; } } } } }
    }));
  }
  draw();
  window.addEventListener('themeChanged', function () { setTimeout(draw, 0); });
})();
</script>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
