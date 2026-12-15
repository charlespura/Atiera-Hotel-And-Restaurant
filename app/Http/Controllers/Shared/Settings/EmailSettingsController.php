<?php

namespace App\Http\Controllers\Shared\Settings;

use App\Shared\Notifications\EmailDelivery;
use App\Support\Access;
use App\Support\Db;
use App\Support\StepUp;
use App\System\SystemStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Settings → Email notification (legacy shared/settings/email-notification.php; company-wide user.manage, since the logs
 * show recipient addresses): delivery summary, "Send now" (step-up), the email logs (?view=1), a diagnosis (?diagnose=1)
 * and the raw statistics as JSON (?stats=1).
 */
final class EmailSettingsController
{
    private const BASE = '/shared/settings/email-notification';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, Access $access, SystemStatus $status): Response|JsonResponse
    {
        abort_unless($access->scope($request->user(), 'user.manage') === 'all', 403, 'Only HR administrators can manage email notifications.');
        if ($request->has('stats')) {
            return response()->json(['success' => true, 'stats' => $this->stats(max(1, (int) $request->query('days', '7'))), 'timestamp' => date('Y-m-d H:i:s')], 200, [], JSON_PRETTY_PRINT);
        }
        $mode = $request->has('view') ? 'logs' : ($request->has('diagnose') ? 'diagnose' : 'overview');
        $delivery = $status->email();

        return Inertia::render('shared/settings/email-notification', [
            'mode' => $mode,
            'delivery' => $delivery + ['oldest_ago' => SystemStatus::ago($delivery['oldest_waiting']), 'last_ago' => SystemStatus::ago($delivery['last_attempt']),
                'stuck_for' => $delivery['oldest_waiting'] === null ? null : str_replace(' ago', '', SystemStatus::ago($delivery['oldest_waiting']))],
            'stats' => $mode === 'logs' ? $this->stats(30) : null,
            'diagnosis' => $mode === 'diagnose' ? $this->diagnosis() : null,
        ]);
    }

    public function send(Request $request, Access $access, EmailDelivery $email): RedirectResponse
    {
        abort_unless($access->scope($request->user(), 'user.manage') === 'all', 403, 'Only HR administrators can manage email notifications.');
        if (! StepUp::fresh($request)) {
            return StepUp::redirect('send pending notification emails', self::BASE);
        }
        $r = $email->process(100);
        $summary = sprintf('Checked %d notification%s: %d email%s sent, %d failed.', $r['processed'], $r['processed'] === 1 ? '' : 's', $r['sent'], $r['sent'] === 1 ? '' : 's', $r['failed']);
        if ($r['held'] > 0) {
            $summary .= sprintf(' %d held by the sending limit for the next minute.', $r['held']);
        }
        $problem = $r['failed'] || $r['errors'];

        return redirect(self::BASE)->with($problem ? 'warning' : 'success', $summary.($problem ? ' Open the email logs for the error messages.' : ''));
    }

    /** getEmailLogStats(): totals of the last $days days and the 50 newest log rows. */
    private function stats(int $days): array
    {
        $stats = ['total' => 0, 'sent' => 0, 'failed' => 0, 'pending' => 0, 'recent_logs' => []];
        try {
            $counts = Db::one("SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed, SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending
                FROM email_log WHERE created_at >= ?", [date('Y-m-d H:i:s', time() - $days * 86400)]) ?? [];
            foreach (['total', 'sent', 'failed', 'pending'] as $key) {
                $stats[$key] = (int) ($counts[$key] ?? 0);
            }
            $stats['recent_logs'] = Db::all('SELECT el.log_id, el.created_at, el.recipient_email, el.recipient_role, el.status, el.error_message, n.title AS notification_title, n.source_table
                FROM email_log el LEFT JOIN notifications n ON el.notification_id = n.notification_id ORDER BY el.created_at DESC, el.log_id DESC LIMIT 50');
        } catch (Throwable) {
            // the email log is not installed: empty figures
        }

        return $stats;
    }

    /** The ?diagnose page: employees with an email, what waits, the recent log. */
    private function diagnosis(): array
    {
        $employees = array_map(static fn (array $r): array => $r + ['valid' => (bool) filter_var($r['personal_email'], FILTER_VALIDATE_EMAIL)],
            Db::all("SELECT employee_id, first_name, last_name, personal_email, user_id FROM employees WHERE personal_email IS NOT NULL AND personal_email <> '' ORDER BY first_name"));
        $pending = [];
        try {
            foreach (Db::all('SELECT n.notification_id, n.recipient_role, n.recipient_id, n.title, n.created_at FROM notifications n
                    LEFT JOIN email_log el ON n.notification_id = el.notification_id WHERE el.log_id IS NULL AND n.is_enabled = 1 ORDER BY n.created_at DESC LIMIT 10') as $row) {
                $status = '';
                if ($row['recipient_role'] === 'employee' && ! empty($row['recipient_id'])) {
                    $employee = Db::one('SELECT personal_email FROM employees WHERE employee_id = ?', [$row['recipient_id']]);
                    $status = $employee ? (! empty($employee['personal_email']) ? 'Employee found with email' : 'Employee found but no email') : 'Employee not found';
                }
                $pending[] = $row + ['status' => $status];
            }
            $logs = Db::all('SELECT el.log_id, el.created_at, el.notification_id, el.recipient_email, el.recipient_id, el.recipient_role, el.status, el.error_message
                FROM email_log el ORDER BY el.created_at DESC, el.log_id DESC LIMIT 20');
        } catch (Throwable) {
            $logs = [];
        }

        return ['employees' => $employees, 'pending' => $pending, 'logs' => $logs];
    }
}
