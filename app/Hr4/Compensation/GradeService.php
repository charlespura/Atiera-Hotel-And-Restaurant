<?php

namespace App\Hr4\Compensation;

use App\Exceptions\RuleViolation;
use App\Support\Db;
use Illuminate\Support\Str;

/** HR4 Salary grades (legacy app/Hr4/Compensation/GradeService.php): each grade's range and each position's grade. */
final class GradeService
{
    /** Saves a grade: updates $gradeId, or adds one when it is empty. A duplicate code throws the database's error. */
    public function save(string $gradeId, string $code, string $name, float $min, float $max): void
    {
        if ($code === '' || $name === '' || $min <= 0 || $max < $min) {
            throw new RuleViolation(__('Enter a code, name and a valid salary range.'));
        }
        if ($gradeId !== '') {
            Db::exec('UPDATE salary_grades SET code = ?, name = ?, min_salary = ?, max_salary = ? WHERE grade_id = ?', [$code, $name, $min, $max, $gradeId]);
        } else {
            Db::exec('INSERT INTO salary_grades (grade_id, code, name, min_salary, max_salary) VALUES (?, ?, ?, ?, ?)', [(string) Str::uuid(), $code, $name, $min, $max]);
        }
    }

    /** Sets a position's grade (none when $grade is empty). */
    public function assign(string $positionId, string $grade): void
    {
        Db::exec('UPDATE positions SET grade = ? WHERE position_id = ?', [$grade ?: null, $positionId]);
    }

    /** @return array<string, mixed>|null */
    public function find(string $gradeId): ?array
    {
        return Db::one('SELECT * FROM salary_grades WHERE grade_id = ?', [$gradeId]);
    }

    /**
     * Every grade with its positions, employees and employees paid outside the range.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return Db::all(
            'SELECT g.*, (SELECT COUNT(*) FROM positions p WHERE p.grade = g.code) AS positions,
                    (SELECT COUNT(*) FROM employees e JOIN positions p ON p.position_id = e.position_id WHERE p.grade = g.code AND e.status IN (1,2)) AS employees,
                    (SELECT COUNT(*) FROM employees e JOIN positions p ON p.position_id = e.position_id WHERE p.grade = g.code AND e.status IN (1,2)
                        AND (e.salary_amount < g.min_salary OR e.salary_amount > g.max_salary)) AS outside
               FROM salary_grades g ORDER BY g.min_salary'
        );
    }

    /** @return list<array<string, mixed>> */
    public function positions(): array
    {
        return Db::all('SELECT p.position_id, p.title, p.grade, d.name AS department_name FROM positions p LEFT JOIN departments d ON d.department_id = p.department_id ORDER BY p.title');
    }
}
