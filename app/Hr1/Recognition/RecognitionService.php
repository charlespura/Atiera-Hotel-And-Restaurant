<?php

namespace Atiera\Hr1\Recognition;

use Atiera\Exceptions\ValidationException;

/**
 * HR1 Recognition wall: co-workers thank each other with a badge and a short message; moderators can hide a post.
 */
final class RecognitionService
{
    /** $me recognizes employee $to with $badge and $message (trimmed to 500 characters); the recipient is told. */
    public function post(array $me, string $to, string $badge, string $message): void
    {
        $message = trim(mb_substr($message, 0, 500));
        $recipient = hr_employee($to);
        if (!$recipient || $recipient['status'] > 2) {
            throw new ValidationException('Choose a co-worker to recognize.');
        }
        if ($to === $me['employee_id']) {
            throw new ValidationException('Recognize a co-worker, not yourself.');
        }
        if (!hr_configurable_type_is_active('recognition_badge', $badge) || strlen($message) < 10) {
            throw new ValidationException('Choose a badge and write at least a short message (10+ characters).');
        }
        $id = hr_uuid();
        hr_exec(
            'INSERT INTO recognitions (recognition_id, from_employee_id, to_employee_id, badge, message) VALUES (?, ?, ?, ?, ?)',
            [$id, $me['employee_id'], $to, $badge, $message]
        );
        if ($recipient['user_id']) {
            hr_notify('employee', $recipient['user_id'], null, 'recognitions', $id, 'You were recognized: ' . $badge, $me['name'] . ': ' . $message);
        }
    }

    public function setHidden(string $id, bool $hidden): void
    {
        hr_exec('UPDATE recognitions SET is_hidden = ? WHERE recognition_id = ?', [$hidden ? 1 : 0, $id]);
    }

    /** The newest 100 posts (hidden ones too for moderators). */
    public function posts(bool $withHidden): array
    {
        return hr_all(
            "SELECT r.*, CONCAT(f.first_name, ' ', f.last_name) AS from_name, CONCAT(t.first_name, ' ', t.last_name) AS to_name, d.name AS to_department
               FROM recognitions r JOIN employees f ON f.employee_id = r.from_employee_id JOIN employees t ON t.employee_id = r.to_employee_id
               LEFT JOIN departments d ON d.department_id = t.department_id
              WHERE r.is_hidden = 0 OR ? = 1 ORDER BY r.created_at DESC LIMIT 100",
            [$withHidden ? 1 : 0]
        );
    }

    /** The five most recognized people of the last 90 days. */
    public function leaders(): array
    {
        return hr_all(
            "SELECT CONCAT(t.first_name, ' ', t.last_name) AS name, COUNT(*) AS n FROM recognitions r JOIN employees t ON t.employee_id = r.to_employee_id
              WHERE r.is_hidden = 0 AND r.created_at >= DATE_SUB(CURDATE(), INTERVAL 90 DAY) GROUP BY r.to_employee_id ORDER BY n DESC LIMIT 5"
        );
    }
}
