<?php

namespace Atiera\Shared\Announcements;

use RuntimeException;

/**
 * Announcements and policies with "I have read this" acknowledgment. HR (announcement.manage, all scope)
 * posts to everyone or any department; managers (department scope) post to their own department.
 * $myDepartment is the signed-in user's department ('' none); $manageScope is null, 'department' or 'all'.
 */
final class AnnouncementService
{
    public function __construct(private string $myDepartment, private ?string $manageScope)
    {
    }

    /** Can the signed-in user read this announcement? */
    public function visible(array $a): bool
    {
        if ($this->manageScope === 'all') {
            return true;
        }
        $forMe = $a['department_id'] === null || $a['department_id'] === $this->myDepartment;
        return $forMe && ($a['status'] === 'Published' || $this->manageScope === 'department');
    }

    /** Can the signed-in user manage (archive, see the report of) this announcement? */
    public function manageable(array $a): bool
    {
        return $this->manageScope === 'all' || ($this->manageScope === 'department' && $a['department_id'] !== null && $a['department_id'] === $this->myDepartment);
    }

    /** Active employees the announcement is addressed to (null: everyone). */
    public function audience(?string $departmentId): array
    {
        return hr_all(
            "SELECT e.employee_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name
                         FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
                        WHERE e.status IN (1, 2)" . ($departmentId ? ' AND e.department_id = ?' : '') . ' ORDER BY e.last_name, e.first_name',
            $departmentId ? [$departmentId] : []
        );
    }

    public function find(string $id): ?array
    {
        return hr_one('SELECT * FROM announcements WHERE announcement_id = ?', [$id]);
    }

    /**
     * Posts an announcement (managers only to their own department), with an optional PDF, and notifies its
     * audience; returns how many people were notified.
     */
    public function post(array $in, ?array $upload, array $me): int
    {
        $title = mb_substr($in['title'], 0, 200);
        $body = mb_substr(trim($in['body']), 0, 20000);
        $category = $in['category'];
        if (!hr_configurable_type_is_active('announcement_category', $category)) {
            throw new RuntimeException('Choose an active announcement type.');
        }
        // Managers can only post to their own department.
        $department = $this->manageScope === 'all' ? ($in['department_id'] ?: null) : ($this->myDepartment ?: null);
        if ($this->manageScope !== 'all' && !$department) {
            throw new RuntimeException('Your account has no department, so you cannot post department announcements.');
        }
        if ($title === '' || $body === '') {
            throw new RuntimeException('Enter a title and the message.');
        }
        $attachment = null;
        if (!empty($upload['name'])) {
            try {
                $attachment = hr_store_upload($upload, 'announcements', ['pdf']);
            } catch (RuntimeException $error) {
                throw new RuntimeException('Attachment: ' . $error->getMessage());
            }
        }
        $requiresAck = $in['requires_ack'] === '1';
        $id = hr_uuid();
        hr_exec(
            'INSERT INTO announcements (announcement_id, title, body, category, department_id, requires_ack, attachment_path, expires_on, posted_by, posted_by_name)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $title, $body, $category, $department, $requiresAck ? 1 : 0, $attachment, $in['expires_on'], $me['user_id'], $me['name']]
        );
        $sent = 0;
        foreach ($this->audience($department) as $person) {
            if ($person['user_id'] && $person['user_id'] !== $me['user_id']) {
                hr_notify(
                    'employee',
                    $person['user_id'],
                    $department,
                    'announcements',
                    $id,
                    $category . ': ' . $title,
                    $requiresAck ? 'Please read it and click "I have read this".' : mb_strimwidth(preg_replace('/\s+/', ' ', $body), 0, 160, '…')
                );
                $sent++;
            }
        }
        hr_audit('hr2.announcement.post', ['announcement_id' => $id, 'department_id' => $department, 'notified' => $sent]);
        return $sent;
    }

    /** Records "I have read this"; false when the announcement is not addressed to the user. */
    public function acknowledge(string $id, ?string $employeeId): bool
    {
        $a = $this->find($id);
        if (!$a || $a['status'] !== 'Published' || !($a['department_id'] === null || $a['department_id'] === $this->myDepartment) || empty($employeeId)) {
            return false;
        }
        hr_exec('INSERT IGNORE INTO announcement_acknowledgments (announcement_id, employee_id) VALUES (?, ?)', [$a['announcement_id'], $employeeId]);
        return true;
    }

    public function archive(array $a): void
    {
        hr_exec("UPDATE announcements SET status = 'Archived' WHERE announcement_id = ?", [$a['announcement_id']]);
    }

    /** employee id => when they acknowledged. */
    public function acknowledgments(array $a): array
    {
        return array_column(hr_all('SELECT employee_id, acknowledged_at FROM announcement_acknowledgments WHERE announcement_id = ?', [$a['announcement_id']]), 'acknowledged_at', 'employee_id');
    }

    /** Published, unexpired announcements addressed to the user; unread ones needing acknowledgment first. */
    public function feed(?string $employeeId, string $today): array
    {
        return hr_all(
            "SELECT a.*, d.name AS department_name, k.acknowledged_at
                      FROM announcements a LEFT JOIN departments d ON d.department_id = a.department_id
                      LEFT JOIN announcement_acknowledgments k ON k.announcement_id = a.announcement_id AND k.employee_id = ?
                     WHERE a.status = 'Published' AND (a.expires_on IS NULL OR a.expires_on >= ?) AND (a.department_id IS NULL OR a.department_id = ?)
                     ORDER BY (a.requires_ack = 1 AND k.acknowledged_at IS NULL) DESC, a.published_at DESC",
            [$employeeId ?? '', $today, $this->myDepartment]
        );
    }

    /** The announcements the user manages, with acknowledgment and audience counts. */
    public function managed(): array
    {
        if (!$this->manageScope) {
            return [];
        }
        return hr_all(
            "SELECT a.*, d.name AS department_name,
                                  (SELECT COUNT(*) FROM announcement_acknowledgments k WHERE k.announcement_id = a.announcement_id) AS acks,
                                  (SELECT COUNT(*) FROM employees e WHERE e.status IN (1, 2) AND (a.department_id IS NULL OR e.department_id = a.department_id)) AS audience
                             FROM announcements a LEFT JOIN departments d ON d.department_id = a.department_id
                            WHERE " . ($this->manageScope === 'all' ? '1 = 1' : 'a.department_id = ?') . ' ORDER BY a.published_at DESC',
            $this->manageScope === 'all' ? [] : [$this->myDepartment]
        );
    }

    /** department id => name, for HR posting to a department. */
    public function departments(): array
    {
        return $this->manageScope === 'all' ? array_column(hr_all('SELECT department_id, name FROM departments ORDER BY name'), 'name', 'department_id') : [];
    }
}
