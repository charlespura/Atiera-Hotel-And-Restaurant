<?php

namespace App\Support\Notifications;

use App\Shared\Notifications\EmailDelivery;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Writes personal notifications to the bell; one with alerts on is also emailed right away and sent to Discord. */
final class Notifier
{
    /** @var array<string, bool> */
    private array $departmentAlerts = [];

    /** Personal notifications go to one employee account. Errors never interrupt the caller. */
    public function user(
        string $role,
        ?string $recipientUserId,
        ?string $departmentId,
        string $source,
        string $sourceId,
        string $title,
        string $message,
        bool $alerts = true,
        bool $needsAction = false,
    ): void {
        try {
            if ($role !== 'employee' || $recipientUserId === null || $recipientUserId === '') {
                throw new \InvalidArgumentException("Notifications go to one person; '{$role}' without a user is not saved.");
            }

            $source = substr($source, 0, 50);
            $values = [
                'recipient_role' => 'employee',
                'recipient_id' => $recipientUserId,
                'department_id' => $departmentId,
                'source_table' => $source,
                'source_id' => substr($sourceId, 0, 100),
                'title' => mb_substr($title, 0, 255),
                'message' => $message,
                'is_enabled' => $alerts && $this->departmentAlertsEnabled($source),
                'needs_action' => $needsAction,
            ];

            try {
                $id = (int) DB::table('notifications')->insertGetId($values, 'notification_id');
            } catch (QueryException $exception) {
                if (!$this->unknownColumn($exception, 'needs_action')) {
                    throw $exception;
                }
                unset($values['needs_action']);
                $id = (int) DB::table('notifications')->insertGetId($values, 'notification_id');
            }
        } catch (Throwable $exception) {
            Log::warning('Notification write failed; request will continue.', ['exception' => $exception]);
            return;
        }

        // Alerts on: email it now (the queue worker sends it within seconds of the commit).
        if ($values['is_enabled']) {
            app(EmailDelivery::class)->queue($id, (string) $recipientUserId, $source);
        }
    }

    /**
     * Notify every active user whose permission covers the event, excluding its actor.
     * Options: scope ('all' or 'department'), alerts, once, action, except (user ids to leave out).
     *
     * @param array<string, mixed> $options
     */
    public function permission(
        string $permission,
        ?string $departmentId,
        string $source,
        string $sourceId,
        string $title,
        string $message,
        array $options = [],
    ): int {
        try {
            $recipients = $this->permissionHolders($permission, $departmentId, isset($options['scope']) ? (string) $options['scope'] : null);
            foreach ((array) ($options['except'] ?? []) as $userId) {
                unset($recipients[(string) $userId]);
            }

            if (!empty($options['once']) && $recipients !== []) {
                $alreadyNotified = DB::table('notifications')
                    ->where('source_table', substr($source, 0, 50))
                    ->where('source_id', substr($sourceId, 0, 100))
                    ->where('recipient_role', 'employee')
                    ->pluck('recipient_id');
                foreach ($alreadyNotified as $userId) {
                    unset($recipients[(string) $userId]);
                }
            }

            $alerts = (bool) ($options['alerts'] ?? true);
            $needsAction = (bool) ($options['action'] ?? true);
            foreach (array_slice(array_keys($recipients), 0, 200) as $userId) {
                $this->user('employee', $userId, $departmentId, $source, $sourceId, $title, $message, $alerts, $needsAction);
            }

            return count($recipients);
        } catch (Throwable $exception) {
            Log::warning('Permission notification failed; request will continue.', ['exception' => $exception]);
            return 0;
        }
    }

    /**
     * A request was cancelled by the person who filed it: tell the people who were asked to approve it.
     * They are found with the same permission rule as the "needs review" notice, and only when that notice
     * went out for this request (a draft or a swap still waiting for the co-worker was never sent for review).
     * $approverUserId, who already approved it, is told as well. The person who cancelled is never told.
     */
    public function cancelled(
        string $permission,
        ?string $departmentId,
        string $source,
        string $sourceId,
        string $title,
        string $message,
        ?string $approverUserId = null,
    ): int {
        try {
            $recipients = $this->reviewWasSent($source, $sourceId)
                ? $this->permissionHolders($permission, $departmentId, null)
                : [];
            if ($approverUserId !== null && $approverUserId !== '' && $approverUserId !== (string) (Auth::id() ?? '')) {
                $recipients[$approverUserId] = true;
            }
            foreach (array_slice(array_keys($recipients), 0, 200) as $userId) {
                $this->user('employee', (string) $userId, $departmentId, $source, $sourceId, $title, $message);
            }

            return count($recipients);
        } catch (Throwable $exception) {
            Log::warning('Cancel notification failed; request will continue.', ['exception' => $exception]);
            return 0;
        }
    }

