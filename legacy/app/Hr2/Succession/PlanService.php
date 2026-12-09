<?php

namespace Atiera\Hr2\Succession;

use Atiera\Exceptions\ValidationException;

/**
 * HR2 Succession plans: a successor plan per key position, its candidates with their readiness, and how well
 * each candidate fits (competencies met, courses completed). Plans are confidential: candidates are not told.
 */
final class PlanService
{
    public const RISKS = ['Low', 'Medium', 'High'];
    public const READINESS = ['Ready now', '1-2 years', '3+ years'];

    /** A plan for a key position; a second plan for the same position throws mysqli_sql_exception. */
    public function create(string $positionId, string $incumbent, string $risk, string $notes): void
    {
        if ($positionId === '') {
            throw new ValidationException('Choose the key position.');
        }
        hr_exec(
            'INSERT INTO succession_plans (plan_id, position_id, incumbent_employee_id, risk, notes) VALUES (?, ?, ?, ?, ?)',
            [hr_uuid(), $positionId, $incumbent ?: null, in_array($risk, self::RISKS, true) ? $risk : 'Medium', $notes ?: null]
        );
    }

    /** Adds or updates a candidate, and tells the head of the department that owns the key position. */
    public function saveCandidate(string $planId, string $employeeId, string $readiness, string $developmentPlan): void
    {
        if ($employeeId === '') {
            throw new ValidationException('Choose a candidate.');
        }
        $readiness = in_array($readiness, self::READINESS, true) ? $readiness : '1-2 years';
        hr_exec(
            'INSERT INTO succession_candidates (plan_id, employee_id, readiness, development_plan) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE readiness = VALUES(readiness), development_plan = VALUES(development_plan)',
            [$planId, $employeeId, $readiness, $developmentPlan ?: null]
        );
        // Succession plans are confidential: the candidate is not told. The head of the department that owns the
        // key position is (department-scope succession.plan.view: the same people who can open this plan).
        $candidate = hr_one("SELECT CONCAT(e.first_name, ' ', e.last_name) AS name, p.title AS position_title,
                                    COALESCE(p.department_id, inc.department_id) AS plan_department_id
                               FROM employees e JOIN succession_plans sp ON sp.plan_id = ? JOIN positions p ON p.position_id = sp.position_id
                               LEFT JOIN employees inc ON inc.employee_id = sp.incumbent_employee_id
                              WHERE e.employee_id = ?", [$planId, $employeeId]);
        if ($candidate) {
            hr_notify_permission(
                'succession.plan.view',
                $candidate['plan_department_id'],
                'succession_plans',
                $planId,
                'Successor named',
                $candidate['name'] . ' is a successor for ' . $candidate['position_title'] . " (readiness: $readiness). See the development plan in HR2 Succession.",
                ['scope' => 'department', 'alerts' => false, 'action' => false]
            );
        }
    }

    public function removeCandidate(string $planId, string $employeeId): void
    {
        hr_exec('DELETE FROM succession_candidates WHERE plan_id = ? AND employee_id = ?', [$planId, $employeeId]);
    }

    public function delete(string $planId): void
    {
        hr_exec('DELETE FROM succession_plans WHERE plan_id = ?', [$planId]);
    }

    /** The plans the viewer may see: all, or those of their department ($departmentId) when the scope is not all. */
    public function plans(bool $all, string $departmentId): array
    {
        $where = '1 = 1';
        $params = [];
        if (!$all) {
            $where = '(p.department_id = ? OR inc.department_id = ?)';
            $params = [$departmentId, $departmentId];
        }
        return hr_all(
            "SELECT sp.*, p.title AS position_title, d.name AS department_name, CONCAT(inc.first_name, ' ', inc.last_name) AS incumbent
               FROM succession_plans sp JOIN positions p ON p.position_id = sp.position_id
               LEFT JOIN employees inc ON inc.employee_id = sp.incumbent_employee_id
               LEFT JOIN departments d ON d.department_id = COALESCE(p.department_id, inc.department_id)
              WHERE $where ORDER BY FIELD(sp.risk, 'High', 'Medium', 'Low'), p.title",
            $params
        );
    }

    /** Each plan's candidates: [plan_id => rows], with how many of the target position's competencies they meet. */
    public function candidates(array $plans): array
    {
        $candidates = [];
        foreach ($plans as $plan) {
            // Fit: required competencies of the TARGET position that the candidate already meets (latest rating).
            $candidates[$plan['plan_id']] = hr_all(
                "SELECT c.*, CONCAT(e.first_name, ' ', e.last_name) AS name, cp.title AS current_position,
                        (SELECT COUNT(*) FROM position_competencies pc WHERE pc.position_id = ?) AS required,
                        (SELECT COUNT(*) FROM position_competencies pc WHERE pc.position_id = ? AND COALESCE((SELECT ca.level FROM competency_assessments ca
                            WHERE ca.employee_id = e.employee_id AND ca.competency_id = pc.competency_id ORDER BY ca.assessor_type = 'Self', ca.assessed_at DESC LIMIT 1), 0) >= pc.required_level) AS met,
                        (SELECT COUNT(*) FROM course_enrollments x WHERE x.employee_id = e.employee_id AND x.status = 'Completed') AS courses
                   FROM succession_candidates c JOIN employees e ON e.employee_id = c.employee_id LEFT JOIN positions cp ON cp.position_id = e.position_id
                  WHERE c.plan_id = ? ORDER BY FIELD(c.readiness, 'Ready now', '1-2 years', '3+ years'), name",
                [$plan['position_id'], $plan['position_id'], $plan['plan_id']]
            );
        }
        return $candidates;
    }
}
