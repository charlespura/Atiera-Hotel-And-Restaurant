<?php

namespace App\Console\Commands;

use App\Shared\Notifications\DiscordDelivery;

/** Discord messages (legacy tools/cron/discord-notifications.php), every minute: new notifications as Discord DMs. */
final class DiscordNotificationsCommand extends TrackedCommand
{
    protected $signature = 'notifications:discord {--by=cron}';

    protected $description = 'Send new notifications as Discord DMs';

    protected string $jobKey = 'discord_notifications';

    public function __construct(private DiscordDelivery $discord)
    {
        parent::__construct();
    }

    protected function work(): void
    {
        $this->say('['.date('Y-m-d H:i:s').'] Discord job');
        if (DiscordDelivery::token() === '') {
            $this->stop('Missing Discord bot token');
        }
        foreach ($this->discord->process() as $line) {
            $this->say($line);
        }
    }
}
