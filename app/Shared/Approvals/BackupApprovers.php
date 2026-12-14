<?php

namespace App\Shared\Approvals;

use App\Exceptions\RuleViolation;
use App\Shared\Dashboard\DashboardOverview;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB as LaravelDB;

/**
 * Backup approvers (legacy app/Shared/Approvals/ApprovalService.php and the backup part of approvals.php): who decides
 * an approver's requests while they are away (between two dates, or while they are on approved leave). Access merges
 * the approver's permissions into the backup's while it is active.
 */
final class BackupApprovers
{
    private const RANK = ['own' => 1, 'department' => 2, 'all' => 3];

    public function __construct(private AuditTrail $audit, private Notifier $notifier) {}

    /** @return array<string, string> approvals_permissions_of(): approval permissions a user holds and their widest scope (not own) */
    public function permissionsOf(string $userId): array
    {
        $out = [];
        foreach (Db::all('SELECT p.name, rp.scope FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id
                            JOIN permissions p ON p.permission_id = rp.permission_id WHERE ur.user_id = ?', [$userId]) as $row) {
            if (in_array($row['name'], DashboardOverview::APPROVAL_PERMISSIONS, true) && $row['scope'] !== 'own' && isset(self::RANK[$row['scope']])
                && (! isset($out[$row['name']]) || self::RANK[$row['scope']] > self::RANK[$out[$row['name']]])) {
                $out[$row['name']] = $row['scope'];
            }
        }

        return $out;
    }

    /**
     * approvals_backup_choices(): active staff in the approver's department, or people who already approve one of the same
     * kinds of request company-wide.
     *
     * @return list<array<string, mixed>>
     */
    public function choices(string $approverUserId): array
    {
        $department = (string) (Db::val('SELECT department_id FROM employees WHERE user_id = ?', [$approverUserId]) ?? '');
        $permissions = array_keys($this->permissionsOf($approverUserId)) ?: ['-'];
        $marks = implode(', ', array_fill(0, count($permissions), '?'));

        return Db::all("SELECT DISTINCT u.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name,
                               CASE WHEN e.department_id = ? THEN 1 ELSE 0 END AS same_department
                          FROM users u JOIN employees e ON e.user_id = u.user_id LEFT JOIN departments d ON d.department_id = e.department_id
                         WHERE u.is_active = 1 AND e.status IN (1, 2) AND u.user_id <> ?
                           AND (e.department_id = ? OR u.user_id IN (
                                 SELECT ur.user_id FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.permission_id = rp.permission_id
                                  WHERE rp.scope = 'all' AND p.name IN ($marks)))
                         ORDER BY same_department DESC, name", [$department, $approverUserId, $department, ...$permissions]);
    }

    /** @return array<string, string> names $backup as $approver's backup (dates both or neither); user id => name */
    public function set(string $approver, string $backup, ?string $from, ?string $to, string $byUserId): array
    {
        $error = match (true) {
            $approver === $backup => 'Choose someone else as your backup.',
            ! in_array($backup, array_column($this->choices($approver), 'user_id'), true) => 'The backup must be active staff in the same department, or someone who already approves the same kind of requests company-wide.',
            (bool) $from xor (bool) $to => 'Give both dates, or leave both empty (the backup then covers only while you are on approved leave).',
            $from && $to < $from => 'The end date is before the start date.',
            default => null,
        };
        if ($error) {
            throw new RuleViolation($error);
        }
        $before = Db::one('SELECT backup_user_id, starts_on, ends_on FROM approval_delegations WHERE approver_user_id = ?', [$approver]);
        LaravelDB::table('approval_delegations')->updateOrInsert(['approver_user_id' => $approver], ['backup_user_id' => $backup, 'starts_on' => $from, 'ends_on' => $to, 'set_by' => $byUserId]);
        $this->audit->log('approvals.backup.set', ['approver_user_id' => $approver, 'backup_user_id' => $backup, 'starts_on' => $from, 'ends_on' => $to],
            ['target_user_id' => $approver, 'before' => $before ?? [], 'after' => ['backup_user_id' => $backup, 'starts_on' => $from, 'ends_on' => $to]]);
        $names = array_column(Db::all("SELECT u.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name FROM users u JOIN employees e ON e.user_id = u.user_id WHERE u.user_id IN (?, ?)",
            [$approver, $backup]), 'name', 'user_id');
        $this->notifier->user('employee', $backup, null, 'approval_delegations', $approver, 'You are a backup approver',
            ($names[$approver] ?? 'An approver').' named you as backup approver'.($from ? ' from '.Format::date($from).' to '.Format::date($to) : ' while they are on approved leave')
            .'. Their approvals appear in My approvals then.', true, false);
        if ($approver !== $byUserId) {
            $this->notifier->user('employee', $approver, null, 'approval_delegations', $approver, 'Backup approver changed', 'HR set '.($names[$backup] ?? 'a colleague').' as your backup approver.', true, false);
        }

        return $names;
    }

    public function remove(string $approver): bool
    {
        if (! Db::exec('DELETE FROM approval_delegations WHERE approver_user_id = ?', [$approver])) {
            return false;
        }
        $this->audit->log('approvals.backup.remove', ['approver_user_id' => $approver], ['target_user_id' => $approver]);

        return true;
    }

    /** @return array<string, mixed>|null the user's own backup approver, with the backup's name */
    public function backupOf(string $userId): ?array
    {
        return Db::one("SELECT d.*, CONCAT(e.first_name, ' ', e.last_name) AS backup_name FROM approval_delegations d JOIN employees e ON e.user_id = d.backup_user_id WHERE d.approver_user_id = ?", [$userId]);
    }

    /** @return list<string> names of the approvers the user is backup for */
    public function coveredBy(string $userId): array
    {
        return array_column(Db::all("SELECT CONCAT(e.first_name, ' ', e.last_name) AS name FROM approval_delegations d JOIN employees e ON e.user_id = d.approver_user_id WHERE d.backup_user_id = ?", [$userId]), 'name');
    }

    /** @return list<array<string, mixed>> approvals_delegations(): every backup, for HR, with whether it covers today */
    public function all(): array
    {
        $today = date('Y-m-d');

        return array_map(static fn (array $d): array => $d + ['active' => $d['on_leave_until'] || ($d['starts_on'] && $d['starts_on'] <= $today && $d['ends_on'] >= $today)],
            Db::all("SELECT d.*, CONCAT(ea.first_name, ' ', ea.last_name) AS approver_name, da.name AS approver_department, CONCAT(eb.first_name, ' ', eb.last_name) AS backup_name,
                            (SELECT MAX(lr.end_date) FROM leave_requests lr WHERE lr.employee_id = ea.employee_id AND lr.status = 'Approved' AND ? BETWEEN lr.start_date AND lr.end_date) AS on_leave_until
                       FROM approval_delegations d
                       JOIN employees ea ON ea.user_id = d.approver_user_id LEFT JOIN departments da ON da.department_id = ea.department_id
                       JOIN employees eb ON eb.user_id = d.backup_user_id
                      ORDER BY approver_name", [$today]));
    }

    /** @return list<array<string, mixed>> approvals_approvers(): users who approve anything at department or company scope */
    public function approvers(): array
    {
        $marks = implode(', ', array_fill(0, count(DashboardOverview::APPROVAL_PERMISSIONS), '?'));

        return Db::all("SELECT DISTINCT u.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name
                          FROM users u JOIN employees e ON e.user_id = u.user_id LEFT JOIN departments d ON d.department_id = e.department_id
                          JOIN user_roles ur ON ur.user_id = u.user_id JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.permission_id = rp.permission_id
                         WHERE u.is_active = 1 AND rp.scope IN ('department', 'all') AND p.name IN ($marks) ORDER BY name", DashboardOverview::APPROVAL_PERMISSIONS);
    }

    /** @return list<array<string, mixed>> every active staff member, for HR's backup list */
    public function activeStaff(): array
    {
        return Db::all("SELECT u.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name FROM users u JOIN employees e ON e.user_id = u.user_id
                         WHERE u.is_active = 1 AND e.status IN (1, 2) ORDER BY name");
    }
}
