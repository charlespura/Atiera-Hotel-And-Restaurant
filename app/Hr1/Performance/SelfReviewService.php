<?php

namespace Atiera\Hr1\Performance;

use Atiera\Exceptions\ValidationException;

/**
 * HR1 The employee's side of an appraisal: the self-review (a score of 1 to 5 on every goal and a comment), then
 * reading and acknowledging the approved result.
 *
 * Needs app/Support/hr1/hr1.php.
 */
final class SelfReviewService
{
    /** The employee's appraisals, newest cycle first. */
    public function mine(string $employeeId): array
    {
        return hr_all(
            "SELECT a.appraisal_id, a.status, a.final_score, a.overall_rating, a.acknowledged_at, c.name AS cycle_name, c.due_date, c.status AS cycle_status
               FROM appraisals a JOIN appraisal_cycles c ON c.cycle_id = a.cycle_id
              WHERE a.employee_id = ? ORDER BY c.period_start DESC",
            [$employeeId]
        );
    }

    /**
     * Save the self-review ($scores: goal_id => 1..5 for every goal) and send it to the manager, who is told
     * ($employeeName names the employee in that message).
     */
    public function submit(array $appraisal, array $scores, string $comments, string $employeeName): void
    {
        $valid = [];
        foreach ($appraisal['goals'] as $goal) {
            $value = (int) ($scores[$goal['goal_id']] ?? 0);
            if ($value < 1 || $value > 5) {
                throw new ValidationException('Rate yourself on every goal.');
            }
            $valid[$goal['goal_id']] = $value;
        }
        if ($comments === '') {
            throw new ValidationException('Write a short comment about your work in this period.');
        }
        hr_tx(function () use ($valid, $appraisal, $comments) {
            foreach ($valid as $goalId => $value) {
                hr_exec('UPDATE appraisal_goals SET self_score = ? WHERE goal_id = ? AND appraisal_id = ?', [$value, $goalId, $appraisal['appraisal_id']]);
            }
            hr_exec(
                "UPDATE appraisals SET self_comments = ?, self_submitted_at = NOW(), status = 'Manager review' WHERE appraisal_id = ?",
                [mb_substr($comments, 0, 3000), $appraisal['appraisal_id']]
            );
        });
        hr_notify_permission(
            'performance.review',
            $appraisal['department_id'],
            'appraisals',
            $appraisal['appraisal_id'],
            'Self-review done',
            $employeeName . ' finished the ' . $appraisal['cycle_name'] . ' self-review. You can rate them now.'
        );
    }

    /** Acknowledge the approved result, with optional remarks. */
    public function acknowledge(string $appraisalId, string $remarks): void
    {
        hr_exec(
            'UPDATE appraisals SET acknowledged_at = NOW(), employee_remarks = ? WHERE appraisal_id = ?',
            [mb_substr($remarks, 0, 1000) ?: null, $appraisalId]
        );
    }
}
