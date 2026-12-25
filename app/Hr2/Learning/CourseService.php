<?php

namespace App\Hr2\Learning;

use App\Exceptions\RuleViolation;
use App\Hr1\Onboarding\TaskService;
use App\Support\Db;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;

/** HR2 Learning courses: catalog, enrollment, lessons, quizzes and completion certificates. */
final class CourseService
{
    public const STATUSES = ['Draft', 'Published', 'Archived'];

    public function __construct(private Notifier $notifier, private TaskService $onboarding) {}

    /**
     * Published courses are public to employees; managers can also see drafts and archived courses.
     *
     * @return list<array<string, mixed>>
     */
    public function catalog(string $employeeId, bool $canManage): array
    {
        return Db::all("SELECT c.*, (SELECT COUNT(*) FROM course_lessons l WHERE l.course_id = c.course_id) AS lessons,
            (SELECT COUNT(*) FROM course_questions q WHERE q.course_id = c.course_id) AS questions,
            (SELECT COUNT(*) FROM course_enrollments x WHERE x.course_id = c.course_id) AS enrolled,
            (SELECT COUNT(*) FROM course_enrollments x WHERE x.course_id = c.course_id AND x.status = 'Completed') AS completed,
            me.status AS my_status
            FROM courses c LEFT JOIN course_enrollments me ON me.course_id = c.course_id AND me.employee_id = ?
            WHERE c.status = 'Published' OR ? = 1
            ORDER BY c.is_mandatory DESC, FIELD(c.status, 'Published', 'Draft', 'Archived'), c.title",
            [$employeeId, $canManage ? 1 : 0]);
    }

    /** @return array<string, mixed>|null */
    public function find(string $courseId): ?array
    {
        return Db::one('SELECT * FROM courses WHERE course_id = ?', [$courseId]);
    }

    public function enroll(string $courseId, ?string $employeeId): bool
    {
        if (! Db::val("SELECT 1 FROM courses WHERE course_id = ? AND status = 'Published'", [$courseId])) {
            return false;
        }
        if ($employeeId !== null && $employeeId !== '') {
            Db::exec('INSERT IGNORE INTO course_enrollments (enrollment_id, course_id, employee_id) VALUES (?, ?, ?)',
                [(string) Str::uuid(), $courseId, $employeeId]);
        }

        return true;
    }

    /** @param array<string, mixed> $input */
    public function save(string $courseId, string $userId, array $input, bool $mandatory): ?string
    {
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            throw new RuleViolation(__('Enter a course title.'));
        }
        $values = [
            mb_substr($title, 0, 200), $input['description'] ?: null, $input['category'] ?: null,
            $mandatory ? 1 : 0, max(1, min(100, (int) $input['passing_score'])),
            in_array($input['status'], self::STATUSES, true) ? $input['status'] : 'Draft',
        ];
        if ($courseId !== '') {
            Db::exec('UPDATE courses SET title = ?, description = ?, category = ?, is_mandatory = ?, passing_score = ?, status = ? WHERE course_id = ?',
                [...$values, $courseId]);

            return null;
        }

        $courseId = (string) Str::uuid();
        Db::exec('INSERT INTO courses (title, description, category, is_mandatory, passing_score, status, course_id, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $courseId, $userId]);

        return $courseId;
    }

