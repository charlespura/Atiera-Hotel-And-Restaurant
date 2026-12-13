<?php

namespace App\Services\Chatbot;

use DateTimeImmutable;
use DateTimeZone;

/** Whole-question matching keeps extra names, instructions and ranges on the AI path. */
final class ChatbotIntents
{
    public static function shortcuts(string $scope): array
    {
        // Admins and managers see their team shortcuts first, because only the
        // first three buttons are visible before "More" is opened.
        $items = [];
        if ($scope === 'all') {
            $items[] = ['label' => 'All attendance', 'question' => 'All attendance today'];
        }
        if ($scope === 'department') {
            $items[] = ['label' => 'Department attendance', 'question' => 'Department attendance today'];
        }
        if (in_array($scope, ['all', 'department'], true)) {
            $items[] = ['label' => 'Without shifts', 'question' => 'Employees without shifts today'];
        }
        array_push(
            $items,
            ['label' => 'My shift', 'question' => 'My shift today'],
            ['label' => 'My attendance', 'question' => 'My attendance today'],
            ['label' => 'Leave balance', 'question' => 'My leave balance'],
            ['label' => 'Pending leave', 'question' => 'My pending leave'],
            ['label' => 'My claims', 'question' => 'My claims'],
            ['label' => 'My timesheet', 'question' => 'My timesheet'],
            ['label' => 'Request leave', 'question' => 'Request leave'],
        );
        $items[] = ['label' => 'Help', 'question' => 'System help'];

        return $items;
    }

    /** Guided workflows need AI clarification rather than whole-question shortcuts. */
    public static function workflowShortcuts(string $scope, ?ChatbotAccess $access = null): array
    {
        $items = [];
        $items[] = ['label' => 'Leave request', 'question' => 'Help me submit a leave request in chat'];
        $items[] = ['label' => 'Attendance correction', 'question' => 'Help me request an attendance correction'];
        $items[] = ['label' => 'Claim draft', 'question' => 'Help me create a reimbursement draft'];
        $items[] = ['label' => 'My onboarding', 'question' => 'Show my onboarding checklist and task numbers'];
        $items[] = ['label' => 'Export CSV', 'question' => 'Help me generate a CSV report'];
        // Other modules (HR1, HR2, HR4, Administrative), answered from live records by the AI.
        // With RBAC loaded, each button appears only when the user's roles grant its permission.
        $can = static fn (string $permission, bool $default) => $access !== null && $access->usesRbac() ? $access->has($permission) : $default;
        $items[] = ['label' => 'Announcements', 'question' => 'Show current announcements and which ones I still need to acknowledge'];
        if ($can('payslip.view', true)) {
            $items[] = ['label' => 'My payslips', 'question' => 'List my released payslips'];
        }
        if ($can('learning.course.enroll', true)) {
            $items[] = ['label' => 'My training', 'question' => 'Show my course enrollments and training sessions'];
        }
        if ($can('facility.reserve', true)) {
            $items[] = ['label' => 'Facility bookings', 'question' => 'Show facility bookings for this week'];
        }
        if ($can('recruitment.application.view', $scope === 'all')) {
            $items[] = ['label' => 'Hiring pipeline', 'question' => 'How many job applications are in each stage?'];
        }
        if ($can('legal.view', $scope === 'all')) {
            $items[] = ['label' => 'Expiring permits', 'question' => 'Which contracts and permits expire within 30 days?'];
        }
        if (in_array($scope, ['all', 'department'], true)) {
            $items[] = ['label' => 'Review corrections', 'question' => $scope === 'all' ? 'List attendance correction requests for all accessible employees' : 'List attendance correction requests for my department'];
            $items[] = ['label' => 'Onboarding checklist', 'question' => 'Help me create an onboarding checklist'];
        }

        return $items;
    }

