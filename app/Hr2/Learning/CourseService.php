<?php

namespace Atiera\Hr2\Learning;

use Atiera\Exceptions\ValidationException;

/**
 * HR2 Learning courses: the catalog, enrolment, lessons, quiz questions and the quiz itself. Passing every
 * mandatory course completes the employee's HR2 onboarding task.
 */
final class CourseService
{
    public const STATUSES = ['Draft', 'Published', 'Archived'];

    /** Every course the user may see (published ones, or all for a course manager), with counts and their own status. */
    public function catalog(string $employeeId, bool $canManage): array
    {
        return hr_all(
            "SELECT c.*, (SELECT COUNT(*) FROM course_lessons l WHERE l.course_id = c.course_id) AS lessons,
                    (SELECT COUNT(*) FROM course_questions q WHERE q.course_id = c.course_id) AS questions,
                    (SELECT COUNT(*) FROM course_enrollments x WHERE x.course_id = c.course_id) AS enrolled,
                    (SELECT COUNT(*) FROM course_enrollments x WHERE x.course_id = c.course_id AND x.status = 'Completed') AS completed,
                    me.status AS my_status
               FROM courses c LEFT JOIN course_enrollments me ON me.course_id = c.course_id AND me.employee_id = ?
              WHERE c.status = 'Published' OR ? = 1
              ORDER BY c.is_mandatory DESC, FIELD(c.status, 'Published', 'Draft', 'Archived'), c.title",
            [$employeeId, $canManage ? 1 : 0]
        );
    }

    public function find(string $courseId): ?array
    {
        return hr_one('SELECT * FROM courses WHERE course_id = ?', [$courseId]);
    }

    /** Enrols the employee in a published course; false when the course is not published. */
    public function enroll(string $courseId, ?string $employeeId): bool
    {
        if (!hr_val("SELECT 1 FROM courses WHERE course_id = ? AND status = 'Published'", [$courseId])) {
            return false;
        }
        hr_exec('INSERT IGNORE INTO course_enrollments (enrollment_id, course_id, employee_id) VALUES (?, ?, ?)', [hr_uuid(), $courseId, $employeeId]);
        return true;
    }

