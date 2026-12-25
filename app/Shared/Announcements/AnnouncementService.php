<?php

namespace App\Shared\Announcements;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Files\UploadStore;
use App\Support\Lookups;
use App\Support\Notifications\Notifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB as Query;
use Illuminate\Support\Str;

/**
 * Announcements and policies with "I have read this" acknowledgment (legacy app/Shared/Announcements/AnnouncementService.php).
 * HR (announcement.manage, all scope) posts to everyone or any department; managers (department scope) post to their
 * own department. Call for() with the signed-in user's department ('' none) and manage scope (null, 'department', 'all').
 */
final class AnnouncementService
{
    private string $myDepartment = '';

    private ?string $manageScope = null;

    public function __construct(private Notifier $notifier, private AuditTrail $audit, private UploadStore $uploads) {}

    public function for(string $myDepartment, ?string $manageScope): self
    {
        $copy = clone $this;
        $copy->myDepartment = $myDepartment;
        $copy->manageScope = $manageScope;

        return $copy;
    }

    /**
     * Can the signed-in user read this announcement?
     *
     * @param array<string, mixed> $a
     */
    public function visible(array $a): bool
    {
        if ($this->manageScope === 'all') {
            return true;
        }
        $forMe = $a['department_id'] === null || $a['department_id'] === $this->myDepartment;

        return $forMe && ($a['status'] === 'Published' || $this->manageScope === 'department');
    }

    /**
     * Can the signed-in user manage (archive, see the report of) this announcement?
     *
     * @param array<string, mixed> $a
     */
    public function manageable(array $a): bool
    {
        return $this->manageScope === 'all'
            || ($this->manageScope === 'department' && $a['department_id'] !== null && $a['department_id'] === $this->myDepartment);
    }

    /**
     * Active employees the announcement is addressed to (null: everyone).
     *
     * @return list<array<string, mixed>>
     */
    public function audience(?string $departmentId): array
    {
        return Db::all(
            "SELECT e.employee_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name
               FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE e.status IN (1, 2)".($departmentId ? ' AND e.department_id = ?' : '').' ORDER BY e.last_name, e.first_name',
            $departmentId ? [$departmentId] : []
        );
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return $id === '' ? null : Db::one('SELECT * FROM announcements WHERE announcement_id = ?', [$id]);
    }

    /**
     * Posts an announcement (managers only to their own department), with an optional PDF, and notifies its
     * audience; returns how many people were notified.
     *
     * @param  array{title: string, body: string, category: string, department_id: string, requires_ack: bool, expires_on: ?string}  $in
     * @param array<string, string|null> $me
     */
    public function post(array $in, ?UploadedFile $upload, array $me): int
    {
        $title = mb_substr(trim($in['title']), 0, 200);
        $body = mb_substr(trim($in['body']), 0, 20000);
        $category = $in['category'];
        if (! Lookups::typeIsActive('announcement_category', $category)) {
            throw new RuleViolation(__('Choose an active announcement type.'));
        }
        // Managers can only post to their own department.
        $department = $this->manageScope === 'all' ? ($in['department_id'] ?: null) : ($this->myDepartment ?: null);
        if ($this->manageScope !== 'all' && ! $department) {
            throw new RuleViolation(__('Your account has no department, so you cannot post department announcements.'));
        }
        if ($title === '' || $body === '') {
            throw new RuleViolation(__('Enter a title and the message.'));
        }
        $attachment = null;
        if ($upload) {
            try {
                $attachment = $this->uploads->store($upload, 'announcements', ['pdf']);
            } catch (RuleViolation $error) {
                throw new RuleViolation(__('Attachment: :value1', ['value1' => $error->getMessage()]));
            }
        }
        $id = (string) Str::uuid();
        Query::table('announcements')->insert([
            'announcement_id' => $id, 'title' => $title, 'body' => $body, 'category' => $category, 'department_id' => $department,
            'requires_ack' => $in['requires_ack'] ? 1 : 0, 'attachment_path' => $attachment, 'expires_on' => $in['expires_on'],
            'posted_by' => $me['user_id'], 'posted_by_name' => $me['name'], 'published_at' => now()->format('Y-m-d H:i:s'),
        ]);
        $sent = 0;
        $message = $in['requires_ack'] ? 'Please read it and click "I have read this".' : mb_strimwidth((string) preg_replace('/\s+/', ' ', $body), 0, 160, '…');
        foreach ($this->audience($department) as $person) {
            if ($person['user_id'] && $person['user_id'] !== $me['user_id']) {
                $this->notifier->user('employee', $person['user_id'], $department, 'announcements', $id, $category.': '.$title, $message);
                $sent++;
            }
        }
        $this->audit->log('hr2.announcement.post', ['announcement_id' => $id, 'department_id' => $department, 'notified' => $sent]);

        return $sent;
    }

