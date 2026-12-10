<?php

namespace App\Hr1\Recruitment;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Db;
use App\Support\Me;
use Illuminate\Support\Facades\DB as LaravelDB;

/** HR1 interview scorecards and the scoped schedule. */
final class InterviewService
{
    public const RECOMMENDATIONS = ['Hire', 'Hold', 'Reject'];

    public function __construct(private Access $access)
    {
    }

    /** @return list<array<string, mixed>> */
    public function mine(?string $employeeId): array
    {
        if (!$employeeId) {
            return [];
        }

        return Db::all(
            "SELECT i.*, ip.score, ip.recommendation, ip.comments, ip.submitted_at,
                    a.application_id, a.reference_no, CONCAT(ap.first_name, ' ', ap.last_name) AS applicant, jp.title
               FROM interview_panel ip
               JOIN interviews i ON i.interview_id = ip.interview_id
               JOIN applications a ON a.application_id = i.application_id
               JOIN applicants ap ON ap.applicant_id = a.applicant_id
               JOIN job_postings jp ON jp.posting_id = a.posting_id
              WHERE ip.employee_id = ?
              ORDER BY CASE WHEN ip.submitted_at IS NULL THEN 0 ELSE 1 END, i.scheduled_at",
            [$employeeId],
        );
    }

    /** @return list<array<string, mixed>> */
    public function scheduled(User $user): array
    {
        $me = Me::of($user);
        $panel = 'EXISTS (
            SELECT 1 FROM interview_panel ip
             WHERE ip.interview_id = i.interview_id AND ip.employee_id = ?
        )';
        $scope = $this->access->scope($user, 'recruitment.interview.schedule');
        if ($scope === 'all') {
            $where = ['1 = 1'];
            $params = [];
        } elseif ($scope === 'department') {
            $where = ['(jr.department_id = ? OR ' . $panel . ')'];
            $params = [$me['department_id'] ?? '', $me['employee_id'] ?? ''];
        } elseif ($scope === 'own') {
            $where = [$panel];
            $params = [$me['employee_id'] ?? ''];
        } else {
            return [];
        }

        $params[] = now()->subDays(30)->startOfDay()->format('Y-m-d H:i:s');

        return Db::all(
            'SELECT i.*, a.application_id, CONCAT(ap.first_name, \' \', ap.last_name) AS applicant, jp.title,
                    d.name AS department_name,
                    (SELECT COUNT(*) FROM interview_panel ip WHERE ip.interview_id = i.interview_id) AS panel_size,
                    (SELECT COUNT(*) FROM interview_panel ip WHERE ip.interview_id = i.interview_id AND ip.submitted_at IS NOT NULL) AS scored,
                    (SELECT ROUND(AVG(ip.score), 1) FROM interview_panel ip WHERE ip.interview_id = i.interview_id) AS avg_score
               FROM interviews i
               JOIN applications a ON a.application_id = i.application_id
               JOIN applicants ap ON ap.applicant_id = a.applicant_id
               JOIN job_postings jp ON jp.posting_id = a.posting_id
               JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
               LEFT JOIN departments d ON d.department_id = jr.department_id
              WHERE ' . implode(' AND ', $where) . ' AND i.scheduled_at >= ?
              ORDER BY i.scheduled_at',
            $params,
        );
    }

    public function submitScore(User $user, string $interviewId, int $score, string $recommendation, string $comments): string
    {
        $employeeId = Me::of($user)['employee_id'];
        if (!$employeeId) {
            throw new RuleViolation('You are not on this interview panel.');
        }
        $seat = Db::one(
            'SELECT ip.*, i.status FROM interview_panel ip
               JOIN interviews i ON i.interview_id = ip.interview_id
              WHERE ip.interview_id = ? AND ip.employee_id = ?',
            [$interviewId, $employeeId],
        );
        if (!$seat) {
            throw new RuleViolation('You are not on this interview panel.');
        }
        if ($seat['status'] === 'Cancelled') {
            throw new RuleViolation('This interview was cancelled.');
        }
        if ($score < 1 || $score > 5 || !in_array($recommendation, self::RECOMMENDATIONS, true)) {
            throw new RuleViolation('Give a score from 1 to 5 and a recommendation.');
        }

        LaravelDB::transaction(function () use ($employeeId, $interviewId, $score, $recommendation, $comments): void {
            Db::exec(
                'UPDATE interview_panel SET score = ?, recommendation = ?, comments = ?, submitted_at = CURRENT_TIMESTAMP
                  WHERE interview_id = ? AND employee_id = ?',
                [$score, $recommendation, $comments !== '' ? $comments : null, $interviewId, $employeeId],
            );
            $pending = (int) Db::val(
                'SELECT COUNT(*) FROM interview_panel WHERE interview_id = ? AND submitted_at IS NULL',
                [$interviewId],
            );
            if ($pending === 0) {
                Db::exec("UPDATE interviews SET status = 'Done' WHERE interview_id = ? AND status = 'Scheduled'", [$interviewId]);
            }
        });

        return 'Scorecard submitted.';
    }
}
