<?php

namespace App\Console\Commands;

use App\Core1\Hotel\LostFoundService;
use App\Exceptions\RuleViolation;

/** Lost & Found hold dates (legacy tools/cron/lost-found-expiry.php): unclaimed items past their hold date go to the disposal approvers,
 * and items whose hold ends within 3 days are announced to the Lost & Found team. */
final class LostFoundExpireCommand extends TrackedCommand
{
    protected $signature = 'lostfound:expire {--dry-run} {--by=cron}';

    protected $description = 'Propose unclaimed found items past their hold date for disposal';

    protected string $jobKey = 'lost_found_expiry';

    public function __construct(private LostFoundService $lostFound)
    {
        parent::__construct();
    }

    protected function work(): void
    {
        $dryRun = $this->dryRun();
        $proposed = 0;
        foreach ($this->lostFound->expired() as $row) {
            $this->say(($dryRun ? '[dry-run] ' : '')."{$row['tag_no']}: {$row['category']} · ".mb_strimwidth((string) $row['description'], 0, 60, '…'));
            if ($dryRun) {
                continue;
            }
            try {
                $this->lostFound->proposeDisposal($this->lostFound->find((string) $row['item_id']), null, '');
                $proposed++;
            } catch (RuleViolation $error) {
                $this->say("  skipped: {$error->getMessage()}"); // changed while the job ran
            }
        }
        if (! $dryRun) {
            $warned = $this->lostFound->warnExpiring();
            $this->say("$warned item(s) whose hold ends within 3 days: the Lost & Found team was told.");
        }
        // Last line: the summary that System health shows for this job.
        $this->say(($dryRun ? 'Dry run: ' : '')."$proposed unclaimed item(s) proposed for disposal.");
    }
}
