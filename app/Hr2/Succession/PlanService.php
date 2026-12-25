<?php

namespace App\Hr2\Succession;

use App\Exceptions\RuleViolation;
use App\Support\Db;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;

/** HR2 succession plans and their confidential candidate development records. */
final class PlanService
{
    public const RISKS = ['Low', 'Medium', 'High'];

    public const READINESS = ['Ready now', '1-2 years', '3+ years'];

    public function __construct(private Notifier $notifier) {}

    /** @return list<array<string, mixed>> */
    public function positions(): array
    {
        return Db::all('SELECT p.position_id, p.title, d.name AS department_name
            FROM positions p LEFT JOIN departments d ON d.department_id = p.department_id ORDER BY p.title');
    }

    /** @return list<array<string, mixed>> */
    public function employees(): array
    {
        return Db::all("SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name,
                p.title AS current_position, d.name AS department_name
            FROM employees e LEFT JOIN positions p ON p.position_id = e.position_id
            LEFT JOIN departments d ON d.department_id = e.department_id
            WHERE e.status IN (1, 2) ORDER BY e.first_name, e.last_name");
    }

    /** @return list<array<string, mixed>> */
    public function plans(bool $all, string $departmentId): array
    {
        $where = '1 = 1';
        $params = [];
        if (! $all) {
            $where = '(p.department_id = ? OR inc.department_id = ?)';
            $params = [$departmentId, $departmentId];
        }

        return Db::all("SELECT sp.*, p.title AS position_title, d.name AS department_name,
                CONCAT(inc.first_name, ' ', inc.last_name) AS incumbent
            FROM succession_plans sp JOIN positions p ON p.position_id = sp.position_id
            LEFT JOIN employees inc ON inc.employee_id = sp.incumbent_employee_id
            LEFT JOIN departments d ON d.department_id = COALESCE(p.department_id, inc.department_id)
            WHERE $where ORDER BY FIELD(sp.risk, 'High', 'Medium', 'Low'), p.title", $params);
    }

    /**
     * @param list<array<string, mixed>> $plans @return array<string, list<array<string, mixed>>>
     * @return array<array-key, list<array<string, mixed>>>
     */
    public function candidates(array $plans): array
    {
        $candidates = [];
        foreach ($plans as $plan) {
            $candidates[$plan['plan_id']] = Db::all("SELECT c.*, CONCAT(e.first_name, ' ', e.last_name) AS name,
                    cp.title AS current_position,
                    (SELECT COUNT(*) FROM position_competencies pc WHERE pc.position_id = ?) AS required,
                    (SELECT COUNT(*) FROM position_competencies pc WHERE pc.position_id = ? AND COALESCE((
                        SELECT ca.level FROM competency_assessments ca WHERE ca.employee_id = e.employee_id
                        AND ca.competency_id = pc.competency_id
                        ORDER BY ca.assessor_type = 'Self', ca.assessed_at DESC LIMIT 1), 0) >= pc.required_level) AS met,
                    (SELECT COUNT(*) FROM course_enrollments x WHERE x.employee_id = e.employee_id AND x.status = 'Completed') AS courses
                FROM succession_candidates c JOIN employees e ON e.employee_id = c.employee_id
                LEFT JOIN positions cp ON cp.position_id = e.position_id WHERE c.plan_id = ?
                ORDER BY FIELD(c.readiness, 'Ready now', '1-2 years', '3+ years'), name",
                [$plan['position_id'], $plan['position_id'], $plan['plan_id']]);
        }

        return $candidates;
    }

    public function create(string $positionId, string $incumbent, string $risk, string $notes): void
    {
        if (! Db::val('SELECT 1 FROM positions WHERE position_id = ?', [$positionId])) {
            throw new RuleViolation(__('Choose a valid key position.'));
        }
        if ($incumbent !== '' && ! Db::val('SELECT 1 FROM employees WHERE employee_id = ?', [$incumbent])) {
            throw new RuleViolation(__('Choose a valid incumbent.'));
        }

        Db::exec('INSERT INTO succession_plans (plan_id, position_id, incumbent_employee_id, risk, notes) VALUES (?, ?, ?, ?, ?)',
            [(string) Str::uuid(), $positionId, $incumbent ?: null,
                in_array($risk, self::RISKS, true) ? $risk : 'Medium', $notes !== '' ? $notes : null]);
    }

    public function saveCandidate(string $planId, string $employeeId, string $readiness, string $developmentPlan): void
    {
        if (! Db::val('SELECT 1 FROM succession_plans WHERE plan_id = ?', [$planId])) {
            throw new RuleViolation(__('Succession plan not found.'));
        }
        $candidate = Db::one("SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name,
                p.title AS position_title, COALESCE(p.department_id, inc.department_id) AS plan_department_id
            FROM employees e JOIN succession_plans sp ON sp.plan_id = ? JOIN positions p ON p.position_id = sp.position_id
            LEFT JOIN employees inc ON inc.employee_id = sp.incumbent_employee_id WHERE e.employee_id = ?", [$planId, $employeeId]);
        if (! $candidate) {
            throw new RuleViolation(__('Choose a valid candidate.'));
        }

        $readiness = in_array($readiness, self::READINESS, true) ? $readiness : '1-2 years';
        Db::exec('INSERT INTO succession_candidates (plan_id, employee_id, readiness, development_plan)
            VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE readiness = VALUES(readiness), development_plan = VALUES(development_plan)',
            [$planId, $employeeId, $readiness, $developmentPlan !== '' ? $developmentPlan : null]);

        $this->notifier->permission('succession.plan.view', $candidate['plan_department_id'], 'succession_plans', $planId,
            'Successor named', $candidate['name'].' is a successor for '.$candidate['position_title']." (readiness: $readiness). See the development plan in HR2 Succession.",
            ['scope' => 'department', 'alerts' => false, 'action' => false]);
    }

    public function removeCandidate(string $planId, string $employeeId): void
    {
        Db::exec('DELETE FROM succession_candidates WHERE plan_id = ? AND employee_id = ?', [$planId, $employeeId]);
    }

    public function delete(string $planId): void
    {
        Db::exec('DELETE FROM succession_plans WHERE plan_id = ?', [$planId]);
    }
}
