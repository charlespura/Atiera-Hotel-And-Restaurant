<?php

namespace App\System;

use App\Support\Db;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * System status (legacy app/System/system-status.php), for Settings → System status and Monitoring & Maintenance:
 * per department whether its tables are installed (and which SQL file to import), when something last changed (audit
 * trail); email and Discord delivery; the .env settings a live server needs. Ages are worked out in PHP from the rows'
 * times, both in Manila time.
 */
final class SystemStatus
{
    /** code => [name, landing page, checks, audit modules]. "main:table" is an older HR3 table; "table.column" a later column. */
    public const DEPARTMENTS = [
        'HR1' => ['Recruitment & talent', '/hr1/recruitment/requisitions', ['job_requisitions', 'applicants', 'onboarding_tasks', 'appraisals'],
            ['recruitment', 'applicants', 'careers', 'onboarding', 'performance', 'recognition']],
        'HR2' => ['Learning & development', '/hr2/learning/courses', ['competencies', 'courses', 'training_sessions', 'succession_plans', 'training_sessions.facility_id'],
            ['competency', 'learning', 'training', 'succession', 'ess']],
        'HR3' => ['Workforce operations', '/hr3/time-attendance/time', ['main:attendance', 'main:employee_schedules', 'main:leave_requests', 'main:timesheet', 'main:claims',
            'overtime_requests', 'ob_requests', 'attendance_exceptions', 'attendance_corrections', 'timesheet_cutoffs', 'schedule_publications', 'leave_blackouts'],
            ['time-attendance', 'time-check', 'shift', 'timesheet', 'leave', 'claims', 'overtime', 'staffing']],
        'HR4' => ['Payroll & HCM', '/hr4/payroll/periods', ['salary_grades', 'payroll_periods', 'benefit_plans', 'hr_benefit_types', 'separations', 'hr_separation_types',
            'diag_requests', 'payslips.sss_er', 'employee_loans', 'hr_loan_types', 'service_charge_pools', 'annual_tax_brackets'],
            ['payroll', 'compensation', 'benefits', 'diagnostics', 'separation', 'analytics', 'loans']],
        'ADM' => ['Administrative', '/adm/administrative/facilities', ['facilities', 'records_documents', 'legal_matters', 'visitors'], ['administrative']],
        'CORE1' => ['Hotel', '/core1/hotel/frontdesk', ['hotel_room_types', 'hotel_rooms', 'hotel_reservations', 'hotel_hk_tasks'], ['hotel', 'core1']],
        'CORE2' => ['Restaurant', '/core2/restaurant/pos', ['rest_outlets', 'rest_menu_items', 'rest_orders', 'rest_events', 'rest_orders.service_charge'], ['restaurant', 'core2']],
        'LOG1' => ['Logistics', '/log1/logistics/requests', ['suppliers', 'purchase_requests', 'purchase_orders', 'inventory_items', 'assets'], ['logistics', 'log1']],
        'LOG2' => ['Fleet', '/log2/fleet/trips', ['fleet_vehicles', 'fleet_drivers', 'fleet_trips'], ['fleet', 'log2']],
        'FIN' => ['Financials', '/fin/financials/payables', ['fin_accounts', 'fin_journal', 'fin_budgets', 'fin_vouchers'], ['financials', 'fin']],
        'WEB' => ['Guest website', '/core1/hotel/website', ['site_photos', 'booking_customers'], ['booking']],
        'AUTH' => ['Sign-in security', '/shared/user/security.php', ['main:user_devices', 'main:user_sessions', 'main:user_passkeys', 'main:login_alerts'], ['auth']],
    ];

    /** The folder with schema/ and migrations/ (the SQL files the status page names). */
    public static function sqlRoot(): string
    {
        return base_path('database');
    }

    /**
     * "table" or "table.column" => the SQL file that first creates it.
     *
     * @return array<mixed>
     */
    public static function installFiles(): array
    {
        static $files = null;
        if ($files !== null) {
            return $files;
        }
        $files = [];
        $root = self::sqlRoot();
        $schema = $root.'/schema/atiera_db.sql';
        if (is_file($schema) && preg_match_all('/CREATE TABLE `?(\w+)/i', (string) file_get_contents($schema), $matches)) {
            foreach ($matches[1] as $table) {
                $files[$table] ??= 'database/schema/atiera_db.sql';
            }
        }
        foreach (glob($root.'/migrations/*.sql') ?: [] as $path) {
            $file = 'database/migrations/'.basename($path);
            $altering = null;
            foreach (preg_split('/\R/', (string) file_get_contents($path)) ?: [] as $line) {
                if (preg_match('/CREATE TABLE IF NOT EXISTS\s+`?(\w+)/i', $line, $m)) {
                    $files[$m[1]] ??= $file;
                }
                if (preg_match('/ALTER TABLE\s+`?(\w+)/i', $line, $m)) {
                    $altering = $m[1];
                }
                if ($altering && preg_match('/ADD COLUMN IF NOT EXISTS\s+`?(\w+)/i', $line, $m)) {
                    $files[$altering.'.'.$m[1]] ??= $file;
                }
                if (str_contains($line, ';')) {
                    $altering = null;
                }
            }
        }

        return $files;
    }

