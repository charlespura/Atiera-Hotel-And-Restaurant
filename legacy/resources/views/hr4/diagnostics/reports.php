<?php
/**
 * hr4/diagnostics/reports.php, drawn by app/Http/Controllers/Hr4/Diagnostics/ReportsController.php.
 *
 * Values from the controller: $branchId, $branches, $byBranch, $byCostCenter, $column, $dateError, $departmentId, $exportUrl, $filterLabels, $from, $icon, $ledger, $rows, $status, $to, $totals.
 */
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
    <?php if ($totals['unbilled']): ?><div class="hr-stat-note"><a class="hr-link" href="<?= hr_e(app_url('/hr4/diagnostics/requests.php') . '?status=' . rawurlencode(DIAG_COMPLETED)) ?>">Encode SOAs →</a></div><?php endif; ?></div>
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
    <tr><td data-label="Ref #"><a class="hr-link" href="<?= hr_e(app_url('/hr4/diagnostics/requests.php') . '?id=' . rawurlencode($r['request_id'])) ?>"><?= hr_e($r['ref_no']) ?></a></td>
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