    public function assign(string $courseId, string $departmentId): int
    {
        $count = Db::exec("INSERT IGNORE INTO course_enrollments (enrollment_id, course_id, employee_id)
            SELECT UUID(), ?, employee_id FROM employees WHERE status IN (1, 2) AND (? = '' OR department_id = ?)",
            [$courseId, $departmentId, $departmentId]);
        foreach (Db::all("SELECT user_id FROM employees WHERE status IN (1, 2) AND user_id IS NOT NULL
            AND (? = '' OR department_id = ?) LIMIT 500", [$departmentId, $departmentId]) as $row) {
            $this->notifier->user('employee', $row['user_id'], null, 'courses', $courseId, 'New course assigned',
                'Open Learning > My learning to start: '.(string) Db::val('SELECT title FROM courses WHERE course_id = ?', [$courseId]));
        }

        return $count;
    }

    /** @return array<string, mixed>|null */
    public function enrollment(string $courseId, string $employeeId): ?array
    {
        return Db::one('SELECT * FROM course_enrollments WHERE course_id = ? AND employee_id = ?', [$courseId, $employeeId]);
    }

    /** @return list<array<string, mixed>> */
    public function lessons(string $courseId): array
    {
        return Db::all('SELECT * FROM course_lessons WHERE course_id = ? ORDER BY sort_order, title', [$courseId]);
    }

    /** @return list<array<string, mixed>> */
    public function questions(string $courseId): array
    {
        return Db::all('SELECT * FROM course_questions WHERE course_id = ? ORDER BY sort_order, question', [$courseId]);
    }

    /**
     * @param array<string, mixed> $course
     * @param array<string, mixed> $enrollment
     * @param array<string, string|null> $me
     * @param list<array<string, mixed>> $questions
     * @param array<mixed> $answers
     * @return array{0: string, 1: string}
     */
    public function submitQuiz(array $course, array $enrollment, array $questions, array $answers, array $me): array
    {
        $correct = 0;
        foreach ($questions as $question) {
            if (isset($answers[$question['question_id']]) && (int) $answers[$question['question_id']] === (int) $question['correct_index']) {
                $correct++;
            }
        }
        $score = $questions ? round($correct / count($questions) * 100, 2) : 100.0;
        $passed = $score >= (int) $course['passing_score'];
        $certificate = null;
        if ($passed) {
            $year = date('Y');
            $number = (int) Db::val('SELECT COUNT(*) FROM course_enrollments WHERE certificate_no LIKE ?', ["CERT-$year-%"]);
            do {
                $certificate = sprintf('CERT-%s-%05d', $year, ++$number);
            } while (Db::val('SELECT 1 FROM course_enrollments WHERE certificate_no = ?', [$certificate]));
        }
        Db::exec('UPDATE course_enrollments SET status = ?, score = ?, attempts = attempts + 1, completed_at = ?, certificate_no = ? WHERE enrollment_id = ?',
            [$passed ? 'Completed' : 'Failed', $score, $passed ? date('Y-m-d H:i:s') : null, $certificate, $enrollment['enrollment_id']]);
        if (! $passed) {
            return ['warning', "You scored $score%. You need {$course['passing_score']}% to pass. Review the lessons and try again."];
        }

        $this->onboarding->completeLearningTask((string) $me['employee_id'], (string) $me['user_id']);

        return ['success', "Passed with $score%. Certificate $certificate is in My learning."];
    }

    public function addLesson(string $courseId, string $title, string $content, int $sortOrder): bool
    {
        if (trim($title) === '' || trim($content) === '') {
            return false;
        }
        Db::exec('INSERT INTO course_lessons (lesson_id, course_id, title, content, sort_order) VALUES (?, ?, ?, ?, ?)',
            [(string) Str::uuid(), $courseId, mb_substr($title, 0, 200), $content, $sortOrder]);

        return true;
    }

    public function addQuestion(string $courseId, string $question, string $choices, int $correct, int $sortOrder): void
    {
        $choices = array_values(array_filter(array_map('trim', preg_split('/\R/', $choices) ?: [])));
        $correctIndex = $correct - 1;
        if (trim($question) === '' || count($choices) < 2 || ! isset($choices[$correctIndex])) {
            throw new RuleViolation(__('Enter a question, at least two choices (one per line) and the number of the correct choice.'));
        }
        Db::exec('INSERT INTO course_questions (question_id, course_id, question, choices, correct_index, sort_order) VALUES (?, ?, ?, ?, ?, ?)',
            [(string) Str::uuid(), $courseId, mb_substr($question, 0, 500), json_encode($choices, JSON_UNESCAPED_UNICODE), $correctIndex, $sortOrder]);
    }

    public function deleteLesson(string $courseId, string $lessonId): void
    {
        Db::exec('DELETE FROM course_lessons WHERE lesson_id = ? AND course_id = ?', [$lessonId, $courseId]);
    }

    public function deleteQuestion(string $courseId, string $questionId): void
    {
        Db::exec('DELETE FROM course_questions WHERE question_id = ? AND course_id = ?', [$questionId, $courseId]);
    }
}
