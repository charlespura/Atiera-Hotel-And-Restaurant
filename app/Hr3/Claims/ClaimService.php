<?php

namespace Atiera\Hr3\Claims;

/**
 * HR3 Claims pages' data: one claim with its expenses and receipts, the lists of claims by employee, and the choices
 * the forms offer. The claim rules (create, expenses, submit, endorse, approve, return, reject, cancel) are in
 * app/Support/hr3/claims.php; this class only reads.
 */
final class ClaimService
{
    public const STATUSES = ['Initiated', 'Submitted', 'Endorsed', 'Approved', 'Paid', 'Rejected', 'Cancelled'];
    public const AMOUNT_RANGES = ['0-1000' => 'Below 1,000', '1000-5000' => '1,000 - 5,000', '5000-10000' => '5,000 - 10,000', '10000-50000' => '10,000 - 50,000', '50000+' => 'Above 50,000'];
    public const CLAIM_AGES = ['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'quarter' => 'This quarter', 'year' => 'This year'];

    /** A claim with its event name. */
    public function find(string $claimId): ?array
    {
        return hr_one('SELECT c.*, e.event_name FROM claims c LEFT JOIN claim_event_types e ON c.event_type_id = e.event_type_id WHERE c.claim_id = ?', [$claimId]);
    }

    public function expenses(string $claimId): array
    {
        return hr_all('SELECT ex.*, t.expense_name FROM claim_expenses ex LEFT JOIN claim_expense_types t ON ex.expense_type_id = t.expense_type_id
                        WHERE ex.claim_id = ? ORDER BY ex.expense_date, ex.created_at', [$claimId]);
    }

    public function attachments(string $claimId): array
    {
        return hr_all('SELECT * FROM claim_attachments WHERE claim_id = ? ORDER BY date_added', [$claimId]);
    }

    /** Names of the people who endorsed, approved or cancelled a claim, by employee_id. */
    public function deciderNames(array $claim): array
    {
        $people = hr_all(
            "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id IN (?, ?, ?)",
            [(string) $claim['endorsed_by'], (string) $claim['approved_by'], (string) $claim['cancelled_by']]
        );
        return array_column($people, 'name', 'employee_id');
    }

    /** Expense types a claim line can use. */
    public function activeExpenseTypes(): array
    {
        return hr_all('SELECT expense_type_id, expense_name, max_amount, receipt_required FROM claim_expense_types WHERE is_active = 1 ORDER BY expense_name');
    }

    /** An employee's latest claims (100), for My claims. */
    public function claimsOf(string $employeeId): array
    {
        return hr_all('SELECT c.claim_id, c.reference_id, c.status, c.currency_code, c.total_amount, c.created_at, e.event_name
                         FROM claims c LEFT JOIN claim_event_types e ON e.event_type_id = c.event_type_id
                        WHERE c.employee_id = ? ORDER BY c.created_at DESC LIMIT 100', [$employeeId]);
    }

    /** Every claim of an employee, newest first, for the employee's claims page. */
    public function allClaimsOf(string $employeeId): array
    {
        return hr_all('SELECT c.claim_id, c.reference_id, et.event_name, c.currency_code, DATE(c.created_at) AS submitted_date, c.status, c.total_amount, c.remarks
                         FROM claims c LEFT JOIN claim_event_types et ON c.event_type_id = et.event_type_id
                        WHERE c.employee_id = ? ORDER BY c.created_at DESC', [$employeeId]);
    }

    /** An employee with their department and position names. */
    public function employee(string $employeeId): ?array
    {
        return hr_one('SELECT e.*, d.name AS department_name, p.title AS position_title FROM employees e
                         LEFT JOIN departments d ON e.department_id = d.department_id LEFT JOIN positions p ON e.position_id = p.position_id
                        WHERE e.employee_id = ?', [$employeeId]);
    }

    public function activeEvents(): array
    {
        return hr_all('SELECT event_type_id, event_name FROM claim_event_types WHERE is_active = 1 ORDER BY event_name');
    }

    public function activeEventNames(): array
    {
        return hr_all('SELECT event_name FROM claim_event_types WHERE is_active = 1 ORDER BY event_name');
    }

    public function activeCurrencies(): array
    {
        return hr_all('SELECT currency_code, currency_name FROM currencies WHERE is_active = 1 ORDER BY currency_code');
    }

    public function activeCurrencyCodes(): array
    {
        return hr_all('SELECT currency_code FROM currencies WHERE is_active = 1 ORDER BY currency_code');
    }

    public function departments(): array
    {
        return hr_all('SELECT department_id, name FROM departments ORDER BY name');
    }

    /** The department of an employee. */
    public function departmentOf(string $employeeId): mixed
    {
        return hr_val('SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1', [$employeeId]);
    }

    /**
     * The viewer's claims.approve scope as SQL on claims c / employees e: [sql, args]. $scope is 'all', 'department'
     * (needs $departmentId; none = nothing) or 'own'.
     */
    public static function scopeSql(string $scope, ?string $departmentId, string $employeeId): array
    {
        if ($scope === 'department') {
            return $departmentId ? [' AND e.department_id = ?', [$departmentId]] : [' AND 1 = 0', []];
        }
        if ($scope === 'own') {
            return [' AND c.employee_id = ?', [$employeeId]];
        }
        return ['', []];
    }

    /** Dashboard numbers for every claim in scope (scopeSql()). */
    public function metrics(string $scopeSql, array $scopeArgs): array
    {
        $metrics = hr_one("SELECT COUNT(DISTINCT c.employee_id) AS employees, COUNT(*) AS total,
                                  SUM(c.status IN ('Submitted', 'Endorsed')) AS pending, SUM(c.status = 'Approved') AS approved,
                                  SUM(c.status = 'Paid') AS paid, SUM(c.status = 'Cancelled') AS cancelled,
                                  IFNULL(SUM(c.total_amount), 0) AS amount,
                                  SUM(c.created_at >= CURDATE() AND c.status IN ('Submitted', 'Approved')) AS today
                             FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE 1 = 1 $scopeSql", $scopeArgs) ?: [];
        $decided = (int) $metrics['pending'] + (int) $metrics['approved'];
        $metrics['rate'] = $decided > 0 ? round((int) $metrics['approved'] / $decided * 100, 1) : 0;
        $metrics['average'] = (int) $metrics['total'] > 0 ? (float) $metrics['amount'] / (int) $metrics['total'] : 0;
        return $metrics;
    }

    /** Claims in scope (scopeSql()) grouped by employee, with the Claims to review filters. */
    public function byEmployee(string $scopeSql, array $scopeArgs, array $filters): array
    {
        $sql = "SELECT c.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS employee_name, d.name AS department_name,
                       COUNT(c.claim_id) AS total_claims,
                       SUM(c.status = 'Initiated') AS initiated_claims, SUM(c.status IN ('Submitted', 'Endorsed')) AS pending_claims,
                       SUM(c.status = 'Approved') AS approved_claims, SUM(c.status = 'Paid') AS paid_claims,
                       SUM(c.status = 'Rejected') AS rejected_claims, SUM(c.status = 'Cancelled') AS cancelled_claims,
                       IFNULL(SUM(c.total_amount), 0) AS total_amount
                  FROM claims c JOIN employees e ON e.employee_id = c.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
                 WHERE 1 = 1 $scopeSql";
        $args = $scopeArgs;
        if ($filters['employee_name'] !== '') {
            $sql .= " AND CONCAT(e.first_name, ' ', e.last_name) LIKE ?";
            $args[] = '%' . $filters['employee_name'] . '%';
        }
        if ($filters['reference_id'] !== '') {
            $sql .= ' AND c.reference_id LIKE ?';
            $args[] = '%' . $filters['reference_id'] . '%';
        }
        if ($filters['department_id'] !== '') {
            $sql .= ' AND e.department_id = ?';
            $args[] = $filters['department_id'];
        }
        if ($filters['event_type'] !== '') {
            $sql .= ' AND c.event_type_id IN (SELECT event_type_id FROM claim_event_types WHERE event_name = ?)';
            $args[] = $filters['event_type'];
        }
        if (in_array($filters['status'], self::STATUSES, true)) {
            $sql .= ' AND c.status = ?';
            $args[] = $filters['status'];
        }
        if ($filters['from_date'] !== '') {
            $sql .= ' AND DATE(c.created_at) >= ?';
            $args[] = $filters['from_date'];
        }
        if ($filters['to_date'] !== '') {
            $sql .= ' AND DATE(c.created_at) <= ?';
            $args[] = $filters['to_date'];
        }
        if ($filters['currency'] !== '') {
            $sql .= ' AND c.currency_code = ?';
            $args[] = $filters['currency'];
        }
        $sql .= [
            '0-1000' => ' AND c.total_amount BETWEEN 0 AND 1000', '1000-5000' => ' AND c.total_amount BETWEEN 1000 AND 5000',
            '5000-10000' => ' AND c.total_amount BETWEEN 5000 AND 10000', '10000-50000' => ' AND c.total_amount BETWEEN 10000 AND 50000',
            '50000+' => ' AND c.total_amount > 50000',
        ][$filters['amount_range']] ?? '';
        $ageStart = [
            'today' => date('Y-m-d'), 'week' => date('Y-m-d', strtotime('monday this week')), 'month' => date('Y-m-01'),
            'quarter' => date('Y-m-d', mktime(0, 0, 0, intdiv((int) date('n') - 1, 3) * 3 + 1, 1)), 'year' => date('Y-01-01'),
        ][$filters['claim_age']] ?? null;
        if ($ageStart) {
            $sql .= ' AND DATE(c.created_at) >= ?';
            $args[] = $ageStart;
        }
        if ($filters['current_only']) {
            $sql .= ' AND e.status IN (1, 2)'; // 1 Active, 2 On leave
        }
        return hr_all($sql . ' GROUP BY c.employee_id ORDER BY employee_name', $args);
    }

    /**
     * Every current employee in the viewer's scope ('all', 'department' or 'own') with their claim counts and total.
     */
    public function employeesWithClaims(string $scope, ?string $employeeId): array
    {
        $query = "
    SELECT 
        e.employee_id,
        CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
        e.department_id,
        d.name AS department_name,
        COUNT(c.claim_id) AS total_claims,
        SUM(CASE WHEN c.status IN ('Submitted', 'Endorsed') THEN 1 ELSE 0 END) AS pending_claims,
        SUM(CASE WHEN c.status = 'Approved' THEN 1 ELSE 0 END) AS approved_claims,
        SUM(CASE WHEN c.status = 'Paid' THEN 1 ELSE 0 END) AS paid_claims,
        SUM(CASE WHEN c.status = 'Rejected' THEN 1 ELSE 0 END) AS rejected_claims,
        IFNULL(SUM(c.total_amount), 0) AS total_amount
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN claims c ON e.employee_id = c.employee_id
    WHERE e.status IN (1, 2) -- status is numeric: 1 Active, 2 On Leave
";
        $params = [];
        if ($scope === 'department') {
            // The manager's department.
            $deptRow = hr_one('SELECT department_id FROM employees WHERE employee_id = ?', [(string) $employeeId]);
            if ($deptRow) {
                $query .= ' AND e.department_id = ?';
                $params[] = (string) $deptRow['department_id']; // department IDs are text
            } else {
                $query .= ' AND 1=0';
            }
        } elseif ($scope === 'own') {
            $query .= ' AND e.employee_id = ?';
            $params[] = (string) $employeeId;
        }
        $query .= ' GROUP BY e.employee_id ORDER BY employee_name';
        return hr_all($query, $params);
    }

    /** Department budgets per period (department_budget_summary). */
    public function budgets(): array
    {
        return hr_all('SELECT id, department_code, period, currency, total_budget, allocated, spent, updated_at FROM department_budget_summary ORDER BY department_code, period');
    }
}
