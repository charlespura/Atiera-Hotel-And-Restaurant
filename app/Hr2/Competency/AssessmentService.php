<?php

namespace App\Hr2\Competency;

use App\Models\User;
use App\Support\Access;
use App\Support\Db;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;

/**
 * HR2 Competency assessments: an employee rates themselves (Self), their manager or HR adds the official rating,
 * and the gap report lists people below what their position needs.
 */
final class AssessmentService
{
    public function __construct(private Access $access, private Notifier $notifier) {}

    /**
     * Saves the ratings in $levels (competency id => 1..5; others are skipped) as one assessment of $employee by
     * $me, and tells the other side: a self-assessment goes to the department head, an official rating to the
     * employee (with the competencies below what their position needs). Returns how many ratings were saved.
     *
     * @param array<string, mixed> $employee
     * @param array<string, string|null> $me
     * @param array<mixed> $levels
     */
    public function rate(string $employeeId, array $employee, array $me, string $assessorType, array $levels, string $notes): int
    {
        $isSelf = $assessorType === 'Self';
        $saved = 0;
        $rated = [];
        Db::tx(function () use ($employeeId, $assessorType, $me, $levels, $notes, &$saved, &$rated) {
            foreach ($levels as $competencyId => $level) {
                $level = (int) $level;
                if ($level >= 1 && $level <= 5 && Db::val('SELECT 1 FROM competencies WHERE competency_id = ?', [(string) $competencyId])) {
                    Db::exec(
                        'INSERT INTO competency_assessments (assessment_id, employee_id, competency_id, level, assessor_type, assessed_by, notes) VALUES (?, ?, ?, ?, ?, ?, ?)',
                        [(string) Str::uuid(), $employeeId, (string) $competencyId, $level, $assessorType, $me['employee_id'], mb_substr($notes, 0, 500) ?: null]
                    );
                    $rated[(string) $competencyId] = $level;
                    $saved++;
                }
            }
        });
        if (! $saved) {
            return 0;
        }
        $ratings = $saved === 1 ? '1 competency' : "$saved competencies";
        if ($isSelf) {
            // The department head adds the official rating.
            $this->notifier->permission(
                'competency.assess',
                $employee['department_id'],
                'competency_assessments',
                $employeeId,
                'Self-assessment submitted',
                $employee['full_name']." rated themselves on $ratings. Add your rating to complete the assessment.",
                ['scope' => 'department']
            );
        } elseif ($employee['user_id']) {
            // The employee hears the result, and which ratings are below what their position needs.
            $below = [];
            $required = 0; // rated competencies that this position requires
            foreach (Db::all('SELECT c.competency_id, c.name, pc.required_level FROM competencies c
                               JOIN position_competencies pc ON pc.competency_id = c.competency_id AND pc.position_id = ?', [(string) $employee['position_id']]) as $row) {
                if (isset($rated[$row['competency_id']])) {
                    $required++;
                    if ($rated[$row['competency_id']] < (int) $row['required_level']) {
                        $below[] = $row['name'];
                    }
                }
            }
            $this->notifier->user(
                'employee',
                $employee['user_id'],
                $employee['department_id'],
                'competency_assessments',
                $employeeId,
                'Your competencies were rated',
                ($assessorType === 'HR' ? 'HR' : 'Your manager')." rated $ratings."
                .($below ? ' Below what your position needs: '.implode(', ', array_slice($below, 0, 4)).(count($below) > 4 ? ' and '.(count($below) - 4).' more' : '').'. Ask about training in HR2 Learning.' : ($required ? ' All meet what your position needs.' : ''))
            );
        }

        return $saved;
    }

    /**
     * Latest rating per competency and assessor type: [competency_id => ['self' => row, 'official' => row]].
     *
     * @return array<array-key, array<string, array<string, mixed>>>
     */
    public function latest(string $employeeId): array
    {
        $latest = [];
        foreach (Db::all('SELECT competency_id, assessor_type, level, assessed_at FROM competency_assessments WHERE employee_id = ? ORDER BY assessed_at', [$employeeId]) as $row) {
            $latest[$row['competency_id']][$row['assessor_type'] === 'Self' ? 'self' : 'official'] = $row;
        }

        return $latest;
    }

    /**
     * Every competency with the level the position requires (required ones first).
     *
     * @return list<array<string, mixed>>
     */
    public function competenciesFor(?string $positionId): array
    {
        return Db::all(
            "SELECT c.competency_id, c.name, c.category, pc.required_level FROM competencies c
               LEFT JOIN position_competencies pc ON pc.competency_id = c.competency_id AND pc.position_id = ?
               LEFT JOIN hr_configurable_types t ON t.group_key = 'competency_category' AND t.name = c.category
              ORDER BY pc.required_level IS NULL, COALESCE(t.sort_order, 9999), c.category, c.name",
            [(string) $positionId]
        );
    }

    /**
     * Employees in the viewer's competency.assess scope whose latest official (or self) rating is below the position requirement.
     *
     * @return list<array<string, mixed>>
     */
    public function gapReport(User $user): array
    {
        [$where, $params] = $this->access->scopeWhere($user, 'competency.assess', 'e');

        return Db::all(
            "SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name, p.title AS position_title,
                    COUNT(pc.competency_id) AS required,
                    SUM(COALESCE((SELECT ca.level FROM competency_assessments ca WHERE ca.employee_id = e.employee_id AND ca.competency_id = pc.competency_id
                                  ORDER BY ca.assessor_type = 'Self', ca.assessed_at DESC LIMIT 1), 0) < pc.required_level) AS gaps
               FROM employees e JOIN position_competencies pc ON pc.position_id = e.position_id
               LEFT JOIN positions p ON p.position_id = e.position_id
              WHERE $where AND e.status IN (1, 2)
              GROUP BY e.employee_id, e.first_name, e.last_name, p.title HAVING gaps > 0 ORDER BY gaps DESC, name",
            $params
        );
    }

    /** @return array<string, mixed>|null the employee being assessed, with department and position names */
    public function employee(string $employeeId): ?array
    {
        return Db::one("SELECT e.employee_id, e.user_id, e.position_id, e.department_id,
            CONCAT(e.first_name, ' ', e.last_name) AS full_name, d.name AS department_name, p.title AS position_title
            FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
            LEFT JOIN positions p ON p.position_id = e.position_id WHERE e.employee_id = ?", [$employeeId]);
    }

    /**
     * @param  array<int, mixed>  $params
     * @return array<int, array<string, mixed>> active employees on alias e that the assessor can rate
     */
    public function employees(string $where, array $params): array
    {
        return Db::all("SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS full_name,
            d.name AS department_name FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
            WHERE $where AND e.status IN (1, 2) ORDER BY e.first_name, e.last_name", $params);
    }
}
