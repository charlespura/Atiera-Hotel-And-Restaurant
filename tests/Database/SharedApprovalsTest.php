<?php

namespace Tests\Database;

use App\Models\User;
use App\Shared\Approvals\ApprovalInbox;
use App\Shared\Approvals\BackupApprovers;
use Tests\TestCase;

final class SharedApprovalsTest extends TestCase
{
    use Hr4Parity;

    public function test_inbox_counts_and_backup_choices_match_legacy_for_demo_approvers(): void
    {
        foreach (['demo.admin', 'demo.hr3admin', 'demo.manager', 'demo.payroll'] as $username) {
            $user = User::where('username', $username)->first();
            if (! $user) {
                continue;
            }
            $expected = $this->legacy($username, <<<'PHP'
                require_once APP_ROOT . '/app/Shared/Approvals/approvals.php';
                $me = (string) hr_me()['user_id'];
                $out = ['counts' => array_map(static fn ($g) => $g['count'], approvals_for_me()),
                        'choices' => array_column(approvals_backup_choices($me), 'user_id'),
                        'permissions' => approvals_permissions_of($me)];
                PHP);
            $backups = app(BackupApprovers::class);
            $actual = [
                'counts' => array_map(static fn ($g) => $g['count'], app(ApprovalInbox::class)->forMe($user)),
                'choices' => array_column($backups->choices((string) $user->user_id), 'user_id'),
                'permissions' => $backups->permissionsOf((string) $user->user_id),
            ];
            $this->assertEquals($expected, $actual, $username);
        }
    }
}
