<?php

namespace App\Console\Commands;

use App\Shared\Helpdesk\SlaService;
use App\Shared\Helpdesk\TicketService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** php artisan helpdesk:sla-check (legacy php tools/helpdesk-sla-check.php): 75% warnings and breach escalations. */
final class HelpdeskSlaCheckCommand extends Command
{
    protected $signature = 'helpdesk:sla-check';

    protected $description = 'Warn about helpdesk tickets near their SLA deadlines and escalate breaches';

    public function handle(SlaService $sla, TicketService $helpdesk): int
    {
        $lock = Cache::lock('atiera_helpdesk_sla_check', 300);
        if (! $lock->get()) {
            $this->line('Helpdesk SLA check is already running.');

            return self::SUCCESS;
        }
        try {
            $result = $sla->check($helpdesk);
            $this->line(sprintf('Helpdesk SLA check complete: %d warning(s), %d breach(es).', $result['warnings'], $result['breaches']));
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }
}
