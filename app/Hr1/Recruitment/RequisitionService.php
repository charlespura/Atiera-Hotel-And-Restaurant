<?php

namespace App\Hr1\Recruitment;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Lookups;
use App\Support\Me;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/** HR1 manpower requests: department headcount requests reviewed against FIN's salaries budget. */
final class RequisitionService
{
    public const STATUSES = ['Pending', 'Approved', 'Rejected', 'Cancelled'];

    public function __construct(
        private Access $access,
        private AuditTrail $audit,
        private BudgetGuard $budgets,
        private Notifier $notifier,
    ) {}

    /**
     * @param array<string, string|null> $me
     * @return array{counts: array<string, int>, rows: list<array<string, mixed>>}
     */
    public function listing(array $me, bool $seesAll, string $createScope, string $status): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (! $seesAll) {
            if ($createScope === 'department') {
                $where[] = 'r.department_id = ?';
                $params[] = $me['department_id'] ?? '';
            } elseif ($createScope !== 'all') {
                $where[] = 'r.requested_by = ?';
                $params[] = $me['user_id'];
            }
        }

        $countRows = Db::all(
            'SELECT r.status, COUNT(*) AS n FROM job_requisitions r WHERE '.implode(' AND ', $where).' GROUP BY r.status',
            $params,
        );
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($countRows as $row) {
            $counts[(string) $row['status']] = (int) $row['n'];
        }

        if (in_array($status, self::STATUSES, true)) {
            $where[] = 'r.status = ?';
            $params[] = $status;
        }

        $rows = Db::all(
            'SELECT r.*, d.name AS department_name, p.title AS position_title, c.name AS contract_name,
                    CONCAT(up.first_name, " ", up.last_name) AS requester_name, u.username AS requester_username,
                    (SELECT COUNT(*) FROM job_postings jp WHERE jp.requisition_id = r.requisition_id) AS posting_count
               FROM job_requisitions r
               LEFT JOIN departments d ON d.department_id = r.department_id
               LEFT JOIN positions p ON p.position_id = r.position_id
               LEFT JOIN contract_types c ON c.contract_type_id = r.contract_type_id
               LEFT JOIN users u ON u.user_id = r.requested_by
               LEFT JOIN user_profiles up ON up.user_id = r.requested_by
              WHERE '.implode(' AND ', $where).'
              ORDER BY CASE r.status WHEN "Pending" THEN 1 WHEN "Approved" THEN 2 WHEN "Rejected" THEN 3 WHEN "Cancelled" THEN 4 ELSE 5 END, r.created_at DESC',
            $params,
        );

