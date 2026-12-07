<?php

namespace Atiera\Hr1\Recruitment;

use Atiera\Exceptions\ValidationException;

/**
 * HR1 Job postings: a posting is written for an approved manpower request and shows on the careers page once
 * published. Screening questions are typed one per line as "Question | yes/no | knock-out answer".
 */
final class PostingService
{
    /** What each status change needs the posting to be in now. */
    public const TRANSITIONS = ['publish' => ['Draft', 'Closed'], 'close' => ['Published'], 'draft' => ['Published', 'Closed']];
    public const TRANSITION_STATUS = ['publish' => 'Published', 'close' => 'Closed', 'draft' => 'Draft'];

    /** "Question | yes/no | Yes" per line  →  [{"q","type","knockout"}] (at most 10). */
    public static function parseQuestions(string $text): array
    {
        $questions = [];
        foreach (preg_split('/\R/', $text) as $line) {
            $parts = array_map('trim', explode('|', $line));
            if ($parts[0] === '') {
                continue;
            }
            $type = (isset($parts[1]) && stripos($parts[1], 'yes') !== false) ? 'yesno' : 'text';
            $knockout = $type === 'yesno' && isset($parts[2]) && in_array(ucfirst(strtolower($parts[2])), ['Yes', 'No'], true) ? ucfirst(strtolower($parts[2])) : null;
            $questions[] = ['q' => mb_substr($parts[0], 0, 300), 'type' => $type, 'knockout' => $knockout];
        }
        return array_slice($questions, 0, 10);
    }

    /** The saved questions back as the form's text, one per line. */
    public static function questionsText(?string $json): string
    {
        $lines = [];
        foreach (json_decode((string) $json, true) ?: [] as $q) {
            $lines[] = $q['q'] . ($q['type'] === 'yesno' ? ' | yes/no' . ($q['knockout'] ? ' | ' . $q['knockout'] : '') : '');
        }
        return implode("\n", $lines);
    }

    /**
     * Save posting $postingId (a new one when empty or unknown; $publish publishes it at once) for the approved
     * request in $in['requisition_id']. $in holds title, description, qualifications, screening_questions, location,
     * show_salary (bool), opens_at and closes_at (dates or null). Returns [posting id, success message]; throws
     * ValidationException when refused.
     */
    public function save(array $me, string $postingId, array $in, bool $publish): array
    {
        $requisition = hr_one("SELECT r.*, p.title FROM job_requisitions r JOIN positions p ON p.position_id = r.position_id WHERE r.requisition_id = ? AND r.status = 'Approved'", [$in['requisition_id']]);
        $opens = $in['opens_at'] ?? date('Y-m-d');
        $closes = $in['closes_at'];
        if (!$requisition) {
            throw new ValidationException('Choose an approved manpower request.');
        }
        if ($in['title'] === '' || $in['description'] === '' || $in['qualifications'] === '') {
            throw new ValidationException('Title, description and qualifications are required.');
        }
        if ($closes && $closes < $opens) {
            throw new ValidationException('The closing date is before the opening date.');
        }
        $values = [$in['title'], $in['description'], $in['qualifications'],
            json_encode(self::parseQuestions($in['screening_questions']), JSON_UNESCAPED_UNICODE),
            $in['location'] ?: null, $in['show_salary'] ? 1 : 0, $opens, $closes];
        if ($postingId !== '' && hr_val('SELECT 1 FROM job_postings WHERE posting_id = ?', [$postingId])) {
            hr_exec(
                'UPDATE job_postings SET title = ?, description = ?, qualifications = ?, screening_questions = ?, location = ?, show_salary = ?, opens_at = ?, closes_at = ? WHERE posting_id = ?',
                [...$values, $postingId]
            );
            $message = 'Job posting updated.';
        } else {
            $postingId = hr_uuid();
            $status = $publish ? 'Published' : 'Draft';
            hr_exec(
                'INSERT INTO job_postings (posting_id, requisition_id, title, description, qualifications, screening_questions, location, show_salary, opens_at, closes_at, status, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$postingId, $requisition['requisition_id'], ...$values, $status, $me['user_id']]
            );
            $message = $status === 'Published' ? 'Job posted. It is now on the careers page.' : 'Draft saved. Publish it when ready.';
        }
        hr_audit('hr1.posting.save', ['posting_id' => $postingId]);
        return [$postingId, $message];
    }

    /** Publish, close or move back to draft ($action). Returns the new status, or null when the posting cannot. */
    public function transition(string $postingId, string $action): ?string
    {
        $posting = $this->find($postingId);
        if (!$posting || !in_array($posting['status'], self::TRANSITIONS[$action], true)) {
            return null;
        }
        $status = self::TRANSITION_STATUS[$action];
        hr_exec('UPDATE job_postings SET status = ? WHERE posting_id = ?', [$status, $postingId]);
        hr_audit('hr1.posting.' . $action, ['posting_id' => $postingId]);
        return $status;
    }

    public function find(string $postingId): ?array
    {
        return hr_one('SELECT * FROM job_postings WHERE posting_id = ?', [$postingId]);
    }

    /** Approved manpower requests, newest approval first, with how many postings each has. */
    public function approvedRequests(): array
    {
        return hr_all(
            "SELECT r.requisition_id, r.slots, r.salary_min, r.salary_max, p.title, d.name AS department_name,
                    (SELECT COUNT(*) FROM job_postings jp WHERE jp.requisition_id = r.requisition_id) AS posting_count
               FROM job_requisitions r JOIN positions p ON p.position_id = r.position_id LEFT JOIN departments d ON d.department_id = r.department_id
              WHERE r.status = 'Approved' ORDER BY r.approved_at DESC"
        );
    }

    /** Every posting with its department, applicants and hires, published first. */
    public function all(): array
    {
        return hr_all(
            "SELECT jp.*, d.name AS department_name, r.slots,
                    (SELECT COUNT(*) FROM applications a WHERE a.posting_id = jp.posting_id) AS applicants,
                    (SELECT COUNT(*) FROM applications a WHERE a.posting_id = jp.posting_id AND a.stage = 'Hired') AS hired
               FROM job_postings jp JOIN job_requisitions r ON r.requisition_id = jp.requisition_id
               LEFT JOIN departments d ON d.department_id = r.department_id
              ORDER BY FIELD(jp.status, 'Published', 'Draft', 'Closed', 'Filled'), jp.created_at DESC"
        );
    }
}
