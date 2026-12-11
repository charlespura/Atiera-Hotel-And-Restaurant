<?php

namespace App\Http\Controllers\Hr4\Diagnostics;

use App\Hr4\Diagnostics\Diagnostics;
use App\Hr4\Diagnostics\ReportService;
use App\Support\Lookups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * HR4 Diagnostic Scheduling: Reports & Billing Analytics (legacy hr4/diagnostics/reports.php). Totals, utilization
 * and cost by cost center and by clinic, and the diagnostic & SOA ledger, filtered by schedule date, clinic, cost
 * center and status. CSV / Excel exports go through the shared protected export (key "diagnostics").
 */
final class ReportsController
{
    use ReadsForm;

    private const BASE = '/hr4/diagnostics/reports';

    public function legacy(Request $request): RedirectResponse
    {
        return $this->legacyRedirect($request, self::BASE);
    }

    public function index(Request $request, ReportService $reports): ?Response
    {
        $user = $request->user();
        $from = $this->date($request, 'from');
        $to = $this->date($request, 'to');
        $dateError = $from && $to && $to < $from;
        if ($dateError) {
            $to = null;
        }
        $branchId = $this->text($request, 'branch');
        $departmentId = $this->text($request, 'department');
        $status = in_array($this->text($request, 'status'), Diagnostics::STATUSES, true) ? $this->text($request, 'status') : '';

        [$totals, $byCostCenter, $byBranch, $ledger] = $reports->report($user, $from, $to, $branchId, $departmentId, $status);
        $branches = $reports->branches();
        $filterLabels = array_filter([
            'Date from' => $from, 'Date to' => $to,
            'Diagnostic branch' => $branchId !== '' ? (array_column($branches, 'name', 'branch_id')[$branchId] ?? '') : '',
            'Cost center' => $departmentId !== '' ? $reports->departmentName($departmentId) : '',
            'Status' => $status,
        ]);

        $export = strtolower($this->text($request, 'export'));
        if (in_array($export, ['csv', 'xlsx'], true)) {
            $legacy = $request->attributes->get('atiera.legacy_session');
            abort_unless(is_array($legacy) && $legacy['user_id'] === $user->user_id, 403, 'Sign in again before exporting this report.');
            $this->export($export, $ledger, $totals, $filterLabels);

            return null;
        }

        return Inertia::render('hr4/diagnostics/reports', [
            'filters' => ['from' => $from ?? '', 'to' => $to ?? '', 'branch' => $branchId, 'department' => $departmentId, 'status' => $status],
            'dateError' => $dateError,
            'filterLabels' => $filterLabels,
            'totals' => $totals,
            'byCostCenter' => $byCostCenter,
            'byBranch' => $byBranch,
            'ledger' => array_map(static fn (array $r): array => ['soa_amount' => $r['soa_amount'] !== null ? (float) $r['soa_amount'] : null] + $r, $ledger),
            'branches' => array_map(static fn (array $b): array => ['value' => $b['branch_id'], 'label' => $b['name']], $branches),
            'departments' => array_map(static fn (array $d): array => ['value' => $d['department_id'], 'label' => $d['name']], Lookups::departments()),
            'statuses' => Diagnostics::STATUSES,
            'exportQuery' => http_build_query(array_filter(['from' => $from, 'to' => $to, 'branch' => $branchId, 'department' => $departmentId, 'status' => $status])),
        ]);
    }

    /** Streams the ledger through the legacy protected export (logged, and password-protected per Settings → Export protection). */
    private function export(string $format, array $ledger, array $totals, array $filterLabels): void
    {
        require_once base_path('legacy/app/System/export.php');
        foreach (['hr_export_begin', 'hr_export_table'] as $function) {
            if (! is_callable($function)) {
                throw new RuntimeException('The protected export is not available.');
            }
        }
        $context = hr_export_begin('diagnostics', $format, 'Diagnostic & SOA ledger');
        $rows = array_map(static fn (array $r): array => [$r['ref_no'], $r['patient_name'], $r['cost_center'], $r['branch_name'], $r['schedule_date'], $r['actual_checkup_date'] ?? '',
            $r['status'], $r['soa_ref'] ?? '', $r['soa_date'] ?? '', $r['soa_amount'] !== null && $r['status'] === Diagnostics::BILLED ? number_format((float) $r['soa_amount'], 2, '.', '') : '',
            $r['soa_due_date'] ?? ''], $ledger);
        hr_export_table(
            $context,
            'Diagnostic Scheduling & SOA Billing Report',
            ['Ref #', 'Patient name', 'Cost center', 'Diagnostic branch', 'Schedule date', 'Actual check-up', 'Status', 'SOA ref #', 'SOA date', 'Amount (PHP)', 'Due date'],
            $rows,
            ['filters' => $filterLabels, 'page' => 'hr4/diagnostics/reports.php',
                'subtitle' => 'Total requests '.$totals['total'].' · completed/billed '.$totals['done'].' · unbilled '.$totals['unbilled']
                    .' · total billed PHP '.number_format($totals['billed'], 2)],
        );
    }
}
