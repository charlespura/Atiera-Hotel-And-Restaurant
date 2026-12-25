<?php

namespace App\Log1\Logistics;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Models\User;
use App\Shared\Helpdesk\TicketAccess;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;

/** LOG1 purchase requests: department approval, FIN budget check, then procurement. */
final class RequestService
{
    public function __construct(
        private Access $access,
        private AuditTrail $audit,
        private Notifier $notify,
        private BudgetGuard $budgets,
        private TicketAccess $tickets,
    ) {}

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        $name = $this->fullNameSql();

        return Db::one("SELECT pr.*, d.name AS department_name, {$name} AS requester, e.user_id AS requester_user_id
                          FROM purchase_requests pr
                          LEFT JOIN departments d ON d.department_id = pr.department_id
                          LEFT JOIN employees e ON e.employee_id = pr.employee_id
                         WHERE pr.pr_id = ? LIMIT 1", [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function lines(string $id): array
    {
        return Db::all('SELECT l.*, i.sku, i.category FROM purchase_request_lines l LEFT JOIN inventory_items i ON i.item_id = l.item_id WHERE l.pr_id = ? ORDER BY l.line_id', [$id]);
    }

    /**
     * @param list<array<string, mixed>> $lines @return array<string, float>
     * @return array<string, float>
     */
    public static function need(array $lines): array
    {
        $need = [];
        foreach ($lines as $line) {
            $account = (string) $line['account_code'];
            $need[$account] = ($need[$account] ?? 0.0) + (float) $line['qty'] * (float) $line['est_unit_cost'];
        }

        return $need;
    }

    /**
     * @param array<string, mixed> $pr @param array<string, mixed> $me
     * @param array<string, string|null> $me
     */
    public static function isMine(array $pr, array $me): bool
    {
        return (! empty($me['employee_id']) && (string) $pr['employee_id'] === (string) $me['employee_id'])
            || (string) $pr['created_by'] === (string) $me['user_id'];
    }

    /**
     * @param array<string, mixed> $pr @return array<string, mixed>
     * @return array<string, mixed>
     */
    public function check(int $year, array $pr): array
    {
        return $this->budgets->check($year, (string) $pr['department_id'], self::need($this->lines((string) $pr['pr_id'])));
    }

    /** The existing user's department is the default. Company-wide requesters may select another. */
    public function departmentFor(User $user, ?string $requested = null): ?string
    {
        if ($this->access->scope($user, 'purchase.request') === 'all') {
            $departmentId = trim((string) $requested);
        } else {
            $departmentId = (string) ($this->access->for($user)['department_id'] ?? '');
        }
        if ($departmentId === '' || ! Db::val('SELECT 1 FROM departments WHERE department_id = ?', [$departmentId])) {
            return null;
        }

        return $departmentId;
    }

    /** @return array<string, mixed>|null */
    public function helpdeskTicket(User $user, string $id): ?array
    {
        return $this->tickets->visible($user, $id);
    }

    /**
     * @param list<array{item_id?: string, description?: string, unit?: string, qty?: string|int|float, cost?: string|int|float, account?: string}> $rows @param array<string, mixed> $me @return array{0: string, 1: string}
     * @param array<string, string|null> $me
     * @return array{string, mixed}
     */
    public function create(?string $departmentId, string $purpose, ?string $neededBy, array $rows, array $me, User $actor, ?string $helpdeskTicketId = null): array
    {
        $purpose = mb_substr(trim($purpose), 0, 255);
        if (empty($me['employee_id'])) {
            throw new RuleViolation(__('Your account is not linked to an employee record. Please contact HR.'));
        }
        if (! $departmentId || ! $this->access->can($actor, 'purchase.request', [
            'department_id' => $departmentId,
            'employee_id' => $me['employee_id'],
        ])) {
            throw new RuleViolation(__('Choose a department you may request for.'));
        }
        if ($purpose === '') {
            throw new RuleViolation(__('Write what the purchase is for.'));
        }

        $ticket = null;
        if ($helpdeskTicketId !== null && $helpdeskTicketId !== '') {
            $ticket = $this->helpdeskTicket($actor, $helpdeskTicketId);
            if (! $ticket || $ticket['department_id'] !== $departmentId) {
                throw new RuleViolation(__('The related helpdesk ticket does not belong to this department.'));
            }
        }

        $validAccounts = array_column(Db::all("SELECT account_code FROM fin_accounts WHERE is_active = 1 AND type IN ('Expense', 'Asset')"), 'account_code');
        $lines = [];
        foreach (array_slice($rows, 0, 20) as $row) {
            $quantity = $this->number($row['qty'] ?? 0);
            $cost = $this->number($row['cost'] ?? 0);
            $itemId = trim((string) ($row['item_id'] ?? ''));
            $item = $itemId === '' ? null : Db::one('SELECT * FROM inventory_items WHERE item_id = ? AND is_active = 1 LIMIT 1', [$itemId]);
            if ($itemId !== '' && ! $item) {
                throw new RuleViolation(__('One of the items is no longer active.'));
            }
            $description = mb_substr(trim((string) (($row['description'] ?? '') !== '' ? $row['description'] : ($item['name'] ?? ''))), 0, 255);
            if ($description === '' || $quantity <= 0 || $cost <= 0) {
                throw new RuleViolation(__('Every line needs an item or description, a quantity and an estimated unit cost.'));
            }
            $account = $item ? $this->itemExpenseAccount((string) $item['category']) : (trim((string) ($row['account'] ?? '')) ?: '5900');
            if (! in_array($account, $validAccounts, true)) {
                throw new RuleViolation(__('Choose an expense or asset account for ":value1".', ['value1' => $description]));
            }
            $lines[] = [
                'item_id' => $item['item_id'] ?? null,
                'description' => $description,
                'unit' => mb_substr((string) ($item['unit'] ?? ($row['unit'] ?? 'pc')), 0, 16),
                'qty' => $quantity,
                'est_unit_cost' => round($cost, 2),
                'account_code' => $account,
            ];
        }
        if ($lines === []) {
            throw new RuleViolation(__('Add at least one line.'));
        }

        $id = (string) Str::uuid();
        $total = $this->budgets->round(array_sum(array_map(static fn (array $line): float => $line['qty'] * $line['est_unit_cost'], $lines)));
        $number = Db::tx(function () use ($id, $departmentId, $me, $purpose, $neededBy, $total, $lines, $helpdeskTicketId, $ticket): string {
            $number = $this->budgets->nextNumber('PR');
            Db::exec(
                'INSERT INTO purchase_requests (pr_id, pr_no, department_id, employee_id, purpose, needed_by, estimated_total, created_by, helpdesk_ticket_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $number, $departmentId, $me['employee_id'], $purpose, $neededBy, $total, $me['user_id'], $helpdeskTicketId ?: null],
            );
            foreach ($lines as $line) {
                Db::exec(
                    'INSERT INTO purchase_request_lines (line_id, pr_id, item_id, description, unit, qty, est_unit_cost, account_code) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [(string) Str::uuid(), $id, $line['item_id'], $line['description'], $line['unit'], $line['qty'], $line['est_unit_cost'], $line['account_code']],
                );
            }
            if ($ticket) {
                Db::exec(
                    "INSERT INTO helpdesk_history (history_id, ticket_id, actor_user_id, event_type, new_value, note) VALUES (?, ?, ?, 'purchase', ?, ?)",
                    [(string) Str::uuid(), $helpdeskTicketId, $me['user_id'], $number, 'Related purchase request created.'],
                );
            }

            return $number;
        });

        if ($ticket) {
            $this->audit->log('helpdesk.ticket.purchase_request', ['ticket_no' => $ticket['ticket_no'], 'purchase_request' => $number]);
            if ($ticket['requester_user_id'] !== $me['user_id']) {
                $this->notify->user('employee', $ticket['requester_user_id'], $departmentId, 'helpdesk', $helpdeskTicketId, 'Related purchase request created', $number.' was sent to the department head.');
            }
        }
        $this->audit->log('log1.pr.create', ['pr_no' => $number, 'total' => $total]);
        $this->notify->permission(
            'purchase.approve', $departmentId, 'purchase_requests', $id, 'Purchase request to approve',
            $me['name'].' requested '.$number.' ('.Format::money($total).'): '.$purpose.'.',
        );

        return [$id, $number];
    }

    /**
     * @param array<string, mixed> $pr @param array<string, mixed> $me
     * @param array<string, string|null> $me
     */
    public function review(array $pr, bool $approve, string $note, array $me): void
    {
        if ($pr['status'] !== 'Pending') {
            throw new RuleViolation(__('This request is no longer waiting for the department head.'));
        }
        if (self::isMine($pr, $me)) {
            throw new RuleViolation(__('You cannot approve your own request. Another approver must review it.'));
        }
        if (! $approve && $note === '') {
            throw new RuleViolation(__('Write why the request is rejected.'));
        }
        $updated = Db::exec(
            "UPDATE purchase_requests SET status = ?, manager_by = ?, manager_at = CURRENT_TIMESTAMP, review_note = ? WHERE pr_id = ? AND status = 'Pending'",
            [$approve ? 'Budget check' : 'Rejected', $me['user_id'], $note ?: null, $pr['pr_id']],
        );
        if ($updated !== 1) {
            throw new RuleViolation(__('This request is no longer waiting for the department head.'));
        }

        $this->audit->log('log1.pr.'.($approve ? 'approve' : 'reject'), ['pr_no' => $pr['pr_no'], 'note' => $note]);
        if ($approve) {
            $this->notify->permission('budget.check', null, 'purchase_requests', $pr['pr_id'], 'Budget check needed', $pr['pr_no'].' ('.$pr['department_name'].', '.Format::money($pr['estimated_total']).') was approved by the department head.');
        }
        if ($pr['requester_user_id']) {
            $this->notify->user('employee', $pr['requester_user_id'], null, 'purchase_requests', $pr['pr_id'], $pr['pr_no'].($approve ? ' approved by your department head' : ' rejected'), $approve ? 'It is now with Finance for the budget check.' : 'Reason: '.$note);
        }
    }

    /**
     * @param array<string, mixed> $pr @param array<string, mixed> $me
     * @param array<string, string|null> $me
     */
    public function budgetReject(array $pr, string $note, array $me): void
    {
        $this->checkBudgetStep($pr, $me);
        if ($note === '') {
            throw new RuleViolation(__('Write why the request is returned.'));
        }
        $updated = Db::exec("UPDATE purchase_requests SET status = 'Rejected', budget_by = ?, budget_at = CURRENT_TIMESTAMP, review_note = ? WHERE pr_id = ? AND status = 'Budget check'", [$me['user_id'], $note, $pr['pr_id']]);
        if ($updated !== 1) {
            throw new RuleViolation(__('This request is no longer waiting for a budget check.'));
        }
        $this->audit->log('log1.pr.budget_reject', ['pr_no' => $pr['pr_no'], 'note' => $note]);
        if ($pr['requester_user_id']) {
            $this->notify->user('employee', $pr['requester_user_id'], null, 'purchase_requests', $pr['pr_id'], $pr['pr_no'].' returned by Finance', 'Reason: '.$note);
        }
    }

    /**
     * @param array<string, mixed> $pr @param array<string, mixed> $me
     * @param array<string, string|null> $me
     */
    public function budgetApprove(array $pr, int $year, bool $override, string $note, array $me, User $actor): void
    {
        $this->checkBudgetStep($pr, $me);
        $need = self::need($this->lines((string) $pr['pr_id']));
        $check = $this->budgets->check($year, (string) $pr['department_id'], $need);
        if (! $check['ok'] && ! $override) {
            throw new RuleViolation(__('Over budget: :value1. Only a Finance Manager can approve it over budget.', ['value1' => $this->budgets->summary($check)]));
        }
        if ($override) {
            if (! $this->access->can($actor, 'budget.override')) {
                abort(403);
            }
            if ($check['ok']) {
                throw new RuleViolation(__('This request is within budget. Use Approve.'));
            }
            if (mb_strlen($note) < 10) {
                throw new RuleViolation(__('Write the reason for approving over budget (at least 10 characters).'));
            }
        }

        Db::tx(function () use ($pr, $me, $note, $override, $check, $need, $year): void {
            $updated = Db::exec(
                "UPDATE purchase_requests SET status = 'Approved', budget_by = ?, budget_at = CURRENT_TIMESTAMP, over_budget = ?, review_note = COALESCE(?, review_note) WHERE pr_id = ? AND status = 'Budget check'",
                [$me['user_id'], $override ? 1 : 0, $note ?: null, $pr['pr_id']],
            );
            if ($updated !== 1) {
                throw new RuleViolation(__('This request is no longer waiting for a budget check.'));
            }
            $this->budgets->record('purchase_requests', $pr['pr_id'], 'Committed', $year, $pr['department_id'], $need);
            if ($override) {
                $this->budgets->override('purchase_requests', $pr['pr_id'], $pr['department_id'], $check, $note, $me);
            }
        });

        $this->audit->log('log1.pr.budget_approve', ['pr_no' => $pr['pr_no'], 'over_budget' => $override]);
        $this->notify->permission('purchase.order', null, 'purchase_requests', $pr['pr_id'], 'Purchase request ready to order', $pr['pr_no'].' ('.$pr['department_name'].') passed the budget check. Get quotations and create the PO.');
        if ($pr['requester_user_id']) {
            $this->notify->user('employee', $pr['requester_user_id'], null, 'purchase_requests', $pr['pr_id'], $pr['pr_no'].' approved', 'Procurement will now get quotations and order it.');
        }
    }

    /**
     * @param array<string, mixed> $pr @param array<string, mixed> $me
     * @param array<string, string|null> $me
     */
    private function checkBudgetStep(array $pr, array $me): void
    {
        if ($pr['status'] !== 'Budget check') {
            throw new RuleViolation(__('This request is not waiting for a budget check.'));
        }
        if (self::isMine($pr, $me)) {
            throw new RuleViolation(__('You requested this purchase, so someone else in Finance must check the budget.'));
        }
    }

    /** @param array<string, mixed> $pr */
    public function cancel(array $pr): void
    {
        if (! in_array($pr['status'], ['Pending', 'Budget check', 'Approved'], true)) {
            throw new RuleViolation(__('Only a request that is not yet ordered can be cancelled.'));
        }
        Db::tx(function () use ($pr): void {
            $updated = Db::exec("UPDATE purchase_requests SET status = 'Cancelled' WHERE pr_id = ? AND status IN ('Pending', 'Budget check', 'Approved')", [$pr['pr_id']]);
            if ($updated !== 1) {
                throw new RuleViolation(__('Only a request that is not yet ordered can be cancelled.'));
            }
            $this->budgets->release('purchase_requests', $pr['pr_id']);
        });
        $this->audit->log('log1.pr.cancel', ['pr_no' => $pr['pr_no']]);
    }

    /** @return array<string, array{label: string, count: ?int}> */
    public function tabs(User $user): array
    {
        $tabs = [];
        if ($this->access->scope($user, 'purchase.request') !== null) {
            $tabs['list'] = ['label' => 'Requests', 'count' => null];
            $tabs['new'] = ['label' => 'New request', 'count' => null];
        }
        if ($this->access->scope($user, 'purchase.approve') !== null) {
            [$where, $params] = $this->access->scopeWhere($user, 'purchase.approve', 'pr');
            $tabs['approve'] = ['label' => 'To approve', 'count' => (int) Db::val("SELECT COUNT(*) FROM purchase_requests pr WHERE pr.status = 'Pending' AND {$where}", $params)];
        }
        if ($this->access->scope($user, 'budget.check') !== null) {
            [$where, $params] = $this->access->scopeWhere($user, 'budget.check', 'pr');
            $tabs['budget'] = ['label' => 'Budget check', 'count' => (int) Db::val("SELECT COUNT(*) FROM purchase_requests pr WHERE pr.status = 'Budget check' AND {$where}", $params)];
        }
        if ($this->access->scope($user, 'purchase.order') !== null) {
            [$where, $params] = $this->access->scopeWhere($user, 'purchase.order', 'pr');
            $tabs['ready'] = ['label' => 'Ready to order', 'count' => (int) Db::val("SELECT COUNT(*) FROM purchase_requests pr WHERE pr.status = 'Approved' AND {$where}", $params)];
            $tabs['all'] = ['label' => 'All requests', 'count' => null];
        }

        return $tabs;
    }

    /** @return list<array<string, mixed>> */
    public function listForTab(string $tab, User $user): array
    {
        [$where, $params] = match ($tab) {
            'approve' => (function () use ($user): array {
                [$scope, $params] = $this->access->scopeWhere($user, 'purchase.approve', 'pr');

                return ["pr.status = 'Pending' AND {$scope}", $params];
            })(),
            'budget' => (function () use ($user): array {
                [$scope, $params] = $this->access->scopeWhere($user, 'budget.check', 'pr');

                return ["pr.status = 'Budget check' AND {$scope}", $params];
            })(),
            'ready' => (function () use ($user): array {
                [$scope, $params] = $this->access->scopeWhere($user, 'purchase.order', 'pr');

                return ["pr.status = 'Approved' AND {$scope}", $params];
            })(),
            'all' => $this->access->scopeWhere($user, 'purchase.order', 'pr'),
            default => $this->access->scopeWhere($user, 'purchase.request', 'pr'),
        };

        return $this->list($where, $params);
    }

    public function count(string $status): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM purchase_requests WHERE status = ?', [$status]);
    }

