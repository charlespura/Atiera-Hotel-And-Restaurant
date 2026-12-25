<?php

namespace App\Hr2\Learning;

use App\Support\Db;

/** HR2 My learning: an employee's courses, certificates and training sessions, and their session rating. */
final class MyLearningService
{
    /** Saves a 1–5 rating for a session the employee attended. */
    public function rate(?string $employeeId, string $sessionId, int $rating, string $feedback): bool
    {
        if ($rating < 1 || $rating > 5) {
            return false;
        }

        Db::exec(
            "UPDATE training_participants SET rating = ?, feedback = ? WHERE session_id = ? AND employee_id = ? AND attendance = 'Present'",
            [$rating, mb_substr($feedback, 0, 1000) ?: null, $sessionId, $employeeId]
        );

        return true;
    }

    /**
     * A completed enrolment with the course and employee details for its printable certificate.
     *
     * @return array<string, mixed>|null
     */
    public function certificate(string $enrollmentId): ?array
    {
        return Db::one("SELECT x.*, c.title, CONCAT(e.first_name, ' ', e.last_name) AS name, e.department_id
            FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id JOIN employees e ON e.employee_id = x.employee_id
            WHERE x.enrollment_id = ? AND x.status = 'Completed'", [$enrollmentId]);
    }

    /** @return list<array<string, mixed>> */
    public function enrollments(string $employeeId): array
    {
        return Db::all("SELECT x.*, c.title, c.is_mandatory, c.passing_score FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id
            WHERE x.employee_id = ? ORDER BY x.status = 'Completed', c.is_mandatory DESC, x.enrolled_at DESC", [$employeeId]);
    }

    /** @return list<array<string, mixed>> */
    public function sessions(string $employeeId): array
    {
        return Db::all("SELECT s.*, p.attendance, p.rating FROM training_participants p JOIN training_sessions s ON s.session_id = p.session_id
            WHERE p.employee_id = ? AND s.status <> 'Cancelled' ORDER BY s.starts_at DESC", [$employeeId]);
    }
}
