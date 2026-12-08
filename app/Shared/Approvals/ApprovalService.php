<?php

namespace Atiera\Shared\Approvals;

use RuntimeException;

/**
 * Backup approvers: who decides an approver's requests while they are away (between two dates, or while
 * they are on approved leave). What waits for a decision comes from app/Shared/Approvals/approvals.php.
 */
final class ApprovalService
{
    /**
     * Names $backup as $approver's backup (dates both given or both empty) and tells them; returns
     * user id => name for the approver and the backup.
     */
    public function setBackup(string $approver, string $backup, ?string $from, ?string $to, array $me): array
    {
        $error = approvals_backup_error($approver, $backup);
        if (!$error && ($from xor $to)) {
            $error = 'Give both dates, or leave both empty (the backup then covers only while you are on approved leave).';
        } elseif (!$error && $from && $to < $from) {
            $error = 'The end date is before the start date.';
        }
        if ($error) {
            throw new RuntimeException($error);
        }
        $before = hr_one('SELECT backup_user_id, starts_on, ends_on FROM approval_delegations WHERE approver_user_id = ?', [$approver]);
        hr_exec(
            'INSERT INTO approval_delegations (approver_user_id, backup_user_id, starts_on, ends_on, set_by) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE backup_user_id = VALUES(backup_user_id), starts_on = VALUES(starts_on), ends_on = VALUES(ends_on), set_by = VALUES(set_by)',
            [$approver, $backup, $from, $to, $me['user_id']]
        );
        hr_audit(
            'approvals.backup.set',
            ['approver_user_id' => $approver, 'backup_user_id' => $backup, 'starts_on' => $from, 'ends_on' => $to],
            $approver,
            ['before' => $before ?? [], 'after' => ['backup_user_id' => $backup, 'starts_on' => $from, 'ends_on' => $to]]
        );
        $names = array_column(hr_all("SELECT u.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name FROM users u JOIN employees e ON e.user_id = u.user_id WHERE u.user_id IN (?, ?)", [$approver, $backup]), 'name', 'user_id');
        hr_notify(
            'employee',
            $backup,
            null,
            'approval_delegations',
            $approver,
            'You are a backup approver',
            ($names[$approver] ?? 'An approver') . ' named you as backup approver' . ($from ? ' from ' . hr_date($from) . ' to ' . hr_date($to) : ' while they are on approved leave')
            . '. Their approvals appear in My approvals then.',
            true,
            false
        );
        if ($approver !== $me['user_id']) {
            hr_notify('employee', $approver, null, 'approval_delegations', $approver, 'Backup approver changed', 'HR set ' . ($names[$backup] ?? 'a colleague') . ' as your backup approver.', true, false);
        }
        return $names;
    }

    /** Removes the approver's backup; false when there was none. */
    public function removeBackup(string $approver): bool
    {
        if (!hr_exec('DELETE FROM approval_delegations WHERE approver_user_id = ?', [$approver])) {
            return false;
        }
        hr_audit('approvals.backup.remove', ['approver_user_id' => $approver], $approver);
        return true;
    }

    /** The user's own backup approver, with the backup's name. */
    public function backupOf(string $userId): ?array
    {
        return hr_one("SELECT d.*, CONCAT(e.first_name, ' ', e.last_name) AS backup_name FROM approval_delegations d JOIN employees e ON e.user_id = d.backup_user_id WHERE d.approver_user_id = ?", [$userId]);
    }

    /** The approvers the user is backup for. */
    public function coveredBy(string $userId): array
    {
        return hr_all("SELECT CONCAT(e.first_name, ' ', e.last_name) AS name FROM approval_delegations d JOIN employees e ON e.user_id = d.approver_user_id WHERE d.backup_user_id = ?", [$userId]);
    }
}