        return ['counts' => $counts, 'rows' => $rows];
    }

    /**
     * @param array<string, mixed> $requisition
     * @return array<string, mixed> ok, lines, need, monthly, months
     */
    public function budgetCheck(array $requisition, ?int $year = null): array
    {
        $year ??= (int) now()->format('Y');
        $monthly = (float) ($requisition['salary_max'] ?: $requisition['salary_min'] ?: 0);
        $neededBy = (string) ($requisition['needed_by'] ?? '');
        $start = $neededBy !== '' && substr($neededBy, 0, 4) === (string) $year
            ? (int) substr($neededBy, 5, 2)
            : (int) now()->format('n');
        $months = max(1, 13 - max(1, min(12, $start)));
        $need = $this->budgets->round($monthly * (int) $requisition['slots'] * $months * 13 / 12);
        $check = $this->budgets->check($year, (string) $requisition['department_id'], ['5100' => $need]);

        return $check + ['need' => $need, 'monthly' => $monthly, 'months' => $months];
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return Db::one('SELECT * FROM job_requisitions WHERE requisition_id = ?', [$id]);
    }

    /** @param array<mixed> $input */
    public function create(User $user, array $input): string
    {
        $me = Me::of($user);
        $departmentId = $this->access->departmentFor($user, 'recruitment.requisition.create', $input['department_id'] ?? null);
        $positionId = trim((string) ($input['position_id'] ?? ''));
        $minRaw = $input['salary_min'] ?? null;
        $maxRaw = $input['salary_max'] ?? null;
        $min = $minRaw !== null && $minRaw !== '' ? (float) $minRaw : null;
        $max = $maxRaw !== null && $maxRaw !== '' ? (float) $maxRaw : null;

        if ($departmentId === null || $positionId === ''
            || ! $this->access->can($user, 'recruitment.requisition.create', ['department_id' => $departmentId])) {
            throw new RuleViolation(__('Choose a department you manage and a position.'));
        }
        if (! Lookups::positionMatches($departmentId, $positionId)) {
            throw new RuleViolation(__('Choose a position that belongs to the selected department.'));
        }
        if ($max !== null && $min !== null && $min > $max) {
            throw new RuleViolation(__('The minimum salary is higher than the maximum.'));
        }

        $contractTypeId = trim((string) ($input['contract_type_id'] ?? ''));
        if ($contractTypeId !== '' && ! Db::val(
            'SELECT 1 FROM contract_types WHERE contract_type_id = ? AND is_active = 1',
            [$contractTypeId],
        )) {
            throw new RuleViolation(__('Choose an active employment type, or select Any.'));
        }

        $id = (string) Str::uuid();
        LaravelDB::transaction(function () use ($id, $me, $departmentId, $positionId, $contractTypeId, $min, $max, $input): void {
            Db::exec(
                'INSERT INTO job_requisitions (requisition_id, department_id, position_id, contract_type_id, slots, reason, salary_min, salary_max, needed_by, justification, requested_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $id, $departmentId, $positionId, $contractTypeId !== '' ? $contractTypeId : null,
                    max(1, (int) $input['slots']), $input['reason'] === 'Replacement' ? 'Replacement' : 'New',
                    $min, $max, $input['needed_by'] ?: null, $input['justification'] ?: null, $me['user_id'],
                ],
            );
            $this->audit->log('hr1.requisition.create', ['requisition_id' => $id]);
            $this->notifier->permission(
                'recruitment.requisition.approve',
                $departmentId,
                'job_requisitions',
                $id,
                'Manpower request needs approval',
                $me['name'].' requested '.max(1, (int) $input['slots']).' headcount.',
            );
        });

        return 'Manpower request sent for approval.';
    }

    /** @param array<string, mixed> $requisition */
    public function cancel(array $requisition, User $user): void
    {
        if ($requisition['status'] !== 'Pending') {
            throw new RuleViolation(__('This request is no longer pending.'));
        }
        if ((string) $requisition['requested_by'] !== (string) $user->user_id) {
            abort(403);
        }

        Db::exec("UPDATE job_requisitions SET status = 'Cancelled' WHERE requisition_id = ?", [$requisition['requisition_id']]);
        $this->audit->log('hr1.requisition.cancel', ['requisition_id' => $requisition['requisition_id']]);
    }

    /** @param array<string, mixed> $requisition */
    public function decide(
        User $user,
        array $requisition,
        string $action,
        string $note,
        string $budgetReason,
        bool $stepUpConfirmed,
    ): string {
        if ($requisition['status'] !== 'Pending') {
            throw new RuleViolation(__('This request is no longer pending.'));
        }
        $me = Me::of($user);
        if (! $this->access->can($user, 'recruitment.requisition.approve', ['department_id' => $requisition['department_id']])) {
            abort(403);
        }
        if ((string) $requisition['requested_by'] === (string) $me['user_id']) {
            throw new RuleViolation(__('You cannot approve your own request. Another approver must review it.'));
        }

        $budget = $action === 'approve' ? $this->budgetCheck($requisition) : ['ok' => true, 'lines' => []];
        $canOverride = $this->access->can($user, 'budget.override');
        if (! $budget['ok'] && ! ($canOverride && mb_strlen($budgetReason) >= 10)) {
            $summary = $this->budgets->summary($budget);
            throw new RuleViolation(__('Over the FIN salaries budget: :value1 (about :value2 month(s) of pay with 13th month). :value3', ['value1' => $summary, 'value2' => $budget['months'], 'value3' => $canOverride
                    ? 'Write the reason to approve it over budget.'
                    : 'Ask Finance to raise the budget in FIN → Budgets, then approve again.']));
        }
        if (! $budget['ok'] && ! $stepUpConfirmed) {
            throw new RuleViolation(__('Confirm your identity before you approve this request over budget.'));
        }

        $status = $action === 'approve' ? 'Approved' : 'Rejected';
        LaravelDB::transaction(function () use ($budget, $budgetReason, $me, $note, $requisition, $status): void {
            if (! $budget['ok']) {
                $this->budgets->override(
                    'job_requisitions',
                    (string) $requisition['requisition_id'],
                    (string) $requisition['department_id'],
                    $budget,
                    $budgetReason,
                    $me,
                );
                Db::exec(
                    'UPDATE job_requisitions SET budget_override_by = ?, budget_override_reason = ? WHERE requisition_id = ?',
                    [$me['user_id'], $budgetReason, $requisition['requisition_id']],
                );
            }

            Db::exec(
                'UPDATE job_requisitions SET status = ?, approved_by = ?, approved_at = CURRENT_TIMESTAMP, review_note = ? WHERE requisition_id = ?',
                [$status, $me['user_id'], $note !== '' ? $note : null, $requisition['requisition_id']],
            );
            $this->audit->log('hr1.requisition.'.($status === 'Approved' ? 'approve' : 'reject'), ['requisition_id' => $requisition['requisition_id']]);
            $this->notifier->user(
                'employee',
                (string) $requisition['requested_by'],
                null,
                'job_requisitions',
                (string) $requisition['requisition_id'],
                'Manpower request '.$status,
                'Your manpower request was '.strtolower($status).'.',
            );
        });

        return 'Request '.$status.'.';
    }

    /** @return list<array<string, mixed>> */
    public function contracts(): array
    {
        return Db::all("SELECT contract_type_id, name FROM contract_types WHERE is_active = 1 AND name <> '' ORDER BY name");
    }

    /** @return list<array<string, mixed>> */
    public function positions(): array
    {
        return Db::all(
            "SELECT p.position_id, CONCAT(p.title, IFNULL(CONCAT(' · ', d.name), '')) AS label, p.department_id
               FROM positions p LEFT JOIN departments d ON d.department_id = p.department_id ORDER BY p.title",
        );
    }

    /** @return list<array<string, mixed>> */
    public function departments(): array
    {
        return Db::all('SELECT department_id, name FROM departments ORDER BY name');
    }

    public function departmentName(?string $departmentId): ?string
    {
        return $departmentId ? Db::val('SELECT name FROM departments WHERE department_id = ?', [$departmentId]) : null;
    }

    public function probationaryContractTypeId(): ?string
    {
        return Db::val("SELECT contract_type_id FROM contract_types WHERE system_key = 'probationary' AND is_active = 1 LIMIT 1")
            ?? Db::val('SELECT contract_type_id FROM contract_types WHERE is_probationary = 1 AND is_active = 1 ORDER BY name LIMIT 1');
    }
}
