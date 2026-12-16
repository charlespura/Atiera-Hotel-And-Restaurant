<?php

namespace App\Shared\Settings;

use App\Support\Db;
use Throwable;

/** Settings → Email: the delivery figures, the newest log rows and the ?diagnose view. */
final class EmailLogReport
{
    /**
     * getEmailLogStats(): totals of the last $days days and the 50 newest log rows.
     *
     * @return array<string, mixed>
     */
    public function stats(int $days): array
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

    /**
     * The ?diagnose page: employees with an email, what waits, the recent log.
     *
     * @return array<string, mixed>
     */
    public function diagnosis(): array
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
