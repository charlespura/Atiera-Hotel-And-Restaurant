<?php

namespace App\Hr1\Recruitment;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Mail\SendGuestEmail;
use App\Support\Mail\StaffNote;
use App\Support\Me;
use App\Support\Notifications\Notifier;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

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
    ) {}

    /** @return array<string, mixed>|null */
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
                    '.($includeComments ? 'ip.comments' : 'NULL AS comments').',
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

    /** @return list<array<string, mixed>> employee_id, name, department_id */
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

    /** @param array<string, mixed> $application */
    public function move(array $application, User $user, string $stage, string $note, ?float $score): string
    {
        if (! in_array($stage, self::MOVABLE_STAGES, true)) {
            throw new RuleViolation(__('Offer and Hired are set by creating an offer and by hiring.'));
        }
        if (! in_array($application['stage'], self::OPEN_STAGES, true)) {
            throw new RuleViolation(__('This application is closed (:value1).', ['value1' => $application['stage']]));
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

        return 'Moved to '.$stage.'.';
    }

    /**
     * @param list<string> $panel
     * @param array<string, mixed> $application
     */
    public function scheduleInterview(
        array $application,
        User $user,
        ?DateTimeImmutable $when,
        array $panel,
        string $round,
        string $mode,
        string $location,
    ): string {
        if (! $when) {
            throw new RuleViolation(__('Choose the interview date and time.'));
        }
        $panel = array_values(array_unique(array_filter($panel, static fn (string $id): bool => $id !== '')));
        if ($panel === []) {
            throw new RuleViolation(__('Choose at least one interviewer.'));
        }

        $validPanel = Db::all(
            'SELECT employee_id, user_id, first_name, last_name FROM employees WHERE employee_id IN ('
                .implode(', ', array_fill(0, count($panel), '?')).')',
            $panel,
        );
        if ($validPanel === []) {
            throw new RuleViolation(__('Choose at least one active interviewer.'));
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
                $this->moveStage($application, 'Interview', 'Interview scheduled for '.$when->format('M j, Y g:i A'), $actor['user_id']);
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
                            (string) Str::uuid(), $application['first_name'].' '.$application['last_name'],
                            $application['phone'] ?? null, 'Job interview: '.$application['posting_title'],
                            $host['employee_id'], $host['name'], $scheduledAt, $interviewId, $actor['user_id'],
                        ],
                    );
                }
            }
        });

        foreach ($validPanel as $member) {
            if (! in_array((string) $member['employee_id'], $panel, true) || ! $member['user_id']) {
                continue;
            }
            $this->notifier->user(
                'employee',
                (string) $member['user_id'],
                $application['department_id'] ?? null,
                'interviews',
                $interviewId,
                'You are on an interview panel',
                $application['first_name'].' '.$application['last_name'].' ('.$application['posting_title'].') on '
                    .$when->format('M j, g:i A').'. Open Applicants > Interviews to score.',
            );
        }
        $this->audit->log('hr1.interview.schedule', ['application_id' => $application['application_id'], 'interview_id' => $interviewId]);

        return 'Interview scheduled. The panel was notified, and the applicant sees it on the careers portal.';
    }

    public function setInterviewStatus(string $applicationId, string $interviewId, string $status): string
    {
        if (! in_array($status, self::INTERVIEW_STATUSES, true)) {
            throw new RuleViolation(__('Unknown status.'));
        }
        if (! Db::val('SELECT 1 FROM interviews WHERE interview_id = ? AND application_id = ?', [$interviewId, $applicationId])) {
            throw new RuleViolation(__('Interview not found.'));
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

        return 'Interview marked '.$status.'.';
    }

    /** @return list<array<string, mixed>> */
    public function offers(string $applicationId): array
    {
        return Db::all(
            'SELECT o.*, p.title AS position_title, c.name AS contract_name, u.username AS prepared_by
               FROM job_offers o
               LEFT JOIN positions p ON p.position_id = o.position_id
               LEFT JOIN contract_types c ON c.contract_type_id = o.contract_type_id
               LEFT JOIN users u ON u.user_id = o.created_by
              WHERE o.application_id = ? ORDER BY o.created_at DESC',
            [$applicationId],
        );
    }

    /**
     * @param list<array<string, mixed>> $offers
     * @return array<string, mixed>|null
     */
    public static function activeOffer(array $offers): ?array
    {
        foreach ($offers as $offer) {
            if (in_array($offer['status'], ['Pending Approval', 'Approved', 'Sent', 'Accepted'], true)) {
                return $offer;
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> contract_type_id, name */
    public function contracts(): array
    {
        return Db::all("SELECT contract_type_id, name FROM contract_types WHERE is_active = 1 AND name <> '' ORDER BY name");
    }

    /** @return list<array<string, mixed>> position_id, label */
    public function positions(): array
    {
        return Db::all(
            "SELECT p.position_id, CONCAT(p.title, IFNULL(CONCAT(' · ', d.name), '')) AS label
               FROM positions p LEFT JOIN departments d ON d.department_id = p.department_id ORDER BY p.title",
        );
    }

    /**
     * Prepare an offer and send it for approval by another person.
     *
     * @param array<string, mixed> $application
     * @param array<mixed> $input
     */
    public function createOffer(array $application, User $user, array $input): string
    {
        $applicationId = (string) $application['application_id'];
        if (Db::val(
            "SELECT 1 FROM job_offers WHERE application_id = ? AND status IN ('Pending Approval','Approved','Sent','Accepted')",
            [$applicationId],
        )) {
            throw new RuleViolation(__('There is already an active offer. Withdraw it first.'));
        }

        $start = (string) ($input['start_date'] ?? '');
        $expires = (string) ($input['expires_at'] ?? '');
        $salary = (float) ($input['salary_amount'] ?? 0);
        $positionId = trim((string) ($input['position_id'] ?? ''));
        $contractTypeId = trim((string) ($input['contract_type_id'] ?? ''));
        if ($start === '' || $expires === '' || $salary <= 0 || $positionId === '' || $contractTypeId === '') {
            throw new RuleViolation(__('Position, employment type, salary, start date and answer-by date are required.'));
        }
        if (! Db::val('SELECT 1 FROM contract_types WHERE contract_type_id = ? AND is_active = 1', [$contractTypeId])) {
            throw new RuleViolation(__('Choose an active employment type.'));
        }
        if ($expires < now()->toDateString()) {
            throw new RuleViolation(__('The answer-by date is in the past.'));
        }

        $me = Me::of($user);
        $offerId = (string) Str::uuid();
        LaravelDB::transaction(function () use ($application, $input, $me, $offerId, $start, $expires, $salary, $positionId, $contractTypeId): void {
            Db::exec(
                'INSERT INTO job_offers (offer_id, application_id, position_id, contract_type_id, salary_amount, start_date, expires_at, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $offerId, $application['application_id'], $positionId, $contractTypeId, $salary, $start, $expires,
                    ($input['notes'] ?? '') !== '' ? $input['notes'] : null, $me['user_id'],
                ],
            );
            $this->moveStage(
                $application,
                'Offer',
                'Offer prepared: PHP '.number_format($salary, 2).' / month, start '.$start,
                (string) $me['user_id'],
            );
        });
        $this->notifier->permission(
            'recruitment.offer.approve',
            (string) $application['department_id'],
            'job_offers',
            $offerId,
            'Job offer needs approval',
            'Offer for '.$application['first_name'].' '.$application['last_name'].' ('.$application['posting_title'].').',
        );
        $this->audit->log('hr1.offer.create', ['offer_id' => $offerId, 'application_id' => $applicationId]);

        return 'Offer created. A manager or HR admin (not you) must approve it before the applicant sees it.';
    }

    /**
     * @param array<string, mixed> $application
     * @return array{0: 'success'|'info', 1: string}
     */
    public function decideOffer(array $application, User $user, string $offerId, bool $approve, string $note): array
    {
        $applicationId = (string) $application['application_id'];
        $offer = Db::one(
            "SELECT * FROM job_offers WHERE offer_id = ? AND application_id = ? AND status = 'Pending Approval'",
            [$offerId, $applicationId],
        );
        if (! $offer) {
            throw new RuleViolation(__('This offer is not waiting for approval.'));
        }
        if ((string) $offer['created_by'] === (string) $user->user_id) {
            throw new RuleViolation(__('You prepared this offer, so someone else must approve it.'));
        }

        $status = $approve ? 'Sent' : 'Rejected';
        $historyNote = $approve
            ? 'Offer approved and sent to the applicant'
            : 'Offer approval rejected: '.($note !== '' ? $note : 'no reason given');
        LaravelDB::transaction(function () use ($applicationId, $offer, $user, $status, $historyNote): void {
            Db::exec(
                'UPDATE job_offers SET status = ?, approved_by = ?, approved_at = CURRENT_TIMESTAMP WHERE offer_id = ?',
                [$status, $user->user_id, $offer['offer_id']],
            );
            $this->moveStage(
                ['application_id' => $applicationId, 'stage' => 'Offer'],
                'Offer',
                $historyNote,
                (string) $user->user_id,
            );
        });
        $this->audit->log('hr1.offer.'.($approve ? 'approve' : 'reject'), ['offer_id' => $offer['offer_id']]);

        if ($approve && ! empty($application['email'])) {
            $url = url('/careers/my-applications.php?id='.rawurlencode($applicationId));
            $body = '<p>Congratulations! We would like to offer you the '.e((string) $application['posting_title'])
                .' position.</p><p><a href="'.e($url).'">Review and answer your offer</a> on the ATIERA careers portal.</p>';
            SendGuestEmail::later(
                (string) $application['email'],
                'You have a job offer from ATIERA',
                $body,
                new StaffNote('recruitment.offer.create', (string) $application['department_id'], 'job_offers', (string) $offer['offer_id'], 'Job offer email not sent',
                    'The email telling '.$application['first_name'].' '.$application['last_name'].' about the offer for '.$application['posting_title'].' could not be sent to '.$application['email']
                    .'. The offer is on their careers page. Please call or message them.'),
                'Congratulations! Review your job offer at '.$url,
            );
        }

        return $approve
            ? ['success', 'Offer approved and sent to the applicant.']
            : ['info', 'Offer rejected. The recruiter can prepare a new one.'];
    }

    public function withdrawOffer(string $applicationId, string $offerId, User $user): void
    {
        LaravelDB::transaction(function () use ($applicationId, $offerId, $user): void {
            $changed = Db::exec(
                "UPDATE job_offers SET status = 'Withdrawn' WHERE offer_id = ? AND application_id = ? AND status IN ('Pending Approval','Approved','Sent')",
                [$offerId, $applicationId],
            );
            if ($changed === 0) {
                throw new RuleViolation(__('This offer can no longer be withdrawn.'));
            }
            $this->moveStage(
                ['application_id' => $applicationId, 'stage' => 'Offer'],
                'Offer',
                'Offer withdrawn',
                (string) $user->user_id,
            );
        });
        $this->audit->log('hr1.offer.withdraw', ['offer_id' => $offerId, 'application_id' => $applicationId]);
    }

    /** @param array<string, mixed> $application */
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

    /** @return array<string, mixed>|null an applicant's onboarding document with the application's reference */
    public function document(string $documentId): ?array
    {
        return Db::one('SELECT d.*, a.reference_no FROM applicant_documents d JOIN applications a ON a.application_id = d.application_id WHERE d.document_id = ?', [$documentId]);
    }
}
