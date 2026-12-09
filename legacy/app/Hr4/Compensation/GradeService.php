<?php

namespace Atiera\Hr4\Compensation;

use Atiera\Exceptions\ValidationException;

/**
 * HR4 Salary grades: the salary range of each grade, and the grade of each position.
 */
final class GradeService
{
    /** Saves a grade: updates $gradeId, or adds one when it is empty. A duplicate code throws mysqli_sql_exception. */
    public function save(string $gradeId, string $code, string $name, float $min, float $max): void
    {
        if ($code === '' || $name === '' || $min <= 0 || $max < $min) {
            throw new ValidationException('Enter a code, name and a valid salary range.');
        }
        if ($gradeId !== '') {
            hr_exec('UPDATE salary_grades SET code = ?, name = ?, min_salary = ?, max_salary = ? WHERE grade_id = ?', [$code, $name, $min, $max, $gradeId]);
        } else {
            hr_exec('INSERT INTO salary_grades (grade_id, code, name, min_salary, max_salary) VALUES (?, ?, ?, ?, ?)', [hr_uuid(), $code, $name, $min, $max]);
        }
    }

    /** Sets a position's grade (none when $grade is empty). */
    public function assign(string $positionId, string $grade): void
    {
        hr_exec('UPDATE positions SET grade = ? WHERE position_id = ?', [$grade ?: null, $positionId]);
    }

    public function find(string $gradeId): ?array
    {
        return hr_one('SELECT * FROM salary_grades WHERE grade_id = ?', [$gradeId]);
    }

    /** Every grade with its positions, employees and employees paid outside the range. */
    public function all(): array
    {
        return hr_all(
            "SELECT g.*, (SELECT COUNT(*) FROM positions p WHERE p.grade = g.code) AS positions,
                    (SELECT COUNT(*) FROM employees e JOIN positions p ON p.position_id = e.position_id WHERE p.grade = g.code AND e.status IN (1,2)) AS employees,
                    (SELECT COUNT(*) FROM employees e JOIN positions p ON p.position_id = e.position_id WHERE p.grade = g.code AND e.status IN (1,2)
                        AND (e.salary_amount < g.min_salary OR e.salary_amount > g.max_salary)) AS outside
               FROM salary_grades g ORDER BY g.min_salary"
        );
    }

    public function positions(): array
    {
        return hr_all("SELECT p.position_id, p.title, p.grade, d.name AS department_name FROM positions p LEFT JOIN departments d ON d.department_id = p.department_id ORDER BY p.title");
    }
}