    /**
     * Saves a course: updates $courseId, or adds a new one when it is empty. Returns the id of a new course,
     * or null after an edit. Throws when the title is missing.
     */
    public function save(string $courseId, string $userId, array $in, bool $mandatory): ?string
    {
        if ($in['title'] === '') {
            throw new ValidationException('Enter a course title.');
        }
        $values = [$in['title'], $in['description'] ?: null, $in['category'] ?: null, $mandatory ? 1 : 0,
            max(1, min(100, (int) $in['passing_score'])), in_array($in['status'], self::STATUSES, true) ? $in['status'] : 'Draft'];
        if ($courseId !== '') {
            hr_exec('UPDATE courses SET title = ?, description = ?, category = ?, is_mandatory = ?, passing_score = ?, status = ? WHERE course_id = ?', [...$values, $courseId]);
            return null;
        }
        $courseId = hr_uuid();
        hr_exec('INSERT INTO courses (title, description, category, is_mandatory, passing_score, status, course_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $courseId, $userId]);
        return $courseId;
    }

    /** Enrols every active employee (of one department, or all when it is empty) and tells them. Returns how many were enrolled. */
    public function assign(string $courseId, string $departmentId): int
    {
        $count = hr_exec(
            "INSERT IGNORE INTO course_enrollments (enrollment_id, course_id, employee_id)
                          SELECT UUID(), ?, employee_id FROM employees WHERE status IN (1, 2) AND (? = '' OR department_id = ?)",
            [$courseId, $departmentId, $departmentId]
        );
        foreach (hr_all("SELECT user_id FROM employees WHERE status IN (1, 2) AND user_id IS NOT NULL AND (? = '' OR department_id = ?) LIMIT 500", [$departmentId, $departmentId]) as $row) {
            hr_notify('employee', $row['user_id'], null, 'courses', $courseId, 'New course assigned', 'Open Learning > My learning to start: ' . hr_val('SELECT title FROM courses WHERE course_id = ?', [$courseId]));
        }
        return $count;
    }

    public function enrollment(string $courseId, string $employeeId): ?array
    {
        return hr_one('SELECT * FROM course_enrollments WHERE course_id = ? AND employee_id = ?', [$courseId, $employeeId]);
    }

    public function lessons(string $courseId): array
    {
        return hr_all('SELECT * FROM course_lessons WHERE course_id = ? ORDER BY sort_order, title', [$courseId]);
    }

    public function questions(string $courseId): array
    {
        return hr_all('SELECT * FROM course_questions WHERE course_id = ? ORDER BY sort_order, question', [$courseId]);
    }

    /**
     * Marks the quiz: $answers maps question ids to the chosen choice. Records the score (and a certificate when
     * passed) and returns [flash type, message].
     */
    public function submitQuiz(array $course, array $enrollment, array $questions, array $answers, array $me): array
    {
        $correct = 0;
        foreach ($questions as $q) {
            if (isset($answers[$q['question_id']]) && (int) $answers[$q['question_id']] === (int) $q['correct_index']) {
                $correct++;
            }
        }
        $score = $questions ? round($correct / count($questions) * 100, 2) : 100.0;
        $passed = $score >= (int) $course['passing_score'];
        $certificate = null;
        if ($passed) {
            $year = date('Y');
            $n = (int) hr_val('SELECT COUNT(*) FROM course_enrollments WHERE certificate_no LIKE ?', ["CERT-$year-%"]);
            do {
                $certificate = sprintf('CERT-%s-%05d', $year, ++$n);
            } while (hr_val('SELECT 1 FROM course_enrollments WHERE certificate_no = ?', [$certificate]));
        }
        hr_exec(
            'UPDATE course_enrollments SET status = ?, score = ?, attempts = attempts + 1, completed_at = ?, certificate_no = ? WHERE enrollment_id = ?',
            [$passed ? 'Completed' : 'Failed', $score, $passed ? date('Y-m-d H:i:s') : null, $certificate, $enrollment['enrollment_id']]
        );
        if (!$passed) {
            return ['warning', "You scored $score%. You need {$course['passing_score']}% to pass. Review the lessons and try again."];
        }
        // Integration: finishing every required course completes the HR2 onboarding task.
        $remaining = (int) hr_val("SELECT COUNT(*) FROM courses c LEFT JOIN course_enrollments x ON x.course_id = c.course_id AND x.employee_id = ?
                                    WHERE c.is_mandatory = 1 AND c.status = 'Published' AND (x.status IS NULL OR x.status <> 'Completed')", [$me['employee_id']]);
        if ($remaining === 0) {
            if (hr_exec(
                "UPDATE onboarding_tasks SET completed_at = NOW(), completed_by = ? WHERE employee_id = ? AND action_url = '/hr2/learning/my-learning.php' AND completed_at IS NULL",
                [$me['user_id'], $me['employee_id']]
            )) {
                require_once APP_ROOT . '/app/Hr1/Onboarding/onboarding-notifications.php';
                hr_notify_onboarding_finished((string) $me['employee_id']); // only when that was the last open task
            }
        }
        return ['success', "Passed with $score%. Certificate $certificate is in My learning."];
    }

    /** Adds a lesson when both the title and the text are given; returns whether it did. */
    public function addLesson(string $courseId, string $title, string $content, int $sortOrder): bool
    {
        if ($title === '' || $content === '') {
            return false;
        }
        hr_exec(
            'INSERT INTO course_lessons (lesson_id, course_id, title, content, sort_order) VALUES (?, ?, ?, ?, ?)',
            [hr_uuid(), $courseId, $title, $content, $sortOrder]
        );
        return true;
    }

    /** Adds a quiz question: $choices has one choice per line, $correct is the number of the right one. */
    public function addQuestion(string $courseId, string $question, string $choices, int $correct, int $sortOrder): void
    {
        $choices = array_values(array_filter(array_map('trim', preg_split('/\R/', $choices))));
        $correctIndex = $correct - 1;
        if ($question === '' || count($choices) < 2 || !isset($choices[$correctIndex])) {
            throw new ValidationException('Enter a question, at least two choices (one per line) and the number of the correct choice.');
        }
        hr_exec(
            'INSERT INTO course_questions (question_id, course_id, question, choices, correct_index, sort_order) VALUES (?, ?, ?, ?, ?, ?)',
            [hr_uuid(), $courseId, $question, json_encode($choices, JSON_UNESCAPED_UNICODE), $correctIndex, $sortOrder]
        );
    }

    public function deleteLesson(string $courseId, string $lessonId): void
    {
        hr_exec('DELETE FROM course_lessons WHERE lesson_id = ? AND course_id = ?', [$lessonId, $courseId]);
    }

    public function deleteQuestion(string $courseId, string $questionId): void
    {
        hr_exec('DELETE FROM course_questions WHERE question_id = ? AND course_id = ?', [$questionId, $courseId]);
    }
}