    /**
     * Installed table names, and "table.column" for the column checks.
     *
     * @param array<int, string> $columnChecks
     * @return array<array-key, bool>
     */
    private function installed(array $columnChecks): array
    {
        $installed = [];
        foreach (Db::all('SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE()') as $row) {
            $installed[$row['name']] = true;
        }
        foreach ($columnChecks as $check) {
            [$table, $column] = explode('.', $check, 2);
            if (! empty($installed[$table]) && Db::all('SELECT column_name AS name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$table, $column])) {
                $installed[$check] = true;
            }
        }

        return $installed;
    }

    /**
     * One row per department: state ready | setup | error, missing, files, last_change (seconds or null), week_changes.
     *
     * @return list<array<string, mixed>>
     */
    public function departments(): array
    {
        $checks = array_merge(...array_column(self::DEPARTMENTS, 2));
        try {
            $installed = $this->installed(array_filter($checks, static fn (string $c): bool => str_contains($c, '.')));
            $error = null;
        } catch (Throwable $exception) {
            Log::error('System status: database check failed: '.$exception->getMessage());
            $installed = [];
            $error = 'The database could not be checked. See storage/logs/laravel.log.';
        }
        $activity = [];
        try {
            $weekAgo = date('Y-m-d H:i:s', time() - 7 * 86400);
            foreach (Db::all('SELECT module, MAX(created_at) AS last_at, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS week FROM user_audit_logs GROUP BY module', [$weekAgo]) as $row) {
                $activity[(string) $row['module']] = ['age' => max(0, time() - (int) strtotime((string) $row['last_at'])), 'week' => (int) $row['week']];
            }
        } catch (Throwable $exception) {
            Log::warning('System status: audit trail unavailable: '.$exception->getMessage());
        }
        $files = self::installFiles();
        $rows = [];
        foreach (self::DEPARTMENTS as $code => [$name, $page, $departmentChecks, $modules]) {
            $missing = [];
            foreach ($departmentChecks as $check) {
                $key = str_starts_with($check, 'main:') ? substr($check, 5) : $check;
                if (empty($installed[$key])) {
                    $missing[] = $key;
                }
            }
            $ages = [];
            $week = 0;
            foreach ($modules as $module) {
                if (isset($activity[$module])) {
                    $ages[] = $activity[$module]['age'];
                    $week += $activity[$module]['week'];
                }
            }
            $rows[] = ['code' => $code, 'name' => $name, 'page' => $page, 'state' => $error ? 'error' : ($missing ? 'setup' : 'ready'), 'error' => $error,
                'missing' => $missing, 'files' => array_values(array_unique(array_map(static fn (string $c): string => $files[$c] ?? 'database/migrations', $missing))),
                'last_change' => $ages ? min($ages) : null, 'week_changes' => $week];
        }

        return $rows;
    }

    /**
     * Email delivery: state ok | warning | off, missing settings, waiting (stuck after an hour), jobs_late (queued emails no worker picked up), sent and failed (7 days), last attempt.
     *
     * @return array<string, mixed>
     */
    public function email(): array
    {
        $missing = array_keys(array_filter(['MAIL_HOST' => config('mail.mailers.smtp.host'), 'MAIL_PORT' => config('mail.mailers.smtp.port'),
            'MAIL_USERNAME' => config('mail.mailers.smtp.username'), 'MAIL_PASSWORD' => config('mail.mailers.smtp.password')], static fn ($v): bool => trim((string) $v) === ''));
        $status = ['missing' => $missing, 'waiting' => 0, 'oldest_waiting' => null, 'sent' => 0, 'failed' => 0, 'last_attempt' => null, 'last_error' => null, 'error' => null, 'jobs_late' => 0];
        $now = now()->getTimestamp(); // follows the test clock (travelTo) as well as the real one
        try {
            $queue = Db::one("SELECT COUNT(*) AS waiting, MIN(n.created_at) AS oldest FROM notifications n
                WHERE n.is_enabled = 1 AND n.created_at >= ?
                  AND NOT EXISTS (SELECT 1 FROM email_log el WHERE el.notification_id = n.notification_id AND el.status IN ('sent', 'pending'))", [date('Y-m-d H:i:s', $now - 86400)]);
            $status['waiting'] = (int) ($queue['waiting'] ?? 0);
            $status['oldest_waiting'] = empty($queue['oldest']) ? null : max(0, $now - (int) strtotime((string) $queue['oldest']));
            $weekAgo = date('Y-m-d H:i:s', $now - 7 * 86400);
            $log = Db::one("SELECT SUM(CASE WHEN status = 'sent' AND created_at >= ? THEN 1 ELSE 0 END) AS sent,
                                   SUM(CASE WHEN status = 'failed' AND created_at >= ? THEN 1 ELSE 0 END) AS failed, MAX(created_at) AS last_at FROM email_log", [$weekAgo, $weekAgo]);
            $status['sent'] = (int) ($log['sent'] ?? 0);
            $status['failed'] = (int) ($log['failed'] ?? 0);
            $status['last_attempt'] = empty($log['last_at']) ? null : max(0, $now - (int) strtotime((string) $log['last_at']));
            if ($status['failed'] > 0) {
                $status['last_error'] = Db::val("SELECT error_message FROM email_log WHERE status = 'failed' ORDER BY created_at DESC LIMIT 1") ?: null;
            }
        } catch (Throwable $exception) {
            Log::warning('System status: email log unavailable: '.$exception->getMessage());
            $status['error'] = 'The email log could not be read.';
        }
        try {
            // Emails due for ten minutes or more that no queue worker has picked up.
            $status['jobs_late'] = (int) Db::val('SELECT COUNT(*) FROM jobs WHERE reserved_at IS NULL AND available_at < ?', [$now - 600]);
        } catch (Throwable $exception) {
            Log::warning('System status: queue unavailable: '.$exception->getMessage());
        }
        $status['stuck'] = $status['oldest_waiting'] !== null && $status['oldest_waiting'] > 3600;
        $status['state'] = $missing ? 'off' : (($status['failed'] > 0 || $status['stuck'] || $status['jobs_late'] > 0 || $status['error']) ? 'warning' : 'ok');

        return $status;
    }

    /**
     * Discord delivery: state ok | warning | off, sent and failed (7 days), last message.
     *
     * @return array<string, mixed>
     */
    public function discord(): array
    {
        $status = ['configured' => trim((string) config('services.discord.bot_token', '')) !== '', 'sent' => 0, 'failed' => 0, 'last_attempt' => null, 'error' => null];
        try {
            $weekAgo = date('Y-m-d H:i:s', time() - 7 * 86400);
            $log = Db::one("SELECT SUM(CASE WHEN status = 'sent' AND created_at >= ? THEN 1 ELSE 0 END) AS sent,
                                   SUM(CASE WHEN status <> 'sent' AND created_at >= ? THEN 1 ELSE 0 END) AS failed, MAX(created_at) AS last_at FROM discord_log", [$weekAgo, $weekAgo]);
            $status['sent'] = (int) ($log['sent'] ?? 0);
            $status['failed'] = (int) ($log['failed'] ?? 0);
            $status['last_attempt'] = empty($log['last_at']) ? null : max(0, time() - (int) strtotime((string) $log['last_at']));
        } catch (Throwable $exception) {
            Log::warning('System status: Discord log unavailable: '.$exception->getMessage());
            $status['error'] = 'The Discord log could not be read.';
        }
        $status['state'] = ! $status['configured'] ? 'off' : (($status['failed'] > 0 || $status['error']) ? 'warning' : 'ok');

        return $status;
    }

    /**
     * .env settings a live server needs: [label, ok, note]. Values are never shown.
     *
     * @return list<array{string, bool, string}>
     */
    public function settings(): array
    {
        $local = app()->environment('local');
        $logs = storage_path('logs');
        $dataKey = trim((string) config('atiera.data_key')) !== '';

        return [
            ['APP_URL', $local || trim((string) config('app.url')) !== '', $local ? 'Optional on this laptop. On the live server it is the address used in emailed links.' : 'The site address used in password reset and other emailed links.'],
            ['APP_DEBUG off', $local || ! config('app.debug'), 'Must be false on the live server, so visitors never see error details.'],
            ['HR_DATA_KEY', $dataKey, 'Encryption key for government ID and bank numbers. Keep a copy with your database backups.'],
            ['Backup key', trim((string) config('atiera.backup_key')) !== '' || $dataKey, 'BACKUP_KEY (or HR_DATA_KEY when it is not set) encrypts the daily database backups. Keep a copy off this server: without it no backup can be read.'],
            ['Error log folder', is_dir($logs) && is_writable($logs), 'storage/logs must be writable so errors are recorded instead of shown.'],
        ];
    }

    /**
     * Old HR3 page visits (module_heartbeat): [name, seconds since last opened].
     *
     * @return list<array{mixed, int|null}>
     */
    public function pageVisits(): array
    {
        try {
            return array_map(static fn (array $r): array => [$r['module_name'], $r['last_heartbeat'] ? max(0, time() - (int) strtotime((string) $r['last_heartbeat'])) : null],
                Db::all('SELECT module_name, last_heartbeat FROM module_heartbeat ORDER BY module_name'));
        } catch (Throwable) {
            return [];
        }
    }

    /** 0 => "Just now", 300 => "5 minutes ago", null => "Never". */
    public static function ago(?int $seconds): string
    {
        if ($seconds === null) {
            return 'Never';
        }
        foreach ([[31536000, 'year'], [2592000, 'month'], [86400, 'day'], [3600, 'hour'], [60, 'minute']] as [$size, $unit]) {
            if ($seconds >= $size) {
                $count = intdiv($seconds, $size);

                return $count.' '.$unit.($count === 1 ? '' : 's').' ago';
            }
        }

        return 'Just now';
    }

    /** Runs a trivial query; throws when the main database cannot be reached. */
    public function pingDatabase(): void
    {
        Db::val('SELECT 1');
    }
}
