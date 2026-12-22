<?php

namespace App\Console\Commands;

use App\Core1\Hotel\LoyaltyBirthdays;
use App\Core1\Hotel\LoyaltyCodes;
use App\Core1\Hotel\LoyaltyExpiry;

/** The loyalty program's morning job: take off expired points, give birthday points, and email members before their points expire. */
final class LoyaltyDailyCommand extends TrackedCommand
{
    protected $signature = 'loyalty:daily {--dry-run} {--by=cron}';

    protected $description = 'Expire loyalty points, give birthday points and warn members before their points expire';

    protected string $jobKey = 'loyalty_daily';

    public function __construct(private LoyaltyExpiry $expiry, private LoyaltyBirthdays $birthdays, private LoyaltyCodes $codes)
    {
        parent::__construct();
    }

    protected function work(): void
    {
        $dryRun = $this->dryRun();
        $mark = $dryRun ? '[dry-run] ' : '';
        $expired = $this->expiry->expire($dryRun);
        foreach ($expired as $row) {
            $this->say("{$mark}{$row['member_no']}: {$row['points']} points expired");
        }
        $birthdays = $this->birthdays->give($dryRun);
        foreach ($birthdays as $row) {
            $this->say("{$mark}{$row['member_no']}: {$row['points']} birthday points");
        }
        $warned = $this->expiry->warn($dryRun);
        foreach ($warned as $row) {
            $this->say("{$mark}{$row['member_no']}: {$row['points']} points until {$row['last_day']}".($row['sent'] || $dryRun ? '' : ' - the email could not be sent, tried again tomorrow'));
        }
        if (! $dryRun) {
            $this->codes->forgetOld();
        }
        // Last line: the summary that System health shows for this job.
        $this->say(($dryRun ? 'Dry run: ' : '').count($warned).' member(s) to warn, '.count($expired).' member(s) with expired points, '.count($birthdays).' birthday(s).');
    }
}
