<?php

namespace Atiera\Hr1\Performance;

use Atiera\Exceptions\ValidationException;

/**
 * HR1 Probation reviews: the manager reviews a new hire at month 3 and month 5; an approver (never the writer)
 * approves or returns it. Approving a final (month 5+) "Regularize" review makes the employee Regular and records
 * the regularization in the job history.
 *
 * Needs app/Support/hr1/hr1.php.
 */
final class ProbationService
{
    public const RECOMMENDATIONS = ['Regularize', 'Do not regularize'];
    /** List tabs: key => condition. */
    public const TABS = ['due' => "r.status IN ('Due','Returned') AND r.due_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)", 'submitted' => "r.status = 'Submitted'", 'all' => '1 = 1'];

    public function find(string $reviewId): ?array
    {
        return hr_one('SELECT r.*, e.department_id, e.user_id FROM probation_reviews r JOIN employees e ON e.employee_id = r.employee_id WHERE r.review_id = ?', [$reviewId]);
    }

    /** The manager's review: a rating of 1 to 5, a recommendation and comments; the approvers are told. */
    public function submit(array $review, array $employee, array $me, int $rating, string $recommendation, string $comments): void
    {
        if (!in_array($review['status'], ['Due', 'Returned'], true)) {
            throw new ValidationException('This review was already submitted.', 1);
        }
        if ($rating < 1 || $rating > 5 || !in_array($recommendation, self::RECOMMENDATIONS, true) || $comments === '') {
            throw new ValidationException('Give a rating, a recommendation and comments.');
        }
        $summary = self::attendance($employee);
        hr_exec(
            "UPDATE probation_reviews SET attendance_summary = ?, rating = ?, recommendation = ?, comments = ?, reviewed_by = ?, submitted_at = NOW(), status = 'Submitted' WHERE review_id = ?",
            [json_encode($summary), $rating, $recommendation, $comments, $me['user_id'], $review['review_id']]
        );
        hr_notify_permission('probation.review.approve', $review['department_id'], 'probation_reviews', $review['review_id'], 'Probation review submitted', $employee['full_name'] . ' month-' . $review['review_month'] . ' review needs approval.');
    }

    public function returnToManager(array $review): void
    {
        hr_exec("UPDATE probation_reviews SET status = 'Returned' WHERE review_id = ?", [$review['review_id']]);
    }

    /**
     * Approve the review as $me. A final "Regularize" review makes the employee Regular. Returns
     * [flash type, message, link or null].
     */
    public function approve(array $review, array $employee, array $me): array
    {
        $isFinal = (int) $review['review_month'] >= 5;
        hr_tx(function () use ($review, $employee, $me, $isFinal) {
            hr_exec("UPDATE probation_reviews SET status = 'Approved', approved_by = ?, approved_at = NOW() WHERE review_id = ?", [$me['user_id'], $review['review_id']]);
            if ($isFinal && $review['recommendation'] === 'Regularize') {
                $regular = hr_regular_contract_type_id();
                if ($regular) {
                    hr_exec('UPDATE employees SET contract_type_id = ? WHERE employee_id = ?', [$regular, $employee['employee_id']]);
                }
                hr_exec(
                    "INSERT INTO employee_job_history (history_id, employee_id, change_type, from_department_id, to_department_id, from_position_id, to_position_id, effective_date, remarks, changed_by)
                         VALUES (?, ?, 'Regularization', ?, ?, ?, ?, CURDATE(), 'Passed probation', ?)",
                    [hr_uuid(), $employee['employee_id'], $employee['department_id'], $employee['department_id'], $employee['position_id'], $employee['position_id'], $me['user_id']]
                );
            }
        });
        if ($isFinal && $review['recommendation'] === 'Regularize') {
            if ($employee['user_id']) {
                hr_notify('employee', $employee['user_id'], null, 'probation_reviews', $review['review_id'], 'You are now a regular employee', 'Congratulations on passing your probation!');
            }
            return ['success', $employee['full_name'] . ' is now a Regular employee.', null];
        }
        if ($isFinal) {
            return [
                'warning',
                'Approved: do not regularize. Start the separation (End of Contract) before the probation ends.',
                app_url('/hr4/separation/requests.php?employee=' . rawurlencode($employee['employee_id']) . '&type=' . rawurlencode((string) hr_val("SELECT name FROM hr_separation_types WHERE system_key = 'end_of_contract' AND is_active = 1"))),
            ];
        }
        return ['success', 'Month-' . $review['review_month'] . ' review approved.', null];
    }

    /** Reviews of active and probationary employees in the signed-in person's scope matching $tab, by due date. */
    public function list(string $tab): array
    {
        [$scopeSql, $scopeParams] = hr_scope('probation.review.approve') === 'all' ? ['1 = 1', []] : hr_scope_filter('probation.review.submit');
        return hr_all(
            "SELECT r.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.hire_date, d.name AS department_name, p.title AS position_title
               FROM probation_reviews r JOIN employees e ON e.employee_id = r.employee_id
               LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN positions p ON p.position_id = e.position_id
              WHERE " . self::TABS[$tab] . " AND $scopeSql AND e.status IN (1, 2)
              ORDER BY r.due_date",
            $scopeParams
        );
    }

    /** The employee's attendance since hire (or today). */
    public static function attendance(array $employee): array
    {
        return hr1_attendance_summary($employee, $employee['hire_date'] ?: date('Y-m-d'));
    }
}
