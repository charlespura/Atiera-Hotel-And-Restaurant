<?php

namespace Atiera\Hr1\Recruitment;

use Atiera\Exceptions\ValidationException;
use DateTime;

/**
 * HR1 One application: moving it through the stages, interviews, the job offer, the pre-employment documents and
 * what the application page shows. Hiring is hr1_hire() and the stage log hr1_move_stage() / hr1_log_stage()
 * (app/Support/hr1/hr1.php). Refusals throw ValidationException (a RuntimeException).
 *
 * Needs app/Support/hr1/hr1.php.
 */
final class ApplicationService
{
    public const ROUNDS = ['Initial', 'Technical', 'Final'];
    public const MODES = ['Onsite', 'Online', 'Phone'];
    public const INTERVIEW_STATUSES = ['Scheduled', 'Done', 'No-show', 'Cancelled'];
    /** An offer in one of these blocks a new one. */
    public const ACTIVE_OFFER = ['Pending Approval', 'Approved', 'Sent', 'Accepted'];

    /** Move $app to stage $to (not Offer or Hired), keeping $score when it goes to Assessment. Returns the message. */
    public function move(array $app, string $to, string $note, ?float $score): string
    {
        if (!in_array($to, HR1_MOVABLE_STAGES, true)) {
            throw new ValidationException('Offer and Hired are set by creating an offer and by hiring.');
        }
        hr_tx(function () use ($app, $to, $note, $score) {
            if ($to === 'Assessment' && $score !== null) {
                hr_exec('UPDATE applications SET assessment_score = ? WHERE application_id = ?', [$score, $app['application_id']]);
            }
            hr1_move_stage($app, $to, $note);
        });
        return "Moved to $to.";
    }

    /**
     * Schedule an interview for $app at $when with the $panel employees ($round, $mode as given; unknown values
     * fall back to Initial and Onsite). An on-site interview pre-registers the applicant at the front desk, and
     * the panel is told. Returns the message.
     */
    public function scheduleInterview(array $app, array $me, ?DateTime $when, array $panel, string $round, string $mode, string $location): string
    {
        if (!$when) {
            throw new ValidationException('Choose the interview date and time.');
        }
        if (!$panel) {
            throw new ValidationException('Choose at least one interviewer.');
        }
        $interviewId = hr_uuid();
        $round = in_array($round, self::ROUNDS, true) ? $round : 'Initial';
        $mode = in_array($mode, self::MODES, true) ? $mode : 'Onsite';
        hr_tx(function () use ($app, $interviewId, $when, $panel, $me, $round, $mode, $location) {
            hr_exec(
                'INSERT INTO interviews (interview_id, application_id, round, scheduled_at, mode, location_or_link, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$interviewId, $app['application_id'], $round, $when->format('Y-m-d H:i:00'), $mode, $location ?: null, $me['user_id']]
            );
            foreach ($panel as $employeeId) {
                hr_exec('INSERT IGNORE INTO interview_panel (interview_id, employee_id) SELECT ?, employee_id FROM employees WHERE employee_id = ?', [$interviewId, $employeeId]);
            }
            if (in_array($app['stage'], ['New', 'Screening', 'Shortlisted', 'Assessment'], true)) {
                hr1_move_stage($app, 'Interview', 'Interview scheduled for ' . $when->format('M j, Y g:i A'));
            }
            // ADM: an on-site interview pre-registers the applicant at the front desk (host = first panel member).
            $host = $mode === 'Onsite' ? hr_one("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id = ?", [$panel[0]]) : null;
            if ($host && hr_val("SHOW TABLES LIKE 'visitors'")) {
                hr_exec(
                    "INSERT INTO visitors (visit_id, visitor_name, company, phone, purpose, host_employee_id, host_name, expected_at, source, source_id, registered_by)
                         VALUES (?, ?, 'Applicant', ?, ?, ?, ?, ?, 'Interview', ?, ?)",
                    [hr_uuid(), $app['first_name'] . ' ' . $app['last_name'], $app['phone'] ?? null, 'Job interview: ' . $app['posting_title'],
                     $host['employee_id'], $host['name'], $when->format('Y-m-d H:i:00'), $interviewId, $me['user_id']]
                );
            }
        });
        foreach (hr_all('SELECT e.user_id FROM interview_panel ip JOIN employees e ON e.employee_id = ip.employee_id WHERE ip.interview_id = ? AND e.user_id IS NOT NULL', [$interviewId]) as $row) {
            hr_notify(
                'employee',
                $row['user_id'],
                null,
                'interviews',
                $interviewId,
                'You are on an interview panel',
                $app['first_name'] . ' ' . $app['last_name'] . ' (' . $app['posting_title'] . ') on ' . $when->format('M j, g:i A') . '. Open Applicants > Interviews to score.'
            );
        }
        return 'Interview scheduled. The panel was notified, and the applicant sees it on the careers portal.';
    }