    /**
     * @param list<array<string, mixed>> $requests @return array<string, array<string, mixed>>
     * @return array<array-key, array<string, mixed>>
     */
    public function checksFor(array $requests, int $year): array
    {
        $checks = [];
        foreach ($requests as $request) {
            $checks[$request['pr_id']] = $this->check($year, $request);
        }

        return $checks;
    }

    /**
     * @param array<string, mixed> $pr @return array<string, mixed>|null
     * @return array<string, mixed>|null
     */
    public function latestOrder(array $pr): ?array
    {
        return Db::one("SELECT po.po_id, po.po_no, po.status, po.total, po.created_at FROM purchase_orders po WHERE po.pr_id = ? AND po.status <> 'Cancelled' ORDER BY po.created_at DESC LIMIT 1", [$pr['pr_id']]);
    }

    /**
     * @param array<string, mixed> $pr @return list<string>
     * @return list<mixed>
     */
    public function approverNames(array $pr): array
    {
        $name = $this->fullNameSql();

        return array_column(Db::all("SELECT DISTINCT {$name} AS name FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.permission_id = rp.permission_id AND p.name = 'purchase.approve' JOIN employees e ON e.user_id = ur.user_id WHERE e.department_id = ? ORDER BY name", [$pr['department_id']]), 'name');
    }

