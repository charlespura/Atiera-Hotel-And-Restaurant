<?php

namespace App\Console\Commands;

use App\Shared\Approvals\ApprovalInbox;
use App\Support\Db;
use App\Support\Notifications\Notifier;
use Throwable;

/**
 * Approval escalations (legacy tools/cron/approval-escalations.php): requests waiting longer than the escalation days go
 * to the company-wide approvers of their kind, once per request.
 */
final class ApprovalEscalationsCommand extends TrackedCommand
{
    protected $signature = 'approvals:escalate {--dry-run} {--by=cron}';

    protected $description = 'Tell company-wide approvers about requests waiting too long';

    protected string $jobKey = 'approval_escalations';

    public function __construct(private ApprovalInbox $approvals, private Notifier $notifier)
    {
        parent::__construct();
    }

    protected function work(): void
    {
        $dryRun = $this->dryRun();
        $days = $this->approvals->escalationDays();
        $cutoff = now()->subDays($days)->format('Y-m-d H:i:s');
        $sent = 0;
        $items = 0;
        foreach (ApprovalInbox::sources() as $key => [$label, $permission, $source, $sql]) {
            try {
                $late = Db::all("SELECT q.* FROM ($sql) q WHERE q.since < ? ORDER BY q.since LIMIT 500", [$cutoff]);
            } catch (Throwable) {
                continue; // module not installed on this database
            }
            foreach ($late as $item) {
                $items++;
                $age = ApprovalInbox::age($item['since']);
                $line = sprintf('%s: %s · %s has waited %d days.', $label, $item['who'] ?? '—', $item['what'] ?? '', $age);
                $this->say(($dryRun ? '[dry-run] ' : '').$line);
                if (! $dryRun) {
                    $sent += $this->notifier->permission($permission, $item['department_id'], 'approval_escalations', mb_substr($key.':'.$item['id'], 0, 100),
                        'Waiting '.$age.' days: '.strtolower($label), $line.' The usual approver has not decided it. Open My approvals.', ['scope' => 'all', 'once' => true]);
                }
            }
        }
        $this->say("$items request(s) waiting more than $days days".($dryRun ? '' : "; $sent notification(s) sent").'.');
    }
}
