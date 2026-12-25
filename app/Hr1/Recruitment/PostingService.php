<?php

namespace App\Hr1\Recruitment;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Illuminate\Support\Str;

/** HR1 job postings: postings may only be created for approved manpower requests. */
final class PostingService
{
    public const TRANSITIONS = ['publish' => ['Draft', 'Closed'], 'close' => ['Published']];

    public const TRANSITION_STATUS = ['publish' => 'Published', 'close' => 'Closed'];

    public function __construct(private AuditTrail $audit) {}

    /** @return list<array{q: string, type: string, knockout: ?string}> */
    public static function parseQuestions(string $text): array
    {
        $questions = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $parts = array_map('trim', explode('|', $line));
            if ($parts[0] === '') {
                continue;
            }
            $type = isset($parts[1]) && stripos($parts[1], 'yes') !== false ? 'yesno' : 'text';
            $knockout = $type === 'yesno' && isset($parts[2])
                && in_array(ucfirst(strtolower($parts[2])), ['Yes', 'No'], true)
                    ? ucfirst(strtolower($parts[2])) : null;
            $questions[] = ['q' => mb_substr($parts[0], 0, 300), 'type' => $type, 'knockout' => $knockout];
        }

        return array_slice($questions, 0, 10);
    }

    public static function questionsText(?string $json): string
    {
        $lines = [];
        foreach (json_decode((string) $json, true) ?: [] as $question) {
            $lines[] = $question['q'].($question['type'] === 'yesno'
                ? ' | yes/no'.(! empty($question['knockout']) ? ' | '.$question['knockout'] : '')
                : '');
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, string> $me
     * @param array<mixed> $input
     * @return array{posting_id: string, message: string}
     */
    public function save(array $me, string $postingId, array $input, bool $publish): array
    {
        $requisition = Db::one(
            "SELECT r.*, p.title AS position_title FROM job_requisitions r JOIN positions p ON p.position_id = r.position_id WHERE r.requisition_id = ? AND r.status = 'Approved'",
            [$input['requisition_id']],
        );
        $opens = $input['opens_at'] ?: now()->toDateString();
        $closes = $input['closes_at'] ?: null;
        if ($requisition === null) {
            throw new RuleViolation(__('Choose an approved manpower request.'));
        }
        if ($input['title'] === '' || $input['description'] === '' || $input['qualifications'] === '') {
            throw new RuleViolation(__('Title, description and qualifications are required.'));
        }
        if ($closes !== null && $closes < $opens) {
            throw new RuleViolation(__('The closing date is before the opening date.'));
        }

        $values = [
            $input['title'], $input['description'], $input['qualifications'],
            json_encode(self::parseQuestions($input['screening_questions']), JSON_UNESCAPED_UNICODE),
            $input['location'] !== '' ? $input['location'] : null, $input['show_salary'] ? 1 : 0, $opens, $closes,
        ];
        if ($postingId !== '' && Db::val('SELECT 1 FROM job_postings WHERE posting_id = ?', [$postingId])) {
            Db::exec(
                'UPDATE job_postings SET title = ?, description = ?, qualifications = ?, screening_questions = ?, location = ?, show_salary = ?, opens_at = ?, closes_at = ? WHERE posting_id = ?',
                [...$values, $postingId],
            );
            $message = 'Job posting updated.';
        } else {
            $postingId = (string) Str::uuid();
            $status = $publish ? 'Published' : 'Draft';
            Db::exec(
                'INSERT INTO job_postings (posting_id, requisition_id, title, description, qualifications, screening_questions, location, show_salary, opens_at, closes_at, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$postingId, $requisition['requisition_id'], ...$values, $status, $me['user_id']],
            );
            $message = $status === 'Published' ? 'Job posted. It is now on the careers page.' : 'Draft saved. Publish it when ready.';
        }

        $this->audit->log('hr1.posting.save', ['posting_id' => $postingId]);

        return ['posting_id' => $postingId, 'message' => $message];
    }

    public function transition(string $postingId, string $action): ?string
    {
        $posting = $this->find($postingId);
        if ($posting === null || ! isset(self::TRANSITIONS[$action])
            || ! in_array($posting['status'], self::TRANSITIONS[$action], true)) {
            return null;
        }
        $status = self::TRANSITION_STATUS[$action];
        Db::exec('UPDATE job_postings SET status = ? WHERE posting_id = ?', [$status, $postingId]);
        $this->audit->log('hr1.posting.'.$action, ['posting_id' => $postingId]);

        return $status;
    }

    /** @return array<string, mixed>|null */
    public function find(string $postingId): ?array
    {
        return Db::one('SELECT * FROM job_postings WHERE posting_id = ?', [$postingId]);
    }

    /** @return list<array<string, mixed>> */
    public function approvedRequests(): array
    {
        return Db::all(
            "SELECT r.requisition_id, r.slots, r.salary_min, r.salary_max, p.title, d.name AS department_name,
                    (SELECT COUNT(*) FROM job_postings jp WHERE jp.requisition_id = r.requisition_id) AS posting_count
               FROM job_requisitions r JOIN positions p ON p.position_id = r.position_id
               LEFT JOIN departments d ON d.department_id = r.department_id
              WHERE r.status = 'Approved' ORDER BY r.approved_at DESC",
        );
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return Db::all(
            "SELECT jp.*, d.name AS department_name, r.slots,
                    (SELECT COUNT(*) FROM applications a WHERE a.posting_id = jp.posting_id) AS applicants,
                    (SELECT COUNT(*) FROM applications a WHERE a.posting_id = jp.posting_id AND a.stage = 'Hired') AS hired
               FROM job_postings jp JOIN job_requisitions r ON r.requisition_id = jp.requisition_id
               LEFT JOIN departments d ON d.department_id = r.department_id
              ORDER BY CASE jp.status WHEN 'Published' THEN 1 WHEN 'Draft' THEN 2 WHEN 'Closed' THEN 3 WHEN 'Filled' THEN 4 ELSE 5 END, jp.created_at DESC",
        );
    }
}
