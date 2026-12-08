<?php

/**
 * My approvals: everything waiting for my decision, from every department (app/Shared/Approvals/approvals.php).
 * Each item opens the page where it is decided. Also: my backup approver, and (HR3 Admin) everyone's backups.
 * (/shared/approvals/inbox.php through public/router.php, which signs the user in first.)
 * The backup approver rules are in app/Shared/Approvals/ApprovalService.php; the page is resources/views/shared/approvals/inbox.php.
 */

use Atiera\Shared\Approvals\ApprovalService;

require_once APP_ROOT . '/app/Shared/Approvals/approvals.php';

$me = hr_me();
$canManage = hr_can('approval.delegate.manage');
$isApprover = (bool) approvals_permissions_of((string) $me['user_id']);
$approvals = new ApprovalService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $approver = hr_in('approver_user_id', (string) $me['user_id']);
    if ($approver !== $me['user_id'] && !$canManage) {
        hr_forbidden();
    }
    if ($action === 'set_backup') {
        $backup = hr_in('backup_user_id');
        try {
            $names = $approvals->setBackup($approver, $backup, hr_date_in('starts_on'), hr_date_in('ends_on'), $me);
            hr_flash('success', ($names[$backup] ?? 'The backup') . ' is now the backup approver for ' . ($approver === $me['user_id'] ? 'you' : ($names[$approver] ?? 'this approver')) . '.');
        } catch (RuntimeException $error) {
            hr_flash('danger', $error->getMessage());
        }
    }
    if ($action === 'remove_backup' && $approvals->removeBackup($approver)) {
        hr_flash('info', 'Backup approver removed.');
    }
    hr_redirect(hr_self());
}

$groups = approvals_for_me();
$total = array_sum(array_column($groups, 'count'));
$escalate = approvals_escalation_days();
$oldest = 0;
$byDepartment = [];
foreach ($groups as $group) {
    $byDepartment[$group['department']][] = $group;
    foreach ($group['items'] as $item) {
        $oldest = max($oldest, approvals_age($item['since']));
    }
}
ksort($byDepartment);
$mine = $approvals->backupOf((string) $me['user_id']);
$coversMe = $approvals->coveredBy((string) $me['user_id']);
$choices = $isApprover ? approvals_backup_choices((string) $me['user_id']) : [];
$covering = (array) ($_SESSION['covering'] ?? []);

require APP_ROOT . '/resources/views/shared/approvals/inbox.php';
