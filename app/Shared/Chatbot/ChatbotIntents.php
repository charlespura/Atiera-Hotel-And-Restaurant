<?php

namespace App\Shared\Chatbot;

use DateTimeImmutable;
use DateTimeZone;

/** Whole-question matching keeps extra names, instructions and ranges on the AI path. */
final class ChatbotIntents
{
    /** @return list<array<string, string>> */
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

    /**
     * Guided workflows need AI clarification rather than whole-question shortcuts.
     *
     * @return list<array<string, string>>
     */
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

    /** @return array<string, mixed>|null */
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
        for ($i = 0; $i < 3; $i++) {
            $text = preg_replace('/^(?:(?:hi|hello|hey|good (?:morning|afternoon|evening))[ ,!]+|and |please |show me |what is |what\x{2019}s |what\x{27}s |pakita |paki )/u', '', $text) ?? $text;
        }
        if (preg_match('/^(?:hi|hello|hey|good (?:morning|afternoon|evening))$/D', $text)) {
            return ['arguments' => [], 'language' => 'en', 'scope' => 'self', 'kind' => 'clarification',
                'reply' => 'Hi! Ask me about hotel, restaurant, inventory, finance, fleet, administrative or employee services. I can check records your account can access.'];
        }
        if (preg_match('/^(?:paano(?: po)?(?: ako)? mag[\s\p{Pd}]*(?:file|request|apply|submit)(?: ng)? leave(?: request)?|how (?:do i|can i|to) (?:file|request|apply for|submit) (?:a |my )?leave(?: request)?)$/Du', $text)) {
            return ['arguments' => ['page' => 'assign_leave'], 'language' => str_starts_with($text, 'paano') ? 'tl' : 'en',
                'scope' => 'self', 'kind' => 'navigation', 'tool' => 'get_navigation_link', 'page' => 'assign_leave', 'guide' => 'leave_filing'];
        }
        $module = ChatbotModuleTopics::match($text, $today);
        if ($module !== null) {
            return $module;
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
        if (preg_match('/^(?:who(?: is|\x{2019}s|\x{27}s|s| are)? (?:absent|absentees?)|(?:list |show )?(?:the )?(?:absent|absentees|absences)|sino (?:ang )?(?:absent|wala))(?: today| ngayon)?$/Du', $text)) {
            $plan['scope'] = $scope;
            if ($scope === 'self') {
                return $plan + ['kind' => 'clarification', 'reply' => 'You can view your own records. Try “My attendance today”.'];
            }
            $plan['arguments'] = ['start_date' => $today, 'end_date' => $today, 'limit' => 25];

            return $plan + ['kind' => 'absent', 'tool' => 'get_absences', 'page' => 'attendance'];
        }
        $named = self::named($text, $scope, $today, $plan);
        if ($named !== null) {
            return $named;
        }
        $pages = ['help' => 'help', 'system help' => 'help', 'open help' => 'help', 'request leave' => 'assign_leave', 'request shift' => 'shift_requests', '/request_shift' => 'shift_requests',
            'change password' => 'change_password', 'change my password' => 'change_password', 'reset password' => 'change_password', 'new password' => 'change_password'];
        if (isset($pages[$text])) {
            $plan['arguments'] = ['page' => $pages[$text]];

            return $plan + ['kind' => 'navigation', 'tool' => 'get_navigation_link', 'page' => $pages[$text]];
        }

        return null;
    }

    private const NAME = "([\p{L}0-9][\p{L}0-9 .'\-]{1,60}?)";

    /** Names that are really pronouns or whole groups: these stay with the AI. */
    private static function plausibleName(string $name): bool
    {
        $name = trim($name);

        return $name !== ''
            && ! preg_match('/^(?:my|me|i|we|you|he|she|they|him|her|anyone|anybody|everyone|someone|somebody|all|the|an?|employees?|staff|people|team|department|dept)$/u', $name)
            && ! preg_match('/^(?:i|my|we|you|our|all|the) |\b(?:and|or|have|has|for|am|is|are|do|does|did|i|entitled|to|in|left)\b/u', $name); // several people or a sentence: leave it to the AI
    }

    /**
     * Menu prices, department headcount and named-employee lookups answered from live records.
     *
     * @param array<string, mixed> $plan
     * @return array<string, mixed>|null
     */
    private static function named(string $text, string $scope, string $today, array $plan): ?array
    {
        $n = self::NAME;
        // Menu price: "how much is chicken adobo", "price of halo-halo", "magkano mango shake".
        $item = null;
        if (preg_match('/^(?:how much (?:is|are|does|do) (?:the |a |an )?'.$n.'(?: cost| price)?|(?:the )?price of (?:the |a |an )?'.$n.'|magkano (?:ang |yung )?'.$n.'|'.$n.' price)$/Du', $text, $m)) {
            $item = trim(implode('', array_slice($m, 1)));
        }
        if ($item !== null && self::plausibleName($item)
            && ! preg_match('/\b(?:my|our|your|leave|salary|pay|payslip|claim|balance|overtime|bonus|tax|sss|deduction|loan|room|rate)\b/u', $item)) {
            return ['arguments' => ['dataset' => 'menu_items', 'employee_name' => $item, 'limit' => 5], 'language' => str_starts_with($text, 'magkano') ? 'tl' : 'en',
                'scope' => 'all', 'kind' => 'menu', 'tool' => 'get_module_records', 'page' => 'menu'];
        }
        // How many employees are in a department.
        if (preg_match('/^(?:how many|ilan(?:g)?) (?:employees?|empleyado|staff|people|tao|workers?) (?:are |ang )?(?:there )?(?:in|sa|at) (?:the )?'.$n.'(?: department| dept)?$/Du', $text, $m) && self::plausibleName($m[1])) {
            if ($scope === 'self') {
                return $plan + ['kind' => 'clarification', 'reply' => 'You can view your own records. Headcount needs department or all-employee access.'];
            }

            return ['arguments' => ['department' => trim($m[1]), 'limit' => 25], 'language' => str_starts_with($text, 'ilan') ? 'tl' : 'en',
                'scope' => $scope, 'kind' => 'headcount', 'tool' => 'get_employee_directory', 'page' => ''];
        }
        // Another employee's leave balance or clock-in (name or code such as EMP-010).
        $who = null;
        $kind = null;
        if (preg_match('/^(?:how many )?leave (?:balances?|days?)(?: of| for)? '.$n.'(?: have| has| left| remaining)?$/Du', $text, $m)
            || preg_match('/^'.$n.'(?:\'s)? leave balances?$/Du', $text, $m)) {
            [$who, $kind] = [$m[1], 'balance'];
        } elseif (preg_match('/^(?:is|did|has|does) '.$n.' (?:clock(?:ed)?[ -]?in|time[ -]?in|timed in)(?: yet| already)?(?: today| now)?$/Du', $text, $m)
            || preg_match('/^'.$n.'(?:\'s)? attendance(?: today)?$/Du', $text, $m)) {
            [$who, $kind] = [$m[1], 'attendance'];
        }
        if ($who !== null && self::plausibleName($who)) {
            $arguments = ['employee_name' => trim($who), 'limit' => 25];
            if ($kind === 'attendance') {
                $arguments += ['start_date' => $today, 'end_date' => $today];
            }

            return ['arguments' => $arguments, 'language' => 'en', 'scope' => $scope, 'kind' => $kind, 'named' => true,
                'tool' => $kind === 'balance' ? 'get_leave_balances' : 'get_attendance', 'page' => $kind === 'balance' ? 'leave_balance' : 'attendance'];
        }

        return null;
    }
}
