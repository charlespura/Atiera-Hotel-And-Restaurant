<?php

declare(strict_types=1);

namespace App\Shared\Chatbot;

use App\Exceptions\RuleViolation;
use App\Hr3\Shift\RosterService;
use App\Hr3\TimeAttendance\CorrectionService;
use App\Hr3\Timesheet\TimeRules;
use App\Models\User;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Illuminate\Support\Facades\DB as Query;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The HR3 rules and notifications the chatbot's write tools use, on the Laravel services the pages use
 * (legacy app/Hr3/notifications.php and TimeAttendance/exceptions.php). Messages are worded as the legacy ones.
 * Notifications are sent after the confirmation's transaction commits, so a rolled-back change sends nothing.
 */
final class ChatbotHr3
{
    public static function setting(string $key, float $default = 0.0): float
    {
        $value = app(Settings::class)->get($key);

        return is_numeric($value) ? (float) $value : $default;
    }

    public static function uuid(): string
    {
        return (string) Str::uuid();
    }

    public static function locked(string $date): bool
    {
        return app(TimeRules::class)->locked($date);
    }

    /** The SQL condition "this schedule row's week is published" (legacy hr3_roster_published_sql). */
    public static function rosterPublishedSql(string $alias = 'es'): string
    {
        $a = $alias === '' ? '' : $alias.'.';

        return "({$a}work_date < COALESCE((SELECT rp_s.value FROM erp_settings rp_s WHERE rp_s.setting_key = 'roster_publish_from'), '9999-12-31')
             OR EXISTS (SELECT 1 FROM employees rp_e JOIN schedule_publications rp ON rp.department_id = rp_e.department_id
                         WHERE rp_e.employee_id = {$a}employee_id AND rp.week_start = DATE_SUB({$a}work_date, INTERVAL WEEKDAY({$a}work_date) DAY))
             OR EXISTS (SELECT 1 FROM employees rp_n WHERE rp_n.employee_id = {$a}employee_id AND (rp_n.department_id IS NULL OR rp_n.department_id = '')))";
    }

    /** @param array<string, mixed> $options */
    public static function audit(string $action, array $options): void
    {
        $details = (array) ($options['details'] ?? []);
        unset($options['details']);
        app(AuditTrail::class)->log($action, $details, $options);
    }

    /** " Reason: No official receipt." (160 characters at most); empty without text. */
    public static function note(string $label, ?string $text): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', (string) $text));
        if ($text === '') {
            return '';
        }
        $text = mb_strimwidth($text, 0, 160, '…');

        return " $label: $text".(preg_match('/[.!?…]$/u', $text) ? '' : '.');
    }

    /** "Wed, Nov 26" */
    public static function day(string $date): string
    {
        $time = strtotime($date);

        return $time ? date('D, M j', $time) : $date;
    }

    /** "clock-in Dec 4 7:02 AM, clock-out Dec 4 3:10 PM" */
    public static function correctionText(?string $clockIn, ?string $clockOut): string
    {
        $parts = [];
        if ($clockIn) {
            $parts[] = 'clock-in '.date('M j g:i A', (int) strtotime($clockIn));
        }
        if ($clockOut) {
            $parts[] = 'clock-out '.date('M j g:i A', (int) strtotime($clockOut));
        }

        return implode(', ', $parts);
    }

    /**
     * Why these clock times cannot be right for the shift, or null.
     *
     * @param array<mixed> $schedule
     */
    public static function attendanceCheck(array $schedule, string $clockIn, ?string $clockOut): ?string
    {
        [$from] = TimeRules::window((string) $schedule['work_date'], (string) $schedule['start_time'], (string) $schedule['end_time'], ! empty($schedule['is_overnight']));
        $in = strtotime($clockIn);
        if (abs($in - $from) > 12 * 3600) {
            return 'The clock-in is more than 12 hours from the shift start ('.date('M j g:i A', $from).'). Check the date.';
        }
        if ($in > time() + 300) {
            return 'The clock-in cannot be in the future.';
        }
        if ($clockOut !== null) {
            $out = strtotime($clockOut);
            if ($out <= $in) {
                return 'The clock-out must be after the clock-in.';
            }
            if ($out - $in > 20 * 3600) {
                return 'More than 20 hours between clock-in and clock-out. Check the dates.';
            }
            if ($out > time() + 300) {
                return 'The clock-out cannot be in the future.';
            }
        }

        return null;
    }

    /**
     * Approve or reject a correction with the same rules and side effects as the Corrections page.
     *
     * @return array<string, mixed>
     */
    public static function correctionDecide(string $correctionId, string $decision, string $note, ?string $actor): array
    {
        $user = $actor ? User::query()->find($actor) : null;
        if (! $user) {
            return ['ok' => false, 'message' => __('Sign in again to decide this correction.')];
        }
        try {
            $message = app(CorrectionService::class)->decide($correctionId, $decision === 'Approved' ? 'approve' : 'reject', $note, $user);
        } catch (RuleViolation $error) {
            return ['ok' => false, 'message' => $error->getMessage()];
        }

        return ['ok' => true, 'message' => $message];
    }

    /**
     * Tell the approvers about work waiting for them; the actor is skipped.
     *
     * @param array<string, mixed> $options
     */
    public static function notifyApprovers(string $permission, ?string $departmentId, string $source, string $sourceId, string $title, string $message, array $options = []): void
    {
        self::later(static fn () => app(Notifier::class)->permission($permission, $departmentId, $source, $sourceId, $title, $message, ['action' => true] + $options));
    }

    public static function leaveRequested(int|string|null $leaveRequestId, ?string $actor): void
    {
        self::later(static function () use ($leaveRequestId, $actor): void {
            $leave = self::leave($leaveRequestId);
            if (! $leave) {
                return;
            }
            if ($leave['status'] !== 'Pending') {
                self::sendLeaveDecided($leave, $actor);

                return;
            }
            $info = self::employee($leave['employee_id']);
            if ($info) {
                app(Notifier::class)->permission('leave.approve', $info['department_id'], 'leave_requests', (string) $leave['leave_request_id'],
                    'Leave request from '.$info['name'], $info['name'].' requested '.self::leaveText($leave).'.'.self::note('Reason', $leave['reason']), ['action' => true]);
            }
        });
    }

    public static function leaveDecided(int|string|null $leaveRequestId, ?string $actor): void
    {
        self::later(static function () use ($leaveRequestId, $actor): void {
            $leave = self::leave($leaveRequestId);
            if ($leave) {
                self::sendLeaveDecided($leave, $actor);
            }
        });
    }

    /** One message per employee and week, only for a published week (RosterService rules). */
    public static function scheduleChanged(?string $employeeId, ?string $workDate, ?string $actor): void
    {
        if (! $employeeId || ! $workDate || ! strtotime($workDate)) {
            return;
        }
        $monday = date('Y-m-d', (int) strtotime('monday this week', (int) strtotime($workDate)));
        self::later(static function () use ($employeeId, $monday, $actor): void {
            $roster = app(RosterService::class);
            $department = Db::val('SELECT department_id FROM employees WHERE employee_id = ?', [$employeeId]);
            if ($roster->isPublished($department === null ? null : (string) $department, $monday)) {
                $roster->notifyScheduleChanged($employeeId, $monday, (string) $actor);
            }
        }, 'week:'.$employeeId.':'.$monday);
    }

    /** @param array<string, mixed> $leave */
    private static function sendLeaveDecided(array $leave, ?string $actor): void
    {
        if (! in_array($leave['status'], ['Approved', 'Rejected', 'Cancelled'], true)) {
            return;
        }
        $info = self::employee($leave['employee_id']);
        if (! $info || ! $info['user_id'] || $info['user_id'] === $actor) {
            return;
        }
        $text = self::leaveText($leave);
        [$title, $message] = match ($leave['status']) {
            'Approved' => ['Leave approved', "Your $text was approved.".self::daysLeft($leave)],
            'Rejected' => ['Leave not approved', "Your $text was not approved."],
            default => ['Leave cancelled', "Your $text was cancelled."],
        };
        app(Notifier::class)->user('employee', $info['user_id'], $info['department_id'], 'leave_requests', (string) $leave['leave_request_id'], $title, $message);
    }

    /** @return array<string, mixed>|null */
    private static function leave(int|string|null $id): ?array
    {
        if (! $id) {
            return null;
        }

        return Db::one('SELECT lr.leave_request_id, lr.employee_id, lr.leave_type_id, lr.start_date, lr.end_date, lr.total_days,
                               lr.status, lr.reason, lt.leave_name,
                               (SELECT b.total_days - b.used_days FROM employee_leave_balance b
                                 WHERE b.employee_id = lr.employee_id AND b.leave_type_id = lr.leave_type_id
                                   AND b.year = COALESCE(lr.balance_year, YEAR(lr.start_date)) LIMIT 1) AS days_left
                          FROM leave_requests lr LEFT JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                         WHERE lr.leave_request_id = ? LIMIT 1', [(string) $id]);
    }

    /** @return array<string, mixed>|null */
    private static function employee(?string $employeeId): ?array
    {
        $row = $employeeId ? Db::one("SELECT user_id, department_id, TRIM(CONCAT_WS(' ', first_name, last_name)) AS name FROM employees WHERE employee_id = ? LIMIT 1", [$employeeId]) : null;

        return $row ? ['user_id' => $row['user_id'] ?: null, 'department_id' => $row['department_id'] ?: null, 'name' => $row['name'] ?: 'An employee'] : null;
    }

    private static function leaveType(?string $name): string
    {
        $name = trim((string) $name) ?: 'Leave';

        return stripos($name, 'leave') === false ? "$name leave" : $name;
    }

    private static function days(mixed $days): string
    {
        $days = (float) $days;
        if ($days == 0.5) {
            return 'half a day';
        }

        return rtrim(rtrim(number_format($days, 1, '.', ''), '0'), '.').($days == 1.0 ? ' day' : ' days');
    }

    private static function dates(string $start, ?string $end = null): string
    {
        $start = (int) strtotime($start);
        $end = (int) strtotime($end ?: date('Y-m-d', $start));
        if (date('Y-m-d', $start) === date('Y-m-d', $end)) {
            return date('M j', $start);
        }

        return date('Y-m', $start) === date('Y-m', $end) ? date('M j', $start).'–'.date('j', $end) : date('M j', $start).' – '.date('M j', $end);
    }

    /** @param array<string, mixed> $leave */
    private static function leaveText(array $leave): string
    {
        return self::leaveType($leave['leave_name']).' for '.self::dates((string) $leave['start_date'], $leave['end_date']).' ('.self::days($leave['total_days']).')';
    }

    /** @param array<string, mixed> $leave */
    private static function daysLeft(array $leave): string
    {
        if ($leave['days_left'] === null) {
            return '';
        }
        $days = (float) $leave['days_left'];
        $type = self::leaveType($leave['leave_name']);
        if ($days <= 0) {
            return " You have no $type left.";
        }

        return ' You have '.($days <= 2 ? 'only ' : '').self::days($days)." of $type left.";
    }

    /** Run after the current transaction commits (at once outside one); a failure is logged, never thrown. */
    private static function later(callable $send, ?string $key = null): void
    {
        static $queued = [];
        if ($key !== null) {
            if (isset($queued[$key])) {
                return;
            }
            $queued[$key] = true;
        }
        Query::afterCommit(static function () use ($send, $key, &$queued): void {
            if ($key !== null) {
                unset($queued[$key]);
            }
            try {
                $send();
            } catch (Throwable $error) {
                Log::warning('Chatbot HR3 notification failed; the change was saved.', ['exception' => $error]);
            }
        });
    }
}
