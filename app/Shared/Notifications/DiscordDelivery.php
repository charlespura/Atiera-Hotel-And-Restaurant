<?php

namespace App\Shared\Notifications;

use App\Shared\Settings\NotificationPreferenceService;
use App\Support\Db;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Discord DMs (legacy public/shared/settings/process-discord-notifications-cron.php and send-discord-notification.php),
 * every minute by php artisan notifications:discord: each new notification (alerts on, last day) goes once as a DM to the
 * person it is addressed to when they connected Discord and want Discord for everything and for its department. Every
 * notification is recorded in discord_notification_log after one attempt (sent, failed or skipped), so the job never sends
 * it twice nor keeps retrying a DM that Discord refuses; attempts also go to discord_log.
 */
final class DiscordDelivery
{
    public function __construct(private NotificationPreferenceService $preferences) {}

    public static function token(): string
    {
        return (string) config('services.discord.bot_token', '');
    }

    /** @return list<string> one line per notification handled */
    public function process(int $limit = 50): array
    {
        $rows = Db::all("SELECT n.*, ed.discord_id, np.is_discord_enabled
            FROM notifications n
            LEFT JOIN employees e ON e.employee_id = n.recipient_id OR e.user_id = n.recipient_id
            LEFT JOIN employee_discord ed ON ed.employee_id = e.employee_id
            LEFT JOIN notification_preferences np ON np.employee_id = e.employee_id OR np.user_id = n.recipient_id OR np.user_id = e.user_id
            WHERE n.recipient_role = 'employee' AND n.recipient_id IS NOT NULL AND n.is_enabled = 1 AND n.created_at >= ?
              AND ed.discord_id IS NOT NULL AND (np.is_discord_enabled = 1 OR np.is_discord_enabled IS NULL)
              AND NOT EXISTS (SELECT 1 FROM discord_notification_log dnl WHERE dnl.notification_id = n.notification_id)
            ORDER BY n.created_at ASC LIMIT ".max(1, $limit), [now()->subDay()->format('Y-m-d H:i:s')]);
        if (! $rows) {
            return ['No pending notifications to process'];
        }
        $token = self::token();
        $lines = [];
        $handled = [];
        foreach ($rows as $n) {
            $id = (int) $n['notification_id'];
            if (isset($handled[$id])) {
                continue; // the preference join can match two rows for one person: send once
            }
            $handled[$id] = true;
            if (! $this->wantsDiscord((string) $n['recipient_id'], (string) $n['source_table'])) {
                Db::exec("INSERT INTO discord_notification_log (notification_id, sent_at, status) VALUES (?, ?, 'skipped')", [$id, date('Y-m-d H:i:s')]);
                $lines[] = "Skipped notification ID $id: Discord is off for its department";

                continue;
            }
            $sent = self::dm($token, (string) $n['discord_id'], self::format($n));
            $status = $sent ? 'sent' : 'failed';
            $this->log($id, (string) $n['discord_id'], (string) $n['recipient_id'], (string) $n['recipient_role'], $status, $sent ? null : 'Send failed',
                (string) ($n['title'] ?? 'Notification'), $n['message'] ?? null);
            Db::exec('INSERT INTO discord_notification_log (notification_id, sent_at, status) VALUES (?, ?, ?)', [$id, date('Y-m-d H:i:s'), $status]);
            $lines[] = ($sent ? 'Sent' : 'Failed to send')." notification ID $id ".($sent ? 'to' : 'to')." employee {$n['recipient_id']}";
            usleep(500000); // avoid Discord's rate limit
        }

        return $lines;
    }

    private function wantsDiscord(string $userId, string $source): bool
    {
        $prefs = $this->preferences->preferences($userId);

        return $prefs['discord'] && ($prefs['departments'][NotificationRoutes::meta($source)['department']]['discord'] ?? true);
    }

    /**
     * formatNotificationMessage().
     *
     * @param array<string, mixed> $n
     */
    public static function format(array $n): string
    {
        $at = date('Y-m-d H:i', (int) strtotime((string) $n['created_at']));
        $head = ['employee_schedules' => '📅 **Schedule Update**', 'leave_requests' => '✈️ **Leave Request Update**',
            'overtime_requests' => '⏱️ **Overtime Update**', 'employee_shifts' => '🔄 **Shift Update**'][$n['source_table']] ?? '📢 **Notification**';

        return "$head\n**{$n['title']}**\n{$n['message']}\n🕒 Received: $at";
    }

    /** sendDiscordDM(): open the DM channel, then post; text people typed can never ping @everyone or a role. */
    public static function dm(string $token, string $discordId, string $message): bool
    {
        if ($token === '') {
            return false;
        }
        try {
            $bot = Http::withToken($token, 'Bot')->acceptJson()->timeout(10);
            $channel = $bot->post('https://discord.com/api/v10/users/@me/channels', ['recipient_id' => $discordId]);
            $channelId = $channel->json('id');
            if ($channel->status() !== 200 || ! is_string($channelId) || $channelId === '') {
                return false;
            }

            return $bot->post('https://discord.com/api/v10/channels/'.rawurlencode($channelId).'/messages',
                ['content' => mb_substr($message, 0, 2000), 'allowed_mentions' => ['parse' => []]])->status() === 200;
        } catch (Throwable $error) {
            Log::notice('Discord DM failed: '.$error->getMessage());

            return false;
        }
    }

    /** logDiscordAttempt(). */
    public function log(int $notificationId, ?string $discordId, ?string $recipientId, ?string $role, string $status, ?string $error, ?string $subject, ?string $body): void
    {
        try {
            Db::exec('INSERT INTO discord_log (notification_id, recipient_discord_id, recipient_id, recipient_role, subject, body, status, error_message, sent_at, created_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$notificationId, $discordId, $recipientId, $role, $subject, $body,
                in_array($status, ['sent', 'failed', 'pending'], true) ? $status : 'pending', $error, $status === 'sent' ? date('Y-m-d H:i:s') : null, date('Y-m-d H:i:s')]);
        } catch (Throwable $exception) {
            Log::error('Discord log insert failed: '.$exception->getMessage());
        }
    }
}
