<?php

namespace App\Http\Controllers\Shared\Settings;

use App\Shared\Notifications\DiscordDelivery;
use App\Support\Access;
use App\Support\Db;
use App\Support\StepUp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Discord notifications (legacy shared/settings/discord-management-notification.php; company-wide user.manage):
 * the people who connected Discord, notifications not sent to Discord yet, send the ticked ones / all of them / a test
 * message (each after a step-up), and the last 50 sent.
 */
final class DiscordConsoleController
{
    private const BASE = '/shared/settings/discord-management-notification';

    /** Pending: for people with Discord connected and Discord on, not logged yet. */
    private const PENDING = "FROM notifications n
        INNER JOIN employees e ON e.employee_id = n.recipient_id OR e.user_id = n.recipient_id
        INNER JOIN employee_discord ed ON ed.employee_id = e.employee_id
        LEFT JOIN notification_preferences np ON np.employee_id = e.employee_id OR np.user_id = n.recipient_id OR np.user_id = e.user_id
        WHERE n.recipient_role = 'employee' AND n.recipient_id IS NOT NULL AND n.is_enabled = 1 AND ed.discord_id IS NOT NULL
          AND (np.is_discord_enabled = 1 OR np.is_discord_enabled IS NULL)
          AND NOT EXISTS (SELECT 1 FROM discord_notification_log dnl WHERE dnl.notification_id = n.notification_id)";

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    private function allow(Request $request, Access $access): void
    {
        abort_unless($access->scope($request->user(), 'user.manage') === 'all', 403, 'Access denied - Admin only');
    }

    public function index(Request $request, Access $access): Response
    {
        $this->allow($request, $access);
        $pending = [];
        foreach (Db::all('SELECT n.notification_id, n.title, n.message, n.source_table, n.created_at, e.employee_id, e.first_name, e.last_name, ed.username '.self::PENDING.' ORDER BY n.created_at DESC') as $row) {
            $pending[(int) $row['notification_id']] ??= $row; // the preference join can match two rows
        }

        return Inertia::render('shared/settings/discord-management-notification', [
            'configured' => DiscordDelivery::token() !== '',
            'users' => Db::all('SELECT e.employee_id, e.first_name, e.last_name, e.personal_email, ed.discord_id, ed.username AS discord_username, ed.created_at AS connected_at,
                    COALESCE(np.is_discord_enabled, 1) AS enabled
                FROM employees e INNER JOIN employee_discord ed ON ed.employee_id = e.employee_id
                LEFT JOIN notification_preferences np ON np.employee_id = e.employee_id
                WHERE ed.discord_id IS NOT NULL ORDER BY e.first_name, e.last_name'),
            'pending' => array_values($pending),
            'history' => Db::all('SELECT dnl.notification_id, dnl.sent_at, dnl.status, n.title, e.first_name, e.last_name FROM discord_notification_log dnl
                INNER JOIN notifications n ON n.notification_id = dnl.notification_id
                INNER JOIN employees e ON e.employee_id = n.recipient_id OR e.user_id = n.recipient_id
                ORDER BY dnl.sent_at DESC LIMIT 50'),
            'today' => (int) Db::val('SELECT COUNT(*) FROM discord_notification_log WHERE sent_at >= ? AND sent_at < ?', [date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+1 day'))]),
            'total' => (int) Db::val('SELECT COUNT(*) FROM discord_notification_log'),
        ]);
    }

    public function send(Request $request, Access $access, DiscordDelivery $discord): RedirectResponse
    {
        $this->allow($request, $access);
        if (! StepUp::fresh($request)) {
            return StepUp::redirect('send Discord messages', self::BASE);
        }
        $token = DiscordDelivery::token();
        $action = (string) $request->input('action');
        if ($action === 'test') {
            $employeeId = is_string($v = $request->input('employee_id')) ? $v : '';
            $text = is_string($v = $request->input('message')) && trim($v) !== '' ? trim($v) : 'This is a test notification from the management console.';
            $row = $employeeId === '' ? null : Db::one('SELECT ed.discord_id, e.first_name, e.last_name FROM employee_discord ed INNER JOIN employees e ON e.employee_id = ed.employee_id WHERE ed.employee_id = ?', [$employeeId]);
            if (! $row) {
                return redirect(self::BASE)->with('danger', 'Employee not found or Discord not connected');
            }

            return DiscordDelivery::dm($token, (string) $row['discord_id'], "🔧 **Test Notification**\n".mb_substr($text, 0, 1500)."\n🕒 Sent: ".date('Y-m-d H:i:s'))
                ? redirect(self::BASE)->with('success', "Test message sent to {$row['first_name']} {$row['last_name']}")
                : redirect(self::BASE)->with('danger', 'Failed to send test message. Error: Unknown');
        }
        $ids = $action === 'all'
            ? array_values(array_unique(array_map('intval', array_column(Db::all('SELECT n.notification_id '.self::PENDING.' ORDER BY n.created_at ASC'), 'notification_id'))))
            : array_values(array_unique(array_filter(array_map('intval', (array) $request->input('ids', [])))));
        $sent = 0;
        $failed = 0;
        foreach ($ids as $id) {
            $row = Db::one('SELECT n.*, ed.discord_id, e.first_name, e.last_name '.self::PENDING.' AND n.notification_id = ? LIMIT 1', [$id]);
            if (! $row) {
                continue;
            }
            $message = "📢 **Notification for {$row['first_name']} {$row['last_name']}**\n**{$row['title']}**\n{$row['message']}\n🕒 Created: ".date('Y-m-d H:i', strtotime((string) $row['created_at']));
            $ok = DiscordDelivery::dm($token, (string) $row['discord_id'], $message);
            $discord->log($id, (string) $row['discord_id'], (string) $row['recipient_id'], (string) $row['recipient_role'], $ok ? 'sent' : 'failed', $ok ? null : 'Unknown',
                (string) ($row['title'] ?? 'Notification'), $row['message'] ?? null);
            if ($ok) {
                $sent++;
                Db::exec("INSERT INTO discord_notification_log (notification_id, sent_at, status) VALUES (?, ?, 'sent')", [$id, date('Y-m-d H:i:s')]);
            } else {
                $failed++;
            }
            usleep(500000);
        }

        return redirect(self::BASE)->with('success', $action === 'all' ? "Sent all pending: $sent successful, $failed failed" : "Sent $sent notifications successfully. Failed: $failed");
    }
}
