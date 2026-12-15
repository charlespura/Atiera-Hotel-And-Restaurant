<?php

namespace App\Hr1\Recruitment;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Db;
use App\Support\Me;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** HR1 interview scorecards and the scoped schedule. */
final class InterviewService
{
    public const RECOMMENDATIONS = ['Hire', 'Hold', 'Reject'];

    public function __construct(private Access $access, private Notifier $notifier)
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

        $done = LaravelDB::transaction(function () use ($employeeId, $interviewId, $score, $recommendation, $comments): bool {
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

            return $pending === 0;
        });
        if ($done) {
            try {
                $this->notifyScoresIn($interviewId);
            } catch (Throwable $exception) {
                Log::warning('HR1 interview score notice failed.', ['exception' => $exception, 'interview_id' => $interviewId]);
            }
        }

        return 'Scorecard submitted.';
    }

    /**
     * Once the whole panel has scored, the recruiters of that department and whoever scheduled the interview
     * get the average and the recommendations, so the application can move on.
     */
    private function notifyScoresIn(string $interviewId): void
    {
        $interview = Db::one(
            "SELECT i.interview_id, i.round, i.created_by, CONCAT(ap.first_name, ' ', ap.last_name) AS applicant, jp.title, jr.department_id
               FROM interviews i
               JOIN applications a ON a.application_id = i.application_id
               JOIN applicants ap ON ap.applicant_id = a.applicant_id
               JOIN job_postings jp ON jp.posting_id = a.posting_id
               LEFT JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
              WHERE i.interview_id = ?",
            [$interviewId],
        );
        if (!$interview) {
            return;
        }
        $scores = Db::all('SELECT score, recommendation FROM interview_panel WHERE interview_id = ?', [$interviewId]);
        $average = $scores === [] ? 0.0 : array_sum(array_map(static fn (array $row): float => (float) $row['score'], $scores)) / count($scores);
        $votes = [];
        foreach (self::RECOMMENDATIONS as $choice) {
            $count = count(array_filter($scores, static fn (array $row): bool => $row['recommendation'] === $choice));
            if ($count > 0) {
                $votes[] = $choice . ' ' . $count;
            }
        }
        $department = $interview['department_id'] !== null ? (string) $interview['department_id'] : null;
        $title = 'Interview scores are in: ' . $interview['applicant'];
        $message = $interview['applicant'] . ' (' . $interview['title'] . ', ' . strtolower((string) $interview['round']) . ' interview): average '
            . number_format($average, 1) . ' of 5, ' . implode(', ', $votes) . '. Move the application to its next stage.';
        $this->notifier->permission('recruitment.application.move', $department, 'interviews', $interviewId, $title, $message);
        $scheduler = (string) ($interview['created_by'] ?? '');
        if ($scheduler !== '' && $scheduler !== (string) auth()->id()
            && !LaravelDB::table('notifications')->where('source_table', 'interviews')->where('source_id', $interviewId)
                ->where('recipient_id', $scheduler)->where('title', $title)->exists()) {
            $this->notifier->user('employee', $scheduler, $department, 'interviews', $interviewId, $title, $message, true, true);
        }
    }
}
