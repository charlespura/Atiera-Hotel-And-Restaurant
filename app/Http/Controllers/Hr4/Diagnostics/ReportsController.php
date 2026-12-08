<?php

/**
 * HR4 Diagnostic Scheduling: Reports & Billing Analytics. Live totals, utilization and cost by cost center
 * and by clinic, and the detailed diagnostic & SOA ledger, filtered by schedule date, clinic, cost center and
 * status. Exports go through the shared report export (CSV / Excel, logged and password-protected per
 * Settings → Export protection, key "diagnostics").
 * (/hr4/diagnostics/reports.php through public/router.php, which signs the user in first.)
 * The queries are in app/Hr4/Diagnostics/ReportService.php; the page is resources/views/hr4/diagnostics/reports.php.
 */

use Atiera\Hr4\Diagnostics\ReportService;

require_once APP_ROOT . '/app/Hr4/Diagnostics/diagnostics.php';
hr_require('diagnostic.bill');

$reports = new ReportService();

$from = hr_date_in('from');
$to = hr_date_in('to');
$dateError = $from && $to && $to < $from;
if ($dateError) {
    $to = null;
}
$branchId = hr_get('branch');
$departmentId = hr_get('department');
$status = in_array(hr_get('status'), DIAG_STATUSES, true) ? hr_get('status') : '';

[$totals, $byCostCenter, $byBranch, $ledger] = $reports->report($from, $to, $branchId, $departmentId, $status);

$branches = $reports->branches();
$filterLabels = array_filter([
    'Date from' => $from, 'Date to' => $to,
    'Diagnostic branch' => $branchId !== '' ? (array_column($branches, 'name', 'branch_id')[$branchId] ?? '') : '',
    'Cost center' => $departmentId !== '' ? $reports->departmentName($departmentId) : '',
    'Status' => $status,
]);

$export = strtolower(hr_get('export'));
if (in_array($export, ['csv', 'xlsx'], true)) {
    require_once APP_ROOT . '/app/Support/system/export.php';
    $ctx = hr_export_begin('diagnostics', $export, 'Diagnostic & SOA ledger');
    $rows = array_map(static fn ($r) => [$r['ref_no'], $r['patient_name'], $r['cost_center'], $r['branch_name'], $r['schedule_date'], $r['actual_checkup_date'] ?? '',
        $r['status'], $r['soa_ref'] ?? '', $r['soa_date'] ?? '', $r['soa_amount'] !== null && $r['status'] === DIAG_BILLED ? number_format((float) $r['soa_amount'], 2, '.', '') : '',
        $r['soa_due_date'] ?? ''], $ledger);
    hr_export_table(
        $ctx,
        'Diagnostic Scheduling & SOA Billing Report',
        ['Ref #', 'Patient name', 'Cost center', 'Diagnostic branch', 'Schedule date', 'Actual check-up', 'Status', 'SOA ref #', 'SOA date', 'Amount (PHP)', 'Due date'],
        $rows,
        ['filters' => $filterLabels, 'page' => 'hr4/diagnostics/reports.php',
                'subtitle' => 'Total requests ' . (int) $totals['total'] . ' · completed/billed ' . (int) $totals['done'] . ' · unbilled ' . (int) $totals['unbilled']
                    . ' · total billed PHP ' . number_format((float) $totals['billed'], 2)]
    );
}
$exportUrl = static fn (string $format) => hr_self(array_filter(['from' => $from, 'to' => $to, 'branch' => $branchId, 'department' => $departmentId, 'status' => $status]) + ['export' => $format]);

require APP_ROOT . '/resources/views/hr4/diagnostics/reports.php';