    /** @return list<array<string, mixed>> */
    public function accounts(): array
    {
        return Db::all("SELECT account_code, name FROM fin_accounts WHERE is_active = 1 AND type IN ('Expense','Asset') ORDER BY account_code");
    }

    /** @return list<array<string, mixed>> */
    public function items(): array
    {
        return Db::all('SELECT item_id, sku, name, unit, category FROM inventory_items WHERE is_active = 1 ORDER BY name');
    }

    /**
     * @param array<int, string> $params
     * @return list<array<string, mixed>>
     */
    private function list(string $where, array $params): array
    {
        $name = $this->fullNameSql();

        return Db::all("SELECT pr.*, d.name AS department_name, {$name} AS requester,
                               (SELECT po_no FROM purchase_orders po WHERE po.pr_id = pr.pr_id AND po.status <> 'Cancelled' ORDER BY po.created_at DESC LIMIT 1) AS po_no
                          FROM purchase_requests pr LEFT JOIN departments d ON d.department_id = pr.department_id
                          LEFT JOIN employees e ON e.employee_id = pr.employee_id
                         WHERE {$where} ORDER BY pr.created_at DESC", $params);
    }

    private function number(string|int|float $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private function itemExpenseAccount(string $category): string
    {
        return match ($category) {
            'Food' => '5000',
            'Beverage' => '5010',
            'Guest amenities', 'Housekeeping supplies' => '5200',
            'Linen' => '5210',
            'Engineering parts' => '5310',
            'Office supplies' => '5500',
            default => '5900',
        };
    }

    private function fullNameSql(): string
    {
        return "TRIM(CONCAT(IFNULL(e.first_name, ''), ' ', IFNULL(e.last_name, '')))";
    }
}