    /**
     * Active users whose permission covers the department, minus the signed-in user (the actor).
     *
     * @return array<string, true>
     */
    private function permissionHolders(string $permission, ?string $departmentId, ?string $onlyScope): array
    {
        $rows = DB::select(
            'SELECT ur.user_id, rp.scope, e.department_id
               FROM user_roles ur
               JOIN role_permissions rp ON rp.role_id = ur.role_id
               JOIN permissions p ON p.permission_id = rp.permission_id AND p.name = ?
               JOIN users u ON u.user_id = ur.user_id AND u.is_active = 1
               LEFT JOIN employees e ON e.user_id = ur.user_id',
            [$permission],
        );

        $actorId = (string) (Auth::id() ?? '');
        $recipients = [];
        foreach ($rows as $row) {
            $scope = (string) $row->scope;
            $covers = $scope === 'all'
                || ($scope === 'department' && $departmentId !== null && $row->department_id === $departmentId);
            if ($covers && ($onlyScope === null || $scope === $onlyScope) && (string) $row->user_id !== $actorId) {
                $recipients[(string) $row->user_id] = true;
            }
        }

        return $recipients;
    }

    /** Whether someone was asked to act on this request (a needs-review notice exists for it). */
    private function reviewWasSent(string $source, string $sourceId): bool
    {
        $query = DB::table('notifications')
            ->where('source_table', substr($source, 0, 50))
            ->where('source_id', substr($sourceId, 0, 100));
        try {
            return (clone $query)->where('needs_action', 1)->exists();
        } catch (QueryException $exception) {
            if (!$this->unknownColumn($exception, 'needs_action')) {
                throw $exception;
            }
            return $query->exists();
        }
    }

    private function departmentAlertsEnabled(string $source): bool
    {
        $department = $this->departmentFor($source);
        if (array_key_exists($department, $this->departmentAlerts)) {
            return $this->departmentAlerts[$department];
        }

        try {
            $enabled = DB::table('notification_department_status')
                ->where('department', $department)
                ->value('is_enabled');
            return $this->departmentAlerts[$department] = $enabled === null ? true : (bool) $enabled;
        } catch (Throwable $exception) {
            Log::notice('Notification department switches unavailable; alerts stay on.', ['exception' => $exception]);
            return $this->departmentAlerts[$department] = true;
        }
    }

    private function departmentFor(string $source): string
    {
        static $departments = [
            'HR1' => ['job_requisitions', 'applications', 'interviews', 'job_offers', 'employees', 'onboarding_tasks', 'applicant_documents', 'probation_reviews', 'appraisals', 'my_appraisal', 'recognitions'],
            'HR2' => ['competency_assessments', 'courses', 'training_sessions', 'succession_plans'],
            'Self-Service' => ['ess_change_requests', 'document_requests'],
            'HR3' => ['employee_schedules', 'employee_shift_requests', 'leave_requests', 'employee_leave_balance', 'claims', 'timesheet', 'attendance_anomalies', 'attendance_exceptions', 'attendance_corrections', 'timesheet_cutoffs', 'overtime_requests', 'ob_requests'],
            'HR4' => ['employee_job_history', 'employee_bank_changes', 'payroll_periods', 'payslips', 'employee_loans', 'compensation_adjustments', 'benefit_enrollments', 'diag_requests', 'separations'],
            'ADM' => ['facility_reservations', 'visitors'],
            'Announcements' => ['announcements'],
            'LOG1' => ['purchase_requests', 'suppliers', 'purchase_orders', 'stock_requests', 'receiving_reports', 'maintenance_orders', 'assets'],
            'FIN' => ['fin_vouchers', 'fin_journal'],
            'CORE1' => ['hotel_reservations', 'hotel_hk_tasks', 'lost_items', 'lost_inquiries', 'hotel_feedback', 'loyalty_members'],
            'CORE2' => ['rest_orders', 'rest_table_bookings', 'rest_events', 'rest_qr_orders'],
            'LOG2' => ['fleet_trips'],
        ];

        foreach ($departments as $department => $sources) {
            if (in_array(strtolower($source), $sources, true)) {
                return $department;
            }
        }

        return 'ATIERA';
    }

    private function unknownColumn(QueryException $exception, string $column): bool
    {
        $message = strtolower($exception->getMessage());
        return str_contains($message, strtolower($column))
            && ((int) ($exception->errorInfo[1] ?? 0) === 1054
                || preg_match('/unknown column|no such column|has no column named/i', $message) === 1);
    }
}
