<?php

namespace App\Hr1\Recruitment;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Me;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use DateTimeImmutable;

/** HR1 applicant detail, stage history, and interview scheduling. */
final class ApplicationService
{
    public const OPEN_STAGES = ['New', 'Screening', 'Shortlisted', 'Assessment', 'Interview', 'Offer'];
    public const MOVABLE_STAGES = ['New', 'Screening', 'Shortlisted', 'Assessment', 'Interview', 'Rejected'];
    public const ROUNDS = ['Initial', 'Technical', 'Final'];
    public const MODES = ['Onsite', 'Online', 'Phone'];
    public const INTERVIEW_STATUSES = ['Scheduled', 'Done', 'No-show', 'Cancelled'];

    public function __construct(
        private AuditTrail $audit,
        private Notifier $notifier,
    ) {
    }

    public function find(string $applicationId): ?array
    {
        return Db::one(
            'SELECT a.*, ap.first_name, ap.middle_name, ap.last_name, ap.email, ap.phone, ap.dob, ap.gender, ap.address,
                    jp.title AS posting_title, jp.posting_id, jp.status AS posting_status,
                    jr.requisition_id, jr.department_id, jr.position_id AS requisition_position_id,
                    jr.contract_type_id AS requisition_contract_type_id, jr.salary_min, jr.salary_max, jr.slots, d.name AS department_name
               FROM applications a
               JOIN applicants ap ON ap.applicant_id = a.applicant_id
               JOIN job_postings jp ON jp.posting_id = a.posting_id
               JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
               LEFT JOIN departments d ON d.department_id = jr.department_id
              WHERE a.application_id = ?',
            [$applicationId],
        );
    }

