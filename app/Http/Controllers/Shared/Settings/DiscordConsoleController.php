<?php

namespace App\Http\Controllers\Shared\Settings;

use App\Models\User;
use App\Shared\Notifications\DiscordConsoleQueries;
use App\Shared\Notifications\DiscordDelivery;
use App\Support\Access;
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

    public function __construct(private DiscordConsoleQueries $queries) {}

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    private function allow(Request $request, Access $access): void
    {
        abort_unless($access->scope(User::signedIn($request), 'user.manage') === 'all', 403, 'Access denied - Admin only');
    }

    public function index(Request $request, Access $access): Response
    {
        $this->allow($request, $access);

        return Inertia::render('shared/settings/discord-management-notification', [
            'configured' => DiscordDelivery::token() !== '',
            'users' => $this->queries->users(),
            'pending' => $this->queries->pending(),
            'history' => $this->queries->history(),
            'today' => $this->queries->sentToday(),
            'total' => $this->queries->sentTotal(),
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
            $row = $employeeId === '' ? null : $this->queries->connected($employeeId);
            if (! $row) {
                return redirect(self::BASE)->with('danger', __('Employee not found or Discord not connected'));
            }

            return DiscordDelivery::dm($token, (string) $row['discord_id'], "🔧 **Test Notification**\n".mb_substr($text, 0, 1500)."\n🕒 Sent: ".date('Y-m-d H:i:s'))
                ? redirect(self::BASE)->with('success', __('Test message sent to :value1 :value2', ['value1' => $row['first_name'], 'value2' => $row['last_name']]))
                : redirect(self::BASE)->with('danger', __('Failed to send test message. Error: Unknown'));
        }
        $ids = $action === 'all'
            ? $this->queries->pendingIds()
            : array_values(array_unique(array_filter(array_map('intval', (array) $request->input('ids', [])))));
        $sent = 0;
        $failed = 0;
        foreach ($ids as $id) {
            $row = $this->queries->pendingOne($id);
            if (! $row) {
                continue;
            }
            $message = "📢 **Notification for {$row['first_name']} {$row['last_name']}**\n**{$row['title']}**\n{$row['message']}\n🕒 Created: ".date('Y-m-d H:i', (int) strtotime((string) $row['created_at']));
            $ok = DiscordDelivery::dm($token, (string) $row['discord_id'], $message);
            $discord->log($id, (string) $row['discord_id'], (string) $row['recipient_id'], (string) $row['recipient_role'], $ok ? 'sent' : 'failed', $ok ? null : 'Unknown',
                (string) ($row['title'] ?? 'Notification'), $row['message'] ?? null);
            if ($ok) {
                $sent++;
                $this->queries->markSent($id);
            } else {
                $failed++;
            }
            usleep(500000);
        }

        return redirect(self::BASE)->with('success', ($action === 'all' ? __('Sent all pending: :value1 successful, :value2 failed', ['value1' => $sent, 'value2' => $failed]) : __('Sent :value1 notifications successfully. Failed: :value2', ['value1' => $sent, 'value2' => $failed])));
    }
}