    /** Mark interview $interviewId of application $appId; a cancelled one is no longer expected at the front desk. */
    public function setInterviewStatus(string $appId, string $interviewId, string $status): string
    {
        if (!in_array($status, self::INTERVIEW_STATUSES, true)) {
            throw new ValidationException('Unknown status.');
        }
        hr_exec('UPDATE interviews SET status = ? WHERE interview_id = ? AND application_id = ?', [$status, $interviewId, $appId]);
        if ($status === 'Cancelled' && hr_val("SHOW TABLES LIKE 'visitors'")) {
            // ADM: the applicant is no longer expected at the front desk.
            hr_exec("UPDATE visitors v JOIN interviews i ON i.interview_id = v.source_id SET v.status = 'Cancelled'
                      WHERE v.source = 'Interview' AND v.source_id = ? AND i.application_id = ? AND v.status = 'Expected'", [$interviewId, $appId]);
        }
        return "Interview marked $status.";
    }

    /**
     * Prepare a job offer for $app. $in holds position_id, contract_type_id, salary_amount (number), start_date and
     * expires_at (dates or null) and notes. It waits for an approver who is not $me. Returns the message.
     */
    public function createOffer(array $app, array $me, array $in): string
    {
        $appId = $app['application_id'];
        if (hr_val("SELECT 1 FROM job_offers WHERE application_id = ? AND status IN ('Pending Approval','Approved','Sent','Accepted')", [$appId])) {
            throw new ValidationException('There is already an active offer. Withdraw it first.');
        }
        $start = $in['start_date'];
        $expires = $in['expires_at'];
        $salary = $in['salary_amount'];
        $contractTypeId = $in['contract_type_id'];
        if (!$start || !$expires || $salary <= 0 || $in['position_id'] === '' || $contractTypeId === '') {
            throw new ValidationException('Position, employment type, salary, start date and answer-by date are required.');
        }
        if (!hr_val('SELECT 1 FROM contract_types WHERE contract_type_id = ? AND is_active = 1', [$contractTypeId])) {
            throw new ValidationException('Choose an active employment type.');
        }
        if ($expires < date('Y-m-d')) {
            throw new ValidationException('The answer-by date is in the past.');
        }
        $offerId = hr_uuid();
        hr_tx(function () use ($app, $offerId, $start, $expires, $salary, $me, $in) {
            hr_exec(
                'INSERT INTO job_offers (offer_id, application_id, position_id, contract_type_id, salary_amount, start_date, expires_at, notes, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$offerId, $app['application_id'], $in['position_id'], $in['contract_type_id'], $salary, $start, $expires, $in['notes'] ?: null, $me['user_id']]
            );
            hr1_move_stage($app, 'Offer', 'Offer prepared: ' . hr_money($salary) . ' / month, start ' . hr_date($start));
        });
        hr_notify_permission('recruitment.offer.approve', $app['department_id'], 'job_offers', $offerId, 'Job offer needs approval', 'Offer for ' . $app['first_name'] . ' ' . $app['last_name'] . ' (' . $app['posting_title'] . ').');
        hr_audit('hr1.offer.create', ['offer_id' => $offerId, 'application_id' => $appId]);
        return 'Offer created. A manager or HR admin (not you) must approve it before the applicant sees it.';
    }

    /**
     * Approve (send to the applicant) or reject the offer $offerId of $app waiting for approval, as $me (never
     * the person who prepared it). Returns [flash type, message].
     */
    public function decideOffer(array $app, array $me, string $offerId, bool $approve, string $note): array
    {
        $appId = $app['application_id'];
        $offer = hr_one("SELECT * FROM job_offers WHERE offer_id = ? AND application_id = ? AND status = 'Pending Approval'", [$offerId, $appId]);
        if (!$offer) {
            throw new ValidationException('This offer is not waiting for approval.');
        }
        if ($offer['created_by'] === $me['user_id']) {
            throw new ValidationException('You prepared this offer, so someone else must approve it.');
        }
        if ($approve) {
            hr_exec("UPDATE job_offers SET status = 'Sent', approved_by = ?, approved_at = NOW() WHERE offer_id = ?", [$me['user_id'], $offer['offer_id']]);
            hr1_log_stage($appId, 'Offer', 'Offer', 'Offer approved and sent to the applicant');
            hr_send_link_email(
                $app['email'],
                'You have a job offer from ATIERA',
                'Congratulations! We would like to offer you the ' . $app['posting_title'] . ' position. Review and answer the offer on the careers portal.',
                'View my offer',
                hr_absolute_url('/careers/my-applications.php?id=' . $appId)
            );
            $result = ['success', 'Offer approved and sent to the applicant.'];
        } else {
            hr_exec("UPDATE job_offers SET status = 'Rejected', approved_by = ?, approved_at = NOW() WHERE offer_id = ?", [$me['user_id'], $offer['offer_id']]);
            hr1_log_stage($appId, 'Offer', 'Offer', 'Offer approval rejected: ' . ($note ?: 'no reason given'));
            $result = ['info', 'Offer rejected. The recruiter can prepare a new one.'];
        }
        hr_audit('hr1.offer.' . ($approve ? 'approve' : 'reject'), ['offer_id' => $offer['offer_id']]);
        return $result;
    }

    public function withdrawOffer(string $appId, string $offerId): void
    {
        hr_exec("UPDATE job_offers SET status = 'Withdrawn' WHERE offer_id = ? AND application_id = ? AND status IN ('Pending Approval','Approved','Sent')", [$offerId, $appId]);
        hr1_log_stage($appId, 'Offer', 'Offer', 'Offer withdrawn');
    }

    /** Verify, reject or waive ($decision) document $documentId of application $appId. Returns the new status. */
    public function reviewDocument(string $appId, string $documentId, string $decision, string $remarks): string
    {
        if (!hr_val('SELECT 1 FROM applicant_documents WHERE document_id = ? AND application_id = ?', [$documentId, $appId])) {
            throw new ValidationException('Document not found.');
        }
        return hr1_review_document($documentId, $decision, $remarks);
    }

    public function interviews(string $appId): array
    {
        return hr_all('SELECT * FROM interviews WHERE application_id = ? ORDER BY scheduled_at', [$appId]);
    }

    /** The interview panels of the application: interview_id => [panel members with their scores]. */
    public function panels(string $appId): array
    {
        $panelRows = hr_all("SELECT ip.*, CONCAT(e.first_name, ' ', e.last_name) AS name FROM interview_panel ip JOIN interviews i ON i.interview_id = ip.interview_id
                              JOIN employees e ON e.employee_id = ip.employee_id WHERE i.application_id = ?", [$appId]);
        $panelByInterview = [];
        foreach ($panelRows as $row) {
            $panelByInterview[$row['interview_id']][] = $row;
        }
        return $panelByInterview;
    }

    public function offers(string $appId): array
    {
        return hr_all("SELECT o.*, p.title AS position_title, c.name AS contract_name FROM job_offers o
                       LEFT JOIN positions p ON p.position_id = o.position_id LEFT JOIN contract_types c ON c.contract_type_id = o.contract_type_id
                      WHERE o.application_id = ? ORDER BY o.created_at DESC", [$appId]);
    }

    /** The newest offer still in play (pending, approved, sent or accepted), or null. */
    public static function activeOffer(array $offers): ?array
    {
        foreach ($offers as $offer) {
            if (in_array($offer['status'], self::ACTIVE_OFFER, true)) {
                return $offer;
            }
        }
        return null;
    }

    /** The pre-employment documents: doc_type => row. */
    public function documents(string $appId): array
    {
        return array_column(hr_all('SELECT * FROM applicant_documents WHERE application_id = ?', [$appId]), null, 'doc_type');
    }

    /** True when every required document is verified or waived. */
    public static function documentsDone(array $docs): bool
    {
        return $docs && !array_filter(array_keys(CAREERS_REQUIRED_DOCS), static fn ($t) => !in_array($docs[$t]['status'] ?? 'Pending', ['Verified', 'Waived'], true));
    }

    public function history(string $appId): array
    {
        return hr_all("SELECT h.*, u.username FROM application_stage_history h LEFT JOIN users u ON u.user_id = h.changed_by
                        WHERE h.application_id = ? ORDER BY h.changed_at DESC", [$appId]);
    }

    /** Active employment types. */
    public function contracts(): array
    {
        return hr_all("SELECT contract_type_id, name FROM contract_types WHERE is_active = 1 AND name <> '' ORDER BY name");
    }

    /** "Name · CODE" of the employee the applicant became. */
    public function employeeName(string $employeeId)
    {
        return hr_val("SELECT CONCAT(first_name, ' ', last_name, ' · ', employee_code) FROM employees WHERE employee_id = ?", [$employeeId]);
    }
}