    /** Records "I have read this"; false when the announcement is not addressed to the user. */
    public function acknowledge(string $id, ?string $employeeId): bool
    {
        $a = $this->find($id);
        if (! $a || $a['status'] !== 'Published' || ! ($a['department_id'] === null || $a['department_id'] === $this->myDepartment) || empty($employeeId)) {
            return false;
        }
        Query::table('announcement_acknowledgments')->insertOrIgnore([
            'announcement_id' => $a['announcement_id'], 'employee_id' => $employeeId, 'acknowledged_at' => now()->format('Y-m-d H:i:s'),
        ]);

        return true;
    }

    /** @param array<string, mixed> $a */
    public function archive(array $a): void
    {
        Db::exec("UPDATE announcements SET status = 'Archived' WHERE announcement_id = ?", [$a['announcement_id']]);
    }

    /**
     * employee id => when they acknowledged.
     *
     * @param array<string, mixed> $a
     * @return array<mixed>
     */
    public function acknowledgments(array $a): array
    {
        return array_column(Db::all('SELECT employee_id, acknowledged_at FROM announcement_acknowledgments WHERE announcement_id = ?', [$a['announcement_id']]), 'acknowledged_at', 'employee_id');
    }

    /**
     * Published, unexpired announcements addressed to the user; unread ones needing acknowledgment first.
     *
     * @return list<array<string, mixed>>
     */
    public function feed(?string $employeeId, string $today): array
    {
        return Db::all(
            "SELECT a.*, d.name AS department_name, k.acknowledged_at
               FROM announcements a LEFT JOIN departments d ON d.department_id = a.department_id
               LEFT JOIN announcement_acknowledgments k ON k.announcement_id = a.announcement_id AND k.employee_id = ?
              WHERE a.status = 'Published' AND (a.expires_on IS NULL OR a.expires_on >= ?) AND (a.department_id IS NULL OR a.department_id = ?)
              ORDER BY CASE WHEN a.requires_ack = 1 AND k.acknowledged_at IS NULL THEN 1 ELSE 0 END DESC, a.published_at DESC",
            [$employeeId ?? '', $today, $this->myDepartment]
        );
    }

    /**
     * The announcements the user manages, with acknowledgment and audience counts.
     *
     * @return list<array<string, mixed>>
     */
    public function managed(): array
    {
        if (! $this->manageScope) {
            return [];
        }

        return Db::all(
            'SELECT a.*, d.name AS department_name,
                    (SELECT COUNT(*) FROM announcement_acknowledgments k WHERE k.announcement_id = a.announcement_id) AS acks,
                    (SELECT COUNT(*) FROM employees e WHERE e.status IN (1, 2) AND (a.department_id IS NULL OR e.department_id = a.department_id)) AS audience
               FROM announcements a LEFT JOIN departments d ON d.department_id = a.department_id
              WHERE '.($this->manageScope === 'all' ? '1 = 1' : 'a.department_id = ?').' ORDER BY a.published_at DESC',
            $this->manageScope === 'all' ? [] : [$this->myDepartment]
        );
    }

    /**
     * Departments HR can post to ([] for department managers).
     *
     * @return list<array<string, mixed>>
     */
    public function departments(): array
    {
        return $this->manageScope === 'all' ? Db::all('SELECT department_id, name FROM departments ORDER BY name') : [];
    }
}