    /** @return array{employee_id: null, department_id: string|null, assigned_employee_ids: list<string>} */
    public function target(string $applicationId, ?string $departmentId = null): array
    {
        $panel = Db::all(
            'SELECT DISTINCT ip.employee_id FROM interviews i
               JOIN interview_panel ip ON ip.interview_id = i.interview_id
              WHERE i.application_id = ?',
            [$applicationId],
        );

        return [
            'employee_id' => null,
            'department_id' => $departmentId,
            'assigned_employee_ids' => array_map(static fn (array $row): string => (string) $row['employee_id'], $panel),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function interviews(string $applicationId): array
    {
        return Db::all('SELECT * FROM interviews WHERE application_id = ? ORDER BY scheduled_at', [$applicationId]);
    }

    /** @return array<string, list<array<string, mixed>>> interview_id => scorecards */
    public function panels(string $applicationId, bool $includeComments): array
    {
        $rows = Db::all(
            'SELECT ip.interview_id, ip.employee_id, ip.score, ip.recommendation, ip.submitted_at,
                    ' . ($includeComments ? 'ip.comments' : 'NULL AS comments') . ',
                    CONCAT(e.first_name, \' \', e.last_name) AS name
               FROM interview_panel ip
               JOIN interviews i ON i.interview_id = ip.interview_id
               JOIN employees e ON e.employee_id = ip.employee_id
              WHERE i.application_id = ?',
            [$applicationId],
        );
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(string) $row['interview_id']][] = $row;
        }

        return $grouped;
    }

    /** @return list<array{employee_id: string, name: string, department_id: string|null}> */
    public function employees(): array
    {
        return Db::all(
            "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name, department_id
               FROM employees WHERE status IN (1, 2) ORDER BY first_name, last_name",
        );
    }

    /** @return list<array<string, mixed>> */
    public function history(string $applicationId): array
    {
        return Db::all(
            'SELECT h.*, u.username FROM application_stage_history h
               LEFT JOIN users u ON u.user_id = h.changed_by
              WHERE h.application_id = ? ORDER BY h.changed_at DESC',
            [$applicationId],
        );
    }

    public function move(array $application, User $user, string $stage, string $note, ?float $score): string
    {
        if (!in_array($stage, self::MOVABLE_STAGES, true)) {
            throw new RuleViolation('Offer and Hired are set by creating an offer and by hiring.');
        }
        if (!in_array($application['stage'], self::OPEN_STAGES, true)) {
            throw new RuleViolation('This application is closed (' . $application['stage'] . ').');
        }

        LaravelDB::transaction(function () use ($application, $user, $stage, $note, $score): void {
            if ($stage === 'Assessment' && $score !== null) {
                Db::exec('UPDATE applications SET assessment_score = ? WHERE application_id = ?', [$score, $application['application_id']]);
            }
            $this->moveStage($application, $stage, $note, (string) $user->user_id);
            $this->audit->log('hr1.application.stage', [
                'application_id' => $application['application_id'],
                'from_stage' => $application['stage'],
                'to_stage' => $stage,
            ]);
        });

        return 'Moved to ' . $stage . '.';
    }

    /** @param list<string> $panel */
    public function scheduleInterview(
        array $application,
        User $user,
        ?DateTimeImmutable $when,
        array $panel,
        string $round,
        string $mode,
        string $location,
    ): string {
        if (!$when) {
            throw new RuleViolation('Choose the interview date and time.');
        }
        $panel = array_values(array_unique(array_filter($panel, static fn ($id): bool => is_string($id) && $id !== '')));
        if ($panel === []) {
            throw new RuleViolation('Choose at least one interviewer.');
        }

        $validPanel = Db::all(
            'SELECT employee_id, user_id, first_name, last_name FROM employees WHERE employee_id IN ('
                . implode(', ', array_fill(0, count($panel), '?')) . ')',
            $panel,
        );
        if ($validPanel === []) {
            throw new RuleViolation('Choose at least one active interviewer.');
        }
        $validIds = array_fill_keys(array_map(static fn (array $employee): string => (string) $employee['employee_id'], $validPanel), true);
        $panel = array_values(array_filter($panel, static fn (string $id): bool => isset($validIds[$id])));
        $round = in_array($round, self::ROUNDS, true) ? $round : 'Initial';
        $mode = in_array($mode, self::MODES, true) ? $mode : 'Onsite';
        $interviewId = (string) Str::uuid();
        $scheduledAt = $when->format('Y-m-d H:i:00');
        $actor = Me::of($user);

        LaravelDB::transaction(function () use ($application, $interviewId, $scheduledAt, $mode, $location, $actor, $round, $panel, $when): void {
            Db::exec(
                'INSERT INTO interviews (interview_id, application_id, round, scheduled_at, mode, location_or_link, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$interviewId, $application['application_id'], $round, $scheduledAt, $mode, $location !== '' ? $location : null, $actor['user_id']],
            );
            foreach ($panel as $employeeId) {
                LaravelDB::table('interview_panel')->insertOrIgnore([
                    'interview_id' => $interviewId,
                    'employee_id' => $employeeId,
                ]);
            }
            if (in_array($application['stage'], ['New', 'Screening', 'Shortlisted', 'Assessment'], true)) {
                $this->moveStage($application, 'Interview', 'Interview scheduled for ' . $when->format('M j, Y g:i A'), $actor['user_id']);
            }

            if ($mode === 'Onsite' && Schema::hasTable('visitors')) {
                $host = Db::one(
                    "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id = ?",
                    [$panel[0]],
                );
                if ($host) {
                    Db::exec(
                        "INSERT INTO visitors (visit_id, visitor_name, company, phone, purpose, host_employee_id, host_name, expected_at, source, source_id, registered_by)
                         VALUES (?, ?, 'Applicant', ?, ?, ?, ?, ?, 'Interview', ?, ?)",
                        [
                            (string) Str::uuid(), $application['first_name'] . ' ' . $application['last_name'],
                            $application['phone'] ?? null, 'Job interview: ' . $application['posting_title'],
                            $host['employee_id'], $host['name'], $scheduledAt, $interviewId, $actor['user_id'],
                        ],
                    );
                }
            }
        });

        foreach ($validPanel as $member) {
            if (!in_array((string) $member['employee_id'], $panel, true) || !$member['user_id']) {
                continue;
            }
            $this->notifier->user(
                'employee',
                (string) $member['user_id'],
                $application['department_id'] ?? null,
                'interviews',
                $interviewId,
                'You are on an interview panel',
                $application['first_name'] . ' ' . $application['last_name'] . ' (' . $application['posting_title'] . ') on '
                    . $when->format('M j, g:i A') . '. Open Applicants > Interviews to score.',
            );
        }
        $this->audit->log('hr1.interview.schedule', ['application_id' => $application['application_id'], 'interview_id' => $interviewId]);

        return 'Interview scheduled. The panel was notified, and the applicant sees it on the careers portal.';
    }

    public function setInterviewStatus(string $applicationId, string $interviewId, string $status): string
    {
        if (!in_array($status, self::INTERVIEW_STATUSES, true)) {
            throw new RuleViolation('Unknown status.');
        }
        if (!Db::val('SELECT 1 FROM interviews WHERE interview_id = ? AND application_id = ?', [$interviewId, $applicationId])) {
            throw new RuleViolation('Interview not found.');
        }

        LaravelDB::transaction(function () use ($applicationId, $interviewId, $status): void {
            Db::exec('UPDATE interviews SET status = ? WHERE interview_id = ? AND application_id = ?', [$status, $interviewId, $applicationId]);
            if ($status === 'Cancelled' && Schema::hasTable('visitors')) {
                Db::exec(
                    "UPDATE visitors v JOIN interviews i ON i.interview_id = v.source_id SET v.status = 'Cancelled'
                      WHERE v.source = 'Interview' AND v.source_id = ? AND i.application_id = ? AND v.status = 'Expected'",
                    [$interviewId, $applicationId],
                );
            }
        });

        return 'Interview marked ' . $status . '.';
    }

    private function moveStage(array $application, string $stage, string $note, string $userId): void
    {
        if ($application['stage'] !== $stage) {
            Db::exec('UPDATE applications SET stage = ? WHERE application_id = ?', [$stage, $application['application_id']]);
        }
        if ($application['stage'] !== $stage || $note !== '') {
            Db::exec(
                'INSERT INTO application_stage_history (id, application_id, from_stage, to_stage, note, changed_by) VALUES (?, ?, ?, ?, ?, ?)',
                [
                    (string) Str::uuid(), $application['application_id'], $application['stage'], $stage,
                    $note !== '' ? $note : null, $userId,
                ],
            );
        }
    }
}
