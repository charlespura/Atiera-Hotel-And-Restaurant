<?php
/**
 * HR4 Diagnostic Scheduling: Reports & Billing Analytics. Live totals, utilization and cost by cost center
 * and by clinic, and the detailed diagnostic & SOA ledger, filtered by schedule date, clinic, cost center and
 * status. Exports go through the shared report export (CSV / Excel, logged and password-protected per
 * Settings → Export protection, key "diagnostics").
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/diagnostics.php';
hr_require('diagnostic.bill');

$from = hr_date_in('from');
$to = hr_date_in('to');
$dateError = $from && $to && $to < $from;
if ($dateError) {
    $to = null;
}
$branchId = hr_get('branch');
$departmentId = hr_get('department');
$status = in_array(hr_get('status'), DIAG_STATUSES, true) ? hr_get('status') : '';

[$scope, $params] = hr_scope_filter('diagnostic.bill', 'r');
$where = [$scope];
if ($from) {
    $where[] = 'r.schedule_date >= ?';
    $params[] = $from;
}
if ($to) {
    $where[] = 'r.schedule_date <= ?';
    $params[] = $to;
}
if ($branchId !== '') {
    $where[] = 'r.branch_id = ?';
    $params[] = $branchId;
}
if ($departmentId !== '') {
    $where[] = 'r.department_id = ?';
    $params[] = $departmentId;
}
if ($status !== '') {
    $where[] = 'r.status = ?';
    $params[] = $status;
}
$sqlWhere = implode(' AND ', $where);
$done = "r.status IN ('" . DIAG_COMPLETED . "', '" . DIAG_BILLED . "')";
$billed = "CASE WHEN r.status = '" . DIAG_BILLED . "' THEN r.soa_amount ELSE 0 END";

$totals = hr_one("SELECT COUNT(*) AS total, COALESCE(SUM($done), 0) AS done, COALESCE(SUM(r.status = '" . DIAG_COMPLETED . "'), 0) AS unbilled,
                         COALESCE(SUM($billed), 0) AS billed
                    FROM diag_requests r WHERE $sqlWhere", $params);
$byCostCenter = hr_all("SELECT r.cost_center AS label, COUNT(*) AS requests, SUM($done) AS done, SUM($billed) AS billed
                          FROM diag_requests r WHERE $sqlWhere GROUP BY r.cost_center ORDER BY requests DESC, label", $params);
$byBranch = hr_all("SELECT b.name AS label, COUNT(*) AS requests, SUM($done) AS done, SUM($billed) AS billed
                      FROM diag_requests r JOIN diag_branches b ON b.branch_id = r.branch_id WHERE $sqlWhere GROUP BY b.branch_id, b.name ORDER BY requests DESC, label", $params);
$ledger = hr_all("SELECT r.request_id, r.ref_no, r.patient_name, r.cost_center, b.name AS branch_name, r.schedule_date, r.actual_checkup_date, r.status,
                         r.soa_ref, r.soa_date, r.soa_amount, r.soa_due_date
                    FROM diag_requests r JOIN diag_branches b ON b.branch_id = r.branch_id
                   WHERE $sqlWhere ORDER BY r.schedule_date DESC, r.ref_no DESC", $params);

$branches = hr_all('SELECT branch_id, name FROM diag_branches ORDER BY name');
$filterLabels = array_filter([
    'Date from' => $from, 'Date to' => $to,
    'Diagnostic branch' => $branchId !== '' ? (array_column($branches, 'name', 'branch_id')[$branchId] ?? '') : '',
    'Cost center' => $departmentId !== '' ? (string) hr_val('SELECT name FROM departments WHERE department_id = ?', [$departmentId]) : '',
    'Status' => $status,
]);

$export = strtolower(hr_get('export'));
if (in_array($export, ['csv', 'xlsx'], true)) {
    require_once APP_ROOT . '/app/Support/export.php';
    $ctx = hr_export_begin('diagnostics', $export, 'Diagnostic & SOA ledger');
    $rows = array_map(static fn ($r) => [$r['ref_no'], $r['patient_name'], $r['cost_center'], $r['branch_name'], $r['schedule_date'], $r['actual_checkup_date'] ?? '',
        $r['status'], $r['soa_ref'] ?? '', $r['soa_date'] ?? '', $r['soa_amount'] !== null && $r['status'] === DIAG_BILLED ? number_format((float) $r['soa_amount'], 2, '.', '') : '',
        $r['soa_due_date'] ?? ''], $ledger);
    hr_export_table(
        $ctx,
        'Diagnostic Scheduling & SOA Billing Report',
        ['Ref #', 'Patient name', 'Cost center', 'Diagnostic branch', 'Schedule date', 'Actual check-up', 'Status', 'SOA ref #', 'SOA date', 'Amount (PHP)', 'Due date'],
        $rows,
        ['filters' => $filterLabels, 'page' => 'diagnostics/reports.php',
                'subtitle' => 'Total requests ' . (int) $totals['total'] . ' · completed/billed ' . (int) $totals['done'] . ' · unbilled ' . (int) $totals['unbilled']
                    . ' · total billed PHP ' . number_format((float) $totals['billed'], 2)]
    );
}
$exportUrl = static fn (string $format) => hr_self(array_filter(['from' => $from, 'to' => $to, 'branch' => $branchId, 'department' => $departmentId, 'status' => $status]) + ['export' => $format]);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Diagnostic reports & billing'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Digital Diagnostic Scheduling', 'diagnostics'); ?>

<section class="hr-card">
  <div class="dg-head">
    <div class="hr-card-title" style="margin:0">Diagnostic scheduling &amp; SOA billing report <small>Employee check-up utilization, pending HR billing, and SOA summaries</small></div>
    <div class="hr-actions hr-no-print">
      <a class="ui-button ui-button-primary" href="<?= hr_e($exportUrl('csv')) ?>" data-native-navigation><i data-lucide="file-spreadsheet" class="w-4 h-4"></i> Export CSV</a>
      <a class="ui-button ui-button-secondary" href="<?= hr_e($exportUrl('xlsx')) ?>" data-native-navigation>Excel</a>
      <button class="ui-button ui-button-secondary" type="button" onclick="window.print()"><i data-lucide="printer" class="w-4 h-4"></i> Print report</button>
    </div>
  </div>
</section>

<div class="hr-grid hr-grid-4">
  <div class="hr-stat"><div class="hr-stat-label">Total requests (filtered)</div><div class="hr-stat-value"><?= (int) $totals['total'] ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Completed / billed check-ups</div><div class="hr-stat-value"><?= (int) $totals['done'] ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Unbilled (pending HR SOA)</div><div class="hr-stat-value"><?= (int) $totals['unbilled'] ?></div>
    <?php if ($totals['unbilled']): ?><div class="hr-stat-note"><a class="hr-link" href="<?= hr_e(app_url('/diagnostics/requests.php') . '?status=' . rawurlencode(DIAG_COMPLETED)) ?>">Encode SOAs →</a></div><?php endif; ?></div>
  <div class="hr-stat"><div class="hr-stat-label">Total billed SOA amount</div><div class="hr-stat-value"><?= hr_money($totals['billed']) ?></div></div>
</div>

<section class="hr-card hr-no-print">
  <form method="get" class="hr-filters" aria-label="Report filters">
    <label class="hr-field"><span>Date from</span><input type="date" name="from" value="<?= hr_e($from) ?>"></label>
    <label class="hr-field"><span>Date to</span><input type="date" name="to" value="<?= hr_e($to) ?>" min="<?= hr_e($from) ?>"></label>
    <label class="hr-field"><span>Diagnostic branch</span><select name="branch"><?= hr_options_map(array_column($branches, 'name', 'branch_id'), $branchId, true, 'All branches') ?></select></label>
    <label class="hr-field"><span>Cost center / BU</span><select name="department"><?= str_replace('Select department…', 'All cost centers', hr_department_options($departmentId)) ?></select></label>
    <label class="hr-field"><span>Status</span><select name="status"><?= hr_options(DIAG_STATUSES, $status, true, 'All statuses') ?></select></label>
    <button class="ui-button ui-button-primary" type="submit">Apply</button>
    <?php if ($filterLabels || $dateError): ?><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>">Clear</a><?php endif; ?>
  </form>
  <?php if ($dateError): ?><div class="hr-alert hr-alert-warning" style="margin-top:12px">"Date to" cannot be earlier than "Date from", so it was ignored.</div><?php endif; ?>
</section>
<?php if ($filterLabels): ?><p class="hr-muted dg-print-only">Filters: <?= hr_e(implode(' · ', array_map(static fn ($k, $v) => "$k: $v", array_keys($filterLabels), $filterLabels))) ?></p><?php endif; ?>

<div class="hr-grid hr-grid-2">
  <?php foreach (['Utilization & cost by cost center' => [$byCostCenter, 'Cost center', 'building-2'], 'Utilization & cost by diagnostic branch' => [$byBranch, 'Diagnostic branch', 'map-pin']] as $title => [$rows, $column, $icon]): ?>
  <section class="hr-card">
    <div class="hr-card-title"><span class="dg-ct"><i data-lucide="<?= $icon ?>" class="w-4 h-4"></i> <?= hr_e($title) ?></span></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th><?= $column ?></th><th class="hr-num">Requests</th><th class="hr-num">Completed</th><th class="hr-num">Billed total (PHP)</th></tr></thead><tbody>
    <?php foreach ($rows as $row): ?>
      <tr><td data-label="<?= $column ?>"><?= hr_e($row['label']) ?></td><td data-label="Requests" class="hr-num"><?= (int) $row['requests'] ?></td>
        <td data-label="Completed" class="hr-num"><?= (int) $row['done'] ?></td><td data-label="Billed total" class="hr-num"><?= number_format((float) $row['billed'], 2) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows) {
        echo hr_empty(4, 'No requests for these filters.');
    } ?>
    </tbody></table></div>
  </section>
  <?php endforeach; ?>
</div>

<section class="hr-card">
  <div class="hr-card-title"><span class="dg-ct"><i data-lucide="table" class="w-4 h-4"></i> Detailed diagnostic &amp; SOA ledger</span> <small><?= count($ledger) ?> request<?= count($ledger) === 1 ? '' : 's' ?><?= count($ledger) === 1000 ? ' (first 1,000; narrow the filters)' : '' ?></small></div>
  <div class="ui-table-scroll"><table class="ui-table dg-list"><thead><tr><th>Ref #</th><th>Patient name</th><th>Cost center</th><th>Diagnostic branch</th><th>Sched date</th><th>Actual check-up</th><th>Status</th><th>SOA ref #</th><th>SOA date</th><th class="hr-num">Amount (PHP)</th><th>Due date</th></tr></thead><tbody>
  <?php foreach ($ledger as $r): ?>
    <tr><td data-label="Ref #"><a class="hr-link" href="<?= hr_e(app_url('/diagnostics/requests.php') . '?id=' . rawurlencode($r['request_id'])) ?>"><?= hr_e($r['ref_no']) ?></a></td>
      <td data-label="Patient"><?= hr_e($r['patient_name']) ?></td><td data-label="Cost center"><?= hr_e($r['cost_center']) ?></td><td data-label="Branch"><?= hr_e($r['branch_name']) ?></td>
      <td data-label="Sched date" class="dg-nowrap"><?= hr_e($r['schedule_date']) ?></td><td data-label="Actual check-up" class="dg-nowrap"><?= hr_e($r['actual_checkup_date'] ?? '-') ?></td>
      <td data-label="Status"><?= hr_badge($r['status']) ?></td><td data-label="SOA ref #"><?= hr_e($r['soa_ref'] ?? '-') ?></td><td data-label="SOA date" class="dg-nowrap"><?= hr_e($r['soa_date'] ?? '-') ?></td>
      <td data-label="Amount" class="hr-num"><?= $r['status'] === DIAG_BILLED ? number_format((float) $r['soa_amount'], 2) : '-' ?></td><td data-label="Due date" class="dg-nowrap"><?= hr_e($r['soa_due_date'] ?? '-') ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$ledger) {
      echo hr_empty(11, 'No requests for these filters.');
  } ?>
  </tbody>
  <?php if ($ledger): ?><tfoot><tr><th colspan="9" class="hr-num">Grand total billed:</th><th class="hr-num"><?= hr_money($totals['billed']) ?></th><th></th></tr></tfoot><?php endif; ?>
  </table></div>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
