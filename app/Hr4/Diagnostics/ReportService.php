<?php

namespace App\Hr4\Diagnostics;

use App\Models\User;
use App\Support\Access;
use App\Support\Db;

/**
 * Diagnostic Reports & Billing Analytics (legacy app/Hr4/Diagnostics/ReportService.php): totals, utilization and
 * cost by cost center and by clinic, and the diagnostic & SOA ledger, within the departments the user may bill for.
 */
final class ReportService
{
    public function __construct(private Access $access) {}

    /**
     * [totals, by cost center, by clinic, ledger] for the filters (each filter optional).
     *
     * @return array{array<string, float|int>, list<array<mixed>>, list<array<mixed>>, list<array<string, mixed>>}
     */
    public function report(User $user, ?string $from, ?string $to, string $branchId, string $departmentId, string $status): array
    {
        [$scope, $params] = $this->access->scopeWhere($user, 'diagnostic.bill', 'r');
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
        $done = "r.status IN ('".Diagnostics::COMPLETED."', '".Diagnostics::BILLED."')";
        $billed = "CASE WHEN r.status = '".Diagnostics::BILLED."' THEN r.soa_amount ELSE 0 END";

        $totals = Db::one("SELECT COUNT(*) AS total, COALESCE(SUM($done), 0) AS done, COALESCE(SUM(r.status = '".Diagnostics::COMPLETED."'), 0) AS unbilled,
                                  COALESCE(SUM($billed), 0) AS billed
                             FROM diag_requests r WHERE $sqlWhere", $params);
        $byCostCenter = Db::all("SELECT r.cost_center AS label, COUNT(*) AS requests, SUM($done) AS done, SUM($billed) AS billed
                                   FROM diag_requests r WHERE $sqlWhere GROUP BY r.cost_center ORDER BY requests DESC, label", $params);
        $byBranch = Db::all("SELECT b.name AS label, COUNT(*) AS requests, SUM($done) AS done, SUM($billed) AS billed
                               FROM diag_requests r JOIN diag_branches b ON b.branch_id = r.branch_id WHERE $sqlWhere GROUP BY b.branch_id, b.name ORDER BY requests DESC, label", $params);
        $ledger = Db::all("SELECT r.request_id, r.ref_no, r.patient_name, r.cost_center, b.name AS branch_name, r.schedule_date, r.actual_checkup_date, r.status,
                                  r.soa_ref, r.soa_date, r.soa_amount, r.soa_due_date
                             FROM diag_requests r JOIN diag_branches b ON b.branch_id = r.branch_id
                            WHERE $sqlWhere ORDER BY r.schedule_date DESC, r.ref_no DESC", $params);

        $number = static fn (array $row): array => ['requests' => (int) $row['requests'], 'done' => (int) $row['done'], 'billed' => (float) $row['billed']] + $row;

        return [
            ['total' => (int) $totals['total'], 'done' => (int) $totals['done'], 'unbilled' => (int) $totals['unbilled'], 'billed' => (float) $totals['billed']],
            array_map($number, $byCostCenter),
            array_map($number, $byBranch),
            $ledger,
        ];
    }

    /**
     * Every clinic, active or not, for the filter.
     *
     * @return list<array<string, mixed>>
     */
    public function branches(): array
    {
        return Db::all('SELECT branch_id, name FROM diag_branches ORDER BY name');
    }

    public function departmentName(string $departmentId): string
    {
        return (string) Db::val('SELECT name FROM departments WHERE department_id = ?', [$departmentId]);
    }
}
