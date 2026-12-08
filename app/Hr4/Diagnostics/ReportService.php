<?php

namespace Atiera\Hr4\Diagnostics;

/**
 * Diagnostic Reports & Billing Analytics: totals, utilization and cost by cost center and by clinic, and the
 * diagnostic & SOA ledger, within the departments the user may bill for.
 */
final class ReportService
{
    public function __construct()
    {
        require_once APP_ROOT . '/app/Hr4/Diagnostics/diagnostics.php';
    }

    /** [totals, by cost center, by clinic, ledger] for the filters (each filter optional). */
    public function report(?string $from, ?string $to, string $branchId, string $departmentId, string $status): array
    {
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

        return [$totals, $byCostCenter, $byBranch, $ledger];
    }

    /** Every clinic, active or not, for the filter. */
    public function branches(): array
    {
        return hr_all('SELECT branch_id, name FROM diag_branches ORDER BY name');
    }

    public function departmentName(string $departmentId): string
    {
        return (string) hr_val('SELECT name FROM departments WHERE department_id = ?', [$departmentId]);
    }
}
