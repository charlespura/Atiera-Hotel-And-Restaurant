<?php

namespace Atiera\Log1\Logistics;

use RuntimeException;

/**
 * LOG1 Purchase requests: a department asks, its head approves (never their own), Finance checks the FIN
 * budget per expense account and commits it (over budget only with a Finance Manager's written reason),
 * then Procurement orders it. Cancelling frees the committed budget.
 */
final class RequestService
{
    public function find(string $id): ?array
    {
        return hr_one("SELECT pr.*, d.name AS department_name, CONCAT(e.first_name, ' ', e.last_name) AS requester, e.user_id AS requester_user_id
                         FROM purchase_requests pr LEFT JOIN departments d ON d.department_id = pr.department_id
                         LEFT JOIN employees e ON e.employee_id = pr.employee_id WHERE pr.pr_id = ?", [$id]);
    }

    public function lines(string $id): array
    {
        return hr_all('SELECT l.*, i.sku, i.category FROM purchase_request_lines l LEFT JOIN inventory_items i ON i.item_id = l.item_id WHERE l.pr_id = ? ORDER BY l.line_id', [$id]);
    }

    /** Estimated cost per budget account. */
    public static function need(array $lines): array
    {
        $need = [];
        foreach ($lines as $line) {
            $need[$line['account_code']] = ($need[$line['account_code']] ?? 0) + (float) $line['qty'] * (float) $line['est_unit_cost'];
        }
        return $need;
    }

    /** Did this user raise the request? */
    public static function isMine(array $pr, array $me): bool
    {
        return ($me['employee_id'] && $pr['employee_id'] === $me['employee_id']) || $pr['created_by'] === $me['user_id'];
    }

    /** The budget check of a request for the year. */
    public function check(int $year, array $pr): array
    {
        return fin_budget_check($year, $pr['department_id'], self::need($this->lines($pr['pr_id'])));
    }

    /**
     * Raises a request for the department from the form lines (item_id, description, unit, qty, cost, account)
     * and tells the department head; returns [id, number].
     */
    public function create(?string $departmentId, string $purpose, ?string $neededBy, array $rows, array $me, ?string $helpdeskTicketId = null): array
    {
        $purpose = mb_substr($purpose, 0, 255);
        if (!$me['employee_id']) {
            throw new RuntimeException('Your account is not linked to an employee record. Please contact HR.');
        }
        if (!$departmentId || !hr_can('purchase.request', ['department_id' => $departmentId, 'employee_id' => $me['employee_id']])) {
            throw new RuntimeException('Choose a department you may request for.');
        }
        $helpdeskTicket = $helpdeskTicketId ? hr_one('SELECT ticket_id, ticket_no, department_id, requester_user_id FROM helpdesk_tickets WHERE ticket_id = ?', [$helpdeskTicketId]) : null;
        if ($helpdeskTicketId && (!$helpdeskTicket || $helpdeskTicket['department_id'] !== $departmentId)) {
            throw new RuntimeException('The related helpdesk ticket does not belong to this department.');
        }
        if ($purpose === '') {
            throw new RuntimeException('Write what the purchase is for.');
        }
        $validAccounts = array_column(fin_accounts(['Expense', 'Asset']), 'account_code');
        $lines = [];
        foreach (array_slice($rows, 0, 20) as $row) {
            $qty = erp_number($row['qty']);
            $cost = erp_number($row['cost']);
            $item = $row['item_id'] !== '' ? hr_one('SELECT * FROM inventory_items WHERE item_id = ? AND is_active = 1', [$row['item_id']]) : null;
            if ($row['item_id'] !== '' && !$item) {
                throw new RuntimeException('One of the items is no longer active.');
            }
            $description = mb_substr($row['description'] !== '' ? $row['description'] : ($item['name'] ?? ''), 0, 255);
            if ($description === '' || $qty <= 0 || $cost <= 0) {
                throw new RuntimeException('Every line needs an item or description, a quantity and an estimated unit cost.');
            }
            $account = $item ? log_item_accounts($item['category'])[1] : ($row['account'] !== '' ? $row['account'] : '5900');
            if (!in_array($account, $validAccounts, true)) {
                throw new RuntimeException('Choose an expense or asset account for "' . $description . '".');
            }
            $lines[] = [$item['item_id'] ?? null, $description, mb_substr($item['unit'] ?? ($row['unit'] ?: 'pc'), 0, 16), $qty, round($cost, 2), $account];
        }
        if (!$lines) {
            throw new RuntimeException('Add at least one line.');
        }
        $id = hr_uuid();
        $total = fin_round(array_sum(array_map(static fn ($l) => $l[3] * $l[4], $lines)));
        $number = erp_tx(static function () use ($id, $departmentId, $me, $purpose, $neededBy, $total, $lines, $helpdeskTicketId, $helpdeskTicket) {
            $number = erp_next_no('PR');
            hr_exec(
                'INSERT INTO purchase_requests (pr_id, pr_no, department_id, employee_id, purpose, needed_by, estimated_total, created_by, helpdesk_ticket_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $number, $departmentId, $me['employee_id'], $purpose, $neededBy, $total, $me['user_id'], $helpdeskTicketId]
            );
            foreach ($lines as $l) {
                hr_exec(
                    'INSERT INTO purchase_request_lines (line_id, pr_id, item_id, description, unit, qty, est_unit_cost, account_code) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [hr_uuid(), $id, ...$l]
                );
            }
            if ($helpdeskTicket) {
                hr_exec(
                    "INSERT INTO helpdesk_history (history_id, ticket_id, actor_user_id, event_type, new_value, note) VALUES (?, ?, ?, 'purchase', ?, ?)",
                    [hr_uuid(), $helpdeskTicketId, $me['user_id'], $number, 'Related purchase request created.']
                );
                hr_audit('helpdesk.ticket.purchase_request', ['ticket_no' => $helpdeskTicket['ticket_no'], 'purchase_request' => $number]);
                if ($helpdeskTicket['requester_user_id'] !== $me['user_id']) {
                    hr_notify('employee', $helpdeskTicket['requester_user_id'], $departmentId, 'helpdesk', $helpdeskTicketId, 'Related purchase request created', $number . ' was sent to the department head.');
                }
            }
            return $number;
        });
        hr_audit('log1.pr.create', ['pr_no' => $number, 'total' => $total]);
        hr_notify_permission(
            'purchase.approve',
            $departmentId,
            'purchase_requests',
            $id,
            'Purchase request to approve',
            $me['name'] . " requested $number (" . hr_money($total) . "): $purpose."
        );
        return [$id, $number];
    }

    /** The department head approves (on to the budget check) or rejects (with a reason) a pending request. */
    public function review(array $pr, bool $approve, string $note, array $me): void
    {
        if ($pr['status'] !== 'Pending') {
            throw new RuntimeException('This request is no longer waiting for the department head.');
        }
        if (self::isMine($pr, $me)) {
            throw new RuntimeException('You cannot approve your own request. Another approver must review it.');
        }
        if (!$approve && $note === '') {
            throw new RuntimeException('Write why the request is rejected.');
        }
        $action = $approve ? 'approve' : 'reject';
        hr_exec(
            "UPDATE purchase_requests SET status = ?, manager_by = ?, manager_at = NOW(), review_note = ? WHERE pr_id = ? AND status = 'Pending'",
            [$approve ? 'Budget check' : 'Rejected', $me['user_id'], $note ?: null, $pr['pr_id']]
        );
        hr_audit('log1.pr.' . $action, ['pr_no' => $pr['pr_no'], 'note' => $note]);
        if ($approve) {
            hr_notify_permission(
                'budget.check',
                null,
                'purchase_requests',
                $pr['pr_id'],
                'Budget check needed',
                $pr['pr_no'] . ' (' . $pr['department_name'] . ', ' . hr_money($pr['estimated_total']) . ') was approved by the department head.'
            );
        }
        if ($pr['requester_user_id']) {
            hr_notify(
                'employee',
                $pr['requester_user_id'],
                null,
                'purchase_requests',
                $pr['pr_id'],
                $pr['pr_no'] . ($approve ? ' approved by your department head' : ' rejected'),
                $approve ? 'It is now with Finance for the budget check.' : "Reason: $note"
            );
        }
    }

    /** Finance returns a request in the budget check to the requester, with a reason. */
    public function budgetReject(array $pr, string $note, array $me): void
    {
        $this->checkBudgetStep($pr, $me);
        if ($note === '') {
            throw new RuntimeException('Write why the request is returned.');
        }
        hr_exec("UPDATE purchase_requests SET status = 'Rejected', budget_by = ?, budget_at = NOW(), review_note = ? WHERE pr_id = ?", [$me['user_id'], $note, $pr['pr_id']]);
        hr_audit('log1.pr.budget_reject', ['pr_no' => $pr['pr_no'], 'note' => $note]);
        if ($pr['requester_user_id']) {
            hr_notify('employee', $pr['requester_user_id'], null, 'purchase_requests', $pr['pr_id'], $pr['pr_no'] . ' returned by Finance', "Reason: $note");
        }
    }

    /**
     * Finance approves a request in the budget check and commits its budget. Over budget it needs $override:
     * $requireOverride() then stops anyone who is not a Finance Manager, and a reason of 10+ characters.
     */
    public function budgetApprove(array $pr, int $year, bool $override, string $note, array $me, callable $requireOverride): void
    {
        $this->checkBudgetStep($pr, $me);
        $need = self::need($this->lines($pr['pr_id']));
        $check = fin_budget_check($year, $pr['department_id'], $need);
        if (!$check['ok'] && !$override) {
            throw new RuntimeException('Over budget: ' . fin_budget_summary($check) . '. Only a Finance Manager can approve it over budget.');
        }
        if ($override) {
            $requireOverride();
            if ($check['ok']) {
                throw new RuntimeException('This request is within budget. Use Approve.');
            }
            if (mb_strlen($note) < 10) {
                throw new RuntimeException('Write the reason for approving over budget (at least 10 characters).');
            }
        }
        erp_tx(static function () use ($pr, $me, $note, $override, $check, $need, $year) {
            hr_exec(
                "UPDATE purchase_requests SET status = 'Approved', budget_by = ?, budget_at = NOW(), over_budget = ?, review_note = COALESCE(?, review_note) WHERE pr_id = ? AND status = 'Budget check'",
                [$me['user_id'], $override ? 1 : 0, $note ?: null, $pr['pr_id']]
            );
            fin_budget_record('purchase_requests', $pr['pr_id'], 'Committed', $year, $pr['department_id'], $need);
            if ($override) {
                fin_budget_override('purchase_requests', $pr['pr_id'], $pr['department_id'], $check, $note);
            }
        });
        hr_audit('log1.pr.budget_approve', ['pr_no' => $pr['pr_no'], 'over_budget' => $override]);
        hr_notify_permission(
            'purchase.order',
            null,
            'purchase_requests',
            $pr['pr_id'],
            'Purchase request ready to order',
            $pr['pr_no'] . ' (' . $pr['department_name'] . ') passed the budget check. Get quotations and create the PO.'
        );
        if ($pr['requester_user_id']) {
            hr_notify('employee', $pr['requester_user_id'], null, 'purchase_requests', $pr['pr_id'], $pr['pr_no'] . ' approved', 'Procurement will now get quotations and order it.');
        }
    }

    private function checkBudgetStep(array $pr, array $me): void
    {
        if ($pr['status'] !== 'Budget check') {
            throw new RuntimeException('This request is not waiting for a budget check.');
        }
        if (self::isMine($pr, $me)) {
            throw new RuntimeException('You requested this purchase, so someone else in Finance must check the budget.');
        }
    }

    /** Cancels a request not yet ordered and frees its committed budget. */
    public function cancel(array $pr): void
    {
        if (!in_array($pr['status'], ['Pending', 'Budget check', 'Approved'], true)) {
            throw new RuntimeException('Only a request that is not yet ordered can be cancelled.');
        }
        erp_tx(static function () use ($pr) {
            hr_exec("UPDATE purchase_requests SET status = 'Cancelled' WHERE pr_id = ?", [$pr['pr_id']]);
            fin_budget_release('purchase_requests', $pr['pr_id']);
        });
        hr_audit('log1.pr.cancel', ['pr_no' => $pr['pr_no']]);
    }

    /** Number of requests in a status. */
    public function count(string $status): int
    {
        return (int) hr_val('SELECT COUNT(*) FROM purchase_requests WHERE status = ?', [$status]);
    }

    /** Requests matching a WHERE condition on pr, newest first, with the latest PO number. */
    public function list(string $where, array $params): array
    {
        return hr_all("SELECT pr.*, d.name AS department_name, CONCAT(e.first_name, ' ', e.last_name) AS requester,
                           (SELECT po_no FROM purchase_orders po WHERE po.pr_id = pr.pr_id AND po.status <> 'Cancelled' ORDER BY po.created_at DESC LIMIT 1) AS po_no
                      FROM purchase_requests pr LEFT JOIN departments d ON d.department_id = pr.department_id LEFT JOIN employees e ON e.employee_id = pr.employee_id
                     WHERE $where ORDER BY pr.created_at DESC", $params);
    }
}
