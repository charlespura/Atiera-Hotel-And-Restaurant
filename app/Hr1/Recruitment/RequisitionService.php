<?php

namespace Atiera\Hr1\Recruitment;

use Atiera\Exceptions\ValidationException;

/**
 * HR1 Manpower requests (job requisitions): a manager asks for headcount, an approver (never the requester)
 * approves or rejects it. Approval checks the FIN salaries budget (5100 Salaries and wages); going over it needs
 * budget.override, a written reason and a confirmed identity.
 *
 * Needs app/Support/fin/fin.php.
 */
final class RequisitionService
{
    public const STATUSES = ['Pending', 'Approved', 'Rejected', 'Cancelled'];

    /**
     * File a manpower request for $departmentId by $me. $in holds position_id, slots, reason, salary_min, salary_max,
     * contract_type_id (empty = any), needed_by and justification. Returns the success message; throws
     * ValidationException when the request is refused.
     */
    public function create(array $me, string $departmentId, array $in): string
    {
        $positionId = $in['position_id'];
        $slots = max(1, (int) $in['slots']);
        $min = $in['salary_min'];
        $max = $in['salary_max'];
        if ($departmentId === '' || $positionId === '' || !hr_can('recruitment.requisition.create', ['department_id' => $departmentId])) {
            throw new ValidationException('Choose a department you manage and a position.');
        }
        if ($max && $min > $max) {
            throw new ValidationException('The minimum salary is higher than the maximum.');
        }
        $contractTypeId = $in['contract_type_id'];
        if ($contractTypeId !== '' && !hr_val('SELECT 1 FROM contract_types WHERE contract_type_id = ? AND is_active = 1', [$contractTypeId])) {
            throw new ValidationException('Choose an active employment type, or select Any.');
        }
        $id = hr_uuid();
        hr_exec(
            'INSERT INTO job_requisitions (requisition_id, department_id, position_id, contract_type_id, slots, reason, salary_min, salary_max, needed_by, justification, requested_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $departmentId, $positionId, $contractTypeId ?: null, $slots, $in['reason'] === 'Replacement' ? 'Replacement' : 'New',
             $min ?: null, $max ?: null, $in['needed_by'], $in['justification'] ?: null, $me['user_id']]
        );
        hr_audit('hr1.requisition.create', ['requisition_id' => $id]);
        hr_notify_permission('recruitment.requisition.approve', $departmentId, 'job_requisitions', $id, 'Manpower request needs approval', $me['name'] . " requested $slots headcount.");
        return 'Manpower request sent for approval.';
    }

    public function find(string $id): ?array
    {
        return hr_one('SELECT * FROM job_requisitions WHERE requisition_id = ?', [$id]);
    }

    public function cancel(array $req): void
    {
        hr_exec("UPDATE job_requisitions SET status = 'Cancelled' WHERE requisition_id = ?", [$req['requisition_id']]);
    }

    /**
     * Approve or reject ($action) the pending request $req as $me, with an optional $note; $budgetReason explains an
     * approval over the FIN budget. Returns the success message; throws ValidationException when refused.
     */
    public function decide(array $me, array $req, string $action, string $note, string $budgetReason): string
    {
        $budget = $action === 'approve' ? fin_requisition_budget($req) : ['ok' => true];
        if ($req['requested_by'] === $me['user_id']) {
            throw new ValidationException('You cannot approve your own request. Another approver must review it.');
        }
        if (!$budget['ok'] && !(hr_can('budget.override') && mb_strlen($budgetReason) >= 10)) {
            throw new ValidationException('Over the FIN salaries budget: ' . fin_budget_summary($budget) . ' (about ' . $budget['months'] . ' month(s) of pay with 13th month). '
                . (hr_can('budget.override') ? 'Write the reason to approve it over budget.' : 'Ask Finance to raise the budget in FIN → Budgets, then approve again.'));
        }
        if (!$budget['ok'] && !hr_step_up_confirmed()) {
            throw new ValidationException('Confirm your identity before you approve this request over budget.');
        }
        if (!$budget['ok']) {
            fin_budget_override('job_requisitions', $req['requisition_id'], $req['department_id'], $budget, $budgetReason);
            hr_exec('UPDATE job_requisitions SET budget_override_by = ?, budget_override_reason = ? WHERE requisition_id = ?', [$me['user_id'], $budgetReason, $req['requisition_id']]);
        }
        $status = $action === 'approve' ? 'Approved' : 'Rejected';
        hr_exec(
            'UPDATE job_requisitions SET status = ?, approved_by = ?, approved_at = NOW(), review_note = ? WHERE requisition_id = ?',
            [$status, $me['user_id'], $note ?: null, $req['requisition_id']]
        );
        hr_audit('hr1.requisition.' . $action, ['requisition_id' => $req['requisition_id']]);
        hr_notify(
            'employee',
            $req['requested_by'],
            null,
            'job_requisitions',
            $req['requisition_id'],
            "Manpower request $status",
            'Your manpower request was ' . strtolower($status) . '.'
        );
        return "Request $status.";
    }

    /**
     * The requests $me may see (approvers for all departments see every request; otherwise their department or their
     * own, by $createScope), counted by status, and the list filtered by $status. Returns [counts, rows].
     */
    public function list(array $me, bool $seesAll, string $createScope, string $status): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (!$seesAll) {
            if ($createScope === 'department') {
                $where[] = 'r.department_id = ?';
                $params[] = $me['department_id'] ?? '';
            } elseif ($createScope !== 'all') {
                $where[] = 'r.requested_by = ?';
                $params[] = $me['user_id'];
            }
        }
        $countRows = hr_all('SELECT r.status, COUNT(*) n FROM job_requisitions r WHERE ' . implode(' AND ', $where) . ' GROUP BY r.status', $params);
        $counts = array_column($countRows, 'n', 'status');
        if (in_array($status, self::STATUSES, true)) {
            $where[] = 'r.status = ?';
            $params[] = $status;
        }
        $rows = hr_all(
            'SELECT r.*, d.name AS department_name, p.title AS position_title, c.name AS contract_name,
                    CONCAT(up.first_name, " ", up.last_name) AS requester_name, u.username AS requester_username,
                    (SELECT COUNT(*) FROM job_postings jp WHERE jp.requisition_id = r.requisition_id) AS posting_count
               FROM job_requisitions r
               LEFT JOIN departments d ON d.department_id = r.department_id
               LEFT JOIN positions p ON p.position_id = r.position_id
               LEFT JOIN contract_types c ON c.contract_type_id = r.contract_type_id
               LEFT JOIN users u ON u.user_id = r.requested_by
               LEFT JOIN user_profiles up ON up.user_id = r.requested_by
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY FIELD(r.status, "Pending", "Approved", "Rejected", "Cancelled"), r.created_at DESC',
            $params
        );
        return [$counts, $rows];
    }

    /** Active employment types. */
    public function contracts(): array
    {
        return hr_all("SELECT contract_type_id, name FROM contract_types WHERE is_active = 1 AND name <> '' ORDER BY name");
    }

    public function departmentName($departmentId)
    {
        return hr_val('SELECT name FROM departments WHERE department_id = ?', [$departmentId]);
    }
}
