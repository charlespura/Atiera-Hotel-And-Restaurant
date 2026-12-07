<?php

namespace Atiera\Hr1\Recruitment;

use Atiera\Exceptions\ValidationException;

/**
 * HR1 Interview scorecards: each panel member scores an interview (1 to 5) and recommends Hire, Hold or Reject;
 * the interview is Done once the whole panel has scored.
 *
 * Needs app/Support/hr1/hr1.php.
 */
final class InterviewService
{
    public const RECOMMENDATIONS = ['Hire', 'Hold', 'Reject'];

    /** Submit $employeeId's scorecard for interview $interviewId. Returns the success message. */
    public function submitScore(string $interviewId, $employeeId, int $score, string $recommendation, string $comments): string
    {
        $seat = hr_one(
            "SELECT ip.*, i.status FROM interview_panel ip JOIN interviews i ON i.interview_id = ip.interview_id WHERE ip.interview_id = ? AND ip.employee_id = ?",
            [$interviewId, $employeeId]
        );
        if (!$seat) {
            throw new ValidationException('You are not on this interview panel.');
        }
        if ($seat['status'] === 'Cancelled') {
            throw new ValidationException('This interview was cancelled.', 1);
        }
        if ($score < 1 || $score > 5 || !in_array($recommendation, self::RECOMMENDATIONS, true)) {
            throw new ValidationException('Give a score from 1 to 5 and a recommendation.');
        }
        hr_exec(
            'UPDATE interview_panel SET score = ?, recommendation = ?, comments = ?, submitted_at = NOW() WHERE interview_id = ? AND employee_id = ?',
            [$score, $recommendation, $comments ?: null, $interviewId, $employeeId]
        );
        $pending = (int) hr_val('SELECT COUNT(*) FROM interview_panel WHERE interview_id = ? AND submitted_at IS NULL', [$interviewId]);
        if ($pending === 0) {
            hr_exec("UPDATE interviews SET status = 'Done' WHERE interview_id = ? AND status = 'Scheduled'", [$interviewId]);
        }
        return 'Scorecard submitted.';
    }

    /** The interviews $employeeId sits on, the ones still to score first. */
    public function mine(string $employeeId): array
    {
        return hr_all(
            "SELECT i.*, ip.score, ip.recommendation, ip.comments, ip.submitted_at, a.application_id, a.reference_no,
                    CONCAT(ap.first_name, ' ', ap.last_name) AS applicant, jp.title
               FROM interview_panel ip
               JOIN interviews i ON i.interview_id = ip.interview_id
               JOIN applications a ON a.application_id = i.application_id
               JOIN applicants ap ON ap.applicant_id = a.applicant_id
               JOIN job_postings jp ON jp.posting_id = a.posting_id
              WHERE ip.employee_id = ? ORDER BY ip.submitted_at IS NOT NULL, i.scheduled_at",
            [$employeeId]
        );
    }

    /** Interviews from the last 30 days on, in the signed-in person's application scope, with panel scores. */
    public function scheduled(): array
    {
        [$scopeSql, $scopeParams] = hr1_application_scope();
        return hr_all(
            "SELECT i.*, a.application_id, CONCAT(ap.first_name, ' ', ap.last_name) AS applicant, jp.title, d.name AS department_name,
                    (SELECT COUNT(*) FROM interview_panel ip WHERE ip.interview_id = i.interview_id) AS panel_size,
                    (SELECT COUNT(*) FROM interview_panel ip WHERE ip.interview_id = i.interview_id AND ip.submitted_at IS NOT NULL) AS scored,
                    (SELECT ROUND(AVG(ip.score), 1) FROM interview_panel ip WHERE ip.interview_id = i.interview_id) AS avg_score
               FROM interviews i
               JOIN applications a ON a.application_id = i.application_id
               JOIN applicants ap ON ap.applicant_id = a.applicant_id
               JOIN job_postings jp ON jp.posting_id = a.posting_id
               JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
               LEFT JOIN departments d ON d.department_id = jr.department_id
              WHERE $scopeSql AND i.scheduled_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
              ORDER BY i.scheduled_at",
            $scopeParams
        );
    }
}