    public static function match(string $question, string $scope, string $today): ?array
    {
        $text = strtolower(trim(preg_replace('/\s+/u', ' ', $question) ?? $question));
        $text = rtrim($text, '?.!');
        if (preg_match('/\b(ORD-\d{4}-\d{1,12})\b/i', $question, $orderMatch)
            && preg_match('/\b(order|paid|payment|status|charge|charged|void|bayad)\b/i', $question)) {
            return [
                'arguments' => ['dataset' => 'restaurant_order_status', 'order_no' => strtoupper($orderMatch[1]), 'limit' => 1],
                'language' => preg_match('/\b(bayad|na ba)\b/i', $question) ? 'tl' : 'en',
                'scope' => 'all', 'kind' => 'order_status', 'tool' => 'get_module_records', 'page' => 'pos',
            ];
        }
        for ($i = 0; $i < 2; $i++) {
            $text = preg_replace('/^(?:please |show me |what is |what\x{2019}s |what\x{27}s |pakita |paki )/u', '', $text) ?? $text;
        }
        $aliases = [
            'schedule ko ngayon' => 'my shift today', 'shift ko ngayon' => 'my shift today', 'may pasok ba ako ngayon' => 'my shift today',
            'schedule ko bukas' => 'my shift tomorrow', 'shift ko bukas' => 'my shift tomorrow', 'may pasok ba ako bukas' => 'my shift tomorrow',
            'schedule ko kahapon' => 'my shift yesterday', 'shift ko kahapon' => 'my shift yesterday',
            'attendance ko ngayon' => 'my attendance today', 'attendance ko kahapon' => 'my attendance yesterday',
            'remaining leave ko' => 'my leave balance', 'leave balance ko' => 'my leave balance', 'ilan pa leave ko' => 'my leave balance',
            'pending leave ko' => 'my pending leave', 'leave requests ko' => 'my leave requests',
            'claims ko' => 'my claims', 'pending claims ko' => 'my pending claims', 'timesheet ko' => 'my timesheet',
            'paano mag request ng leave' => 'request leave', 'paano mag request ng shift' => 'request shift',
        ];
        $language = isset($aliases[$text]) ? 'tl' : 'en';
        $text = $aliases[$text] ?? $text;
        // Match complete personal questions so routine balance checks can read
        // live records even while the shared AI provider budget is exhausted.
        if (preg_match('/^(?:how (?:many|much) leave(?: days?| balances?)? (?:do )?i have(?: (?:left|remaining))?|(?:what (?:is|are) )?my (?:remaining )?leave balances?)$/D', $text)) {
            $text = 'my leave balance';
        }
        $plan = ['arguments' => ['self_only' => true], 'language' => $language, 'scope' => 'self'];
        if (preg_match('/^my (shift|shifts|schedule|attendance)(?: (today|tomorrow|yesterday))?$/D', $text, $m)) {
            $kind = $m[1] === 'attendance' ? 'attendance' : 'schedule';
            $day = $m[2] ?? 'today';
            $date = (new DateTimeImmutable($today, new DateTimeZone('Asia/Manila')))->modify($day === 'tomorrow' ? '+1 day' : ($day === 'yesterday' ? '-1 day' : '+0 days'))->format('Y-m-d');
            $plan['arguments'] += ['start_date' => $date, 'end_date' => $date];

            return $plan + ['kind' => $kind, 'tool' => $kind === 'schedule' ? 'get_schedules' : 'get_attendance', 'page' => $kind === 'schedule' ? ($scope === 'self' ? 'shift_requests' : 'shift_calendar') : 'attendance'];
        }
        $personal = [
            'my leave balance' => ['balance', 'get_leave_balances', 'leave_balance'],
            'my leave balances' => ['balance', 'get_leave_balances', 'leave_balance'],
            'my remaining leave' => ['balance', 'get_leave_balances', 'leave_balance'],
            'my pending leave' => ['leave', 'get_leave_requests', 'leave', 'Pending'],
            'my pending leave requests' => ['leave', 'get_leave_requests', 'leave', 'Pending'],
            'my leave requests' => ['leave', 'get_leave_requests', 'leave'],
            'my claims' => ['claims', 'get_claims', 'claims'],
            'my pending claims' => ['claims', 'get_claims', 'claims', 'Submitted'], // Endorsed claims also wait (for Finance)
            'my timesheet' => ['timesheets', 'get_timesheets', 'timesheet'],
            'my timesheets' => ['timesheets', 'get_timesheets', 'timesheet'],
        ];
        if (isset($personal[$text])) {
            [$kind, $tool, $page] = $personal[$text];
            if (isset($personal[$text][3])) {
                $plan['arguments']['status'] = $personal[$text][3];
            }

            return $plan + compact('kind', 'tool', 'page');
        }
        if (in_array($text, ['verified acc', 'verified accounts', 'verified account count', 'how many verified accounts'], true)) {
            $plan['arguments'] = [];
            $plan['scope'] = $scope;

            return $plan + ['kind' => 'statistics', 'tool' => 'get_user_statistics', 'page' => ''];
        }
        if (in_array($text, ['department attendance today', 'team attendance today', 'all attendance today', 'employees without shifts today'], true)) {
            $plan['scope'] = $scope;
            $plan['arguments'] = ['start_date' => $today, 'end_date' => $today];
            if ($scope === 'self') {
                return $plan + ['kind' => 'clarification', 'reply' => 'You can view your own records. Try “My attendance today” or “My shift today”.'];
            }
            if ($scope === 'all' && in_array($text, ['department attendance today', 'team attendance today'], true)) {
                return $plan + ['kind' => 'clarification', 'reply' => 'Which department do you mean? Use the Attendance page to choose a department; “All attendance today” shows all accessible employees.'];
            }
            if ($scope === 'department' && $text === 'all attendance today') {
                return $plan + ['kind' => 'clarification', 'reply' => 'Your access covers your department. Try “Department attendance today”.'];
            }
            $noShift = $text === 'employees without shifts today';

            return $plan + ['kind' => $noShift ? 'no_shifts' : 'attendance', 'tool' => $noShift ? 'get_employees_without_shifts' : 'get_attendance', 'page' => $noShift ? 'no_shifts' : 'attendance'];
        }
        $pages = ['help' => 'help', 'system help' => 'help', 'open help' => 'help', 'request leave' => 'assign_leave', 'request shift' => 'shift_requests', '/request_shift' => 'shift_requests',
            'change password' => 'change_password', 'change my password' => 'change_password', 'reset password' => 'change_password', 'new password' => 'change_password'];
        if (isset($pages[$text])) {
            $plan['arguments'] = ['page' => $pages[$text]];

            return $plan + ['kind' => 'navigation', 'tool' => 'get_navigation_link', 'page' => $pages[$text]];
        }

        return null;
    }
}
