<?php

namespace App\Hr3\Claims;

use App\Support\Db;

/** Read models for claim filing, expenses, receipts and the employee's latest claims. */
final class ClaimService
{
    public function find(string $claimId): ?array
    {
        return Db::one('SELECT c.*, e.event_name FROM claims c LEFT JOIN claim_event_types e ON c.event_type_id = e.event_type_id WHERE c.claim_id = ?', [$claimId]);
    }

    public function expenses(string $claimId): array
    {
        return Db::all('SELECT ex.*, t.expense_name FROM claim_expenses ex LEFT JOIN claim_expense_types t ON ex.expense_type_id = t.expense_type_id
                        WHERE ex.claim_id = ? ORDER BY ex.expense_date, ex.created_at', [$claimId]);
    }

    public function attachments(string $claimId): array
    {
        return Db::all('SELECT * FROM claim_attachments WHERE claim_id = ? ORDER BY date_added', [$claimId]);
    }

    public function deciderNames(array $claim): array
    {
        $people = Db::all(
            "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id IN (?, ?, ?)",
            [(string) $claim['endorsed_by'], (string) $claim['approved_by'], (string) $claim['cancelled_by']]
        );
        return array_column($people, 'name', 'employee_id');
    }

    public function activeExpenseTypes(): array
    {
        return Db::all('SELECT expense_type_id, expense_name, max_amount, receipt_required FROM claim_expense_types WHERE is_active = 1 ORDER BY expense_name');
    }

    public function claimsOf(string $employeeId): array
    {
        return Db::all('SELECT c.claim_id, c.reference_id, c.status, c.currency_code, c.total_amount, c.created_at, e.event_name
                         FROM claims c LEFT JOIN claim_event_types e ON e.event_type_id = c.event_type_id
                        WHERE c.employee_id = ? ORDER BY c.created_at DESC LIMIT 100', [$employeeId]);
    }

    public function activeEvents(): array
    {
        return Db::all('SELECT event_type_id, event_name FROM claim_event_types WHERE is_active = 1 ORDER BY event_name');
    }

    public function activeCurrencies(): array
    {
        return Db::all('SELECT currency_code, currency_name FROM currencies WHERE is_active = 1 ORDER BY currency_code');
    }
}
