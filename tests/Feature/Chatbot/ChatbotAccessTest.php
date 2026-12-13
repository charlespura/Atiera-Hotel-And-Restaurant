<?php

namespace Tests\Feature\Chatbot;

use App\Services\Chatbot\ChatbotAccess;
use App\Services\Chatbot\ChatbotIntents;
use LogicException;
use Tests\TestCase;

// Ported from legacy/tests/php/chatbot-access.php.

/** Each check throws LogicException with its own message when it fails. */
final class ChatbotAccessTest extends TestCase
{
    public function test_chatbot_access_checks(): void
    {
        $checks = 0;
        $check = static function (bool $pass, string $message) use (&$checks): void {
            $checks++;
            if (! $pass) {
                throw new LogicException($message);
            }
        };
        $identity = static fn (array $roles, ?array $permissions, ?string $department = 'dept-1') => ['user_id' => 'u', 'employee_id' => 'e', 'department_id' => $department, 'role' => $roles[0], 'roles' => $roles, 'permissions' => $permissions];

        // Super Admin (RBAC): every permission at "all".
        $all = array_fill_keys(['attendance.view', 'schedule.view', 'leave.view', 'leave.approve', 'schedule.manage', 'payroll.run', 'user.manage'], 'all');
        $super = ChatbotAccess::fromIdentity($identity(['Super Admin'], $all));
        $check($super->overall() === 'all' && $super->authority() === 'admin', 'Super Admin must get all departments and admin actions.');
        $check($super->label('Super Admin') === 'Super Admin · all departments', 'Header label must name the real role.');

        // Payroll Officer: attendance for everyone, but only their own schedules.
        $payroll = ChatbotAccess::fromIdentity($identity(['Payroll Officer'], ['attendance.view' => 'all', 'payroll.run' => 'all']));
        $check($payroll->scope('attendance.view') === 'all' && $payroll->scope('schedule.view') === 'self', 'Each tool must use its own permission scope.');
        $check($payroll->authority() === 'employee', 'Viewing payroll data must not grant leave approval or scheduling.');

        // Manager: department scope, but only when the department is known.
        $managerPermissions = ['attendance.view' => 'department', 'leave.approve' => 'department', 'schedule.manage' => 'department'];
        $check(ChatbotAccess::fromIdentity($identity(['Manager'], $managerPermissions))->overall() === 'department', 'Manager sees the department.');
        $noDepartment = ChatbotAccess::fromIdentity($identity(['Manager'], $managerPermissions, null));
        $check($noDepartment->overall() === 'self' && $noDepartment->authority() === 'employee', 'Department scope without a department must fall back to own records.');

        // Recruiter without HR3 permissions: still reads their own HR3 records, nothing wider.
        $recruiter = ChatbotAccess::fromIdentity($identity(['Recruiter'], ['recruitment.application.view' => 'all']));
        $check($recruiter->overall() === 'self' && $recruiter->granted('recruitment.application.view') === 'all' && ! $recruiter->has('payroll.run'), 'Recruiter scope must follow RBAC.');
        $check($recruiter->granted('own.missing') === null && $recruiter->scope('own.missing') === 'self', 'Missing permission grants nothing beyond own records.');

        // Permissions not loaded: role names never grant anything, even Admin reaches only its own records.
        $unloadedAdmin = ChatbotAccess::fromIdentity($identity(['Super Admin', 'Admin'], null));
        $check(! $unloadedAdmin->usesRbac() && $unloadedAdmin->overall() === 'self' && $unloadedAdmin->granted('user.manage') === null, 'No permissions loaded: own records only, whatever the role name.');

        // Session form used by the widget.
        $session = ['rbac_loaded' => true, 'role_list' => ['Super Admin', 'Employee'], 'permissions' => $all, 'department_id' => 'd'];
        $check(ChatbotAccess::fromSession($session)->overall() === 'all', 'Widget must read RBAC from the session.');
        $check(ChatbotAccess::fromSession(['roles' => 'Manager', 'department_id' => 'd'])->overall() === 'self', 'An old role word in the session grants nothing.');

        // Shortcut buttons for other modules appear only with the permission.
        $labels = static fn (array $items) => array_column($items, 'label');
        $check(! in_array('Hiring pipeline', $labels(ChatbotIntents::workflowShortcuts('all', $payroll)), true), 'No hiring button without recruitment access.');
        $check(in_array('Hiring pipeline', $labels(ChatbotIntents::workflowShortcuts('self', $recruiter)), true), 'Recruiter gets the hiring button.');
        $check(in_array('Announcements', $labels(ChatbotIntents::workflowShortcuts('self', $recruiter)), true), 'Everyone gets announcements.');

        echo $checks." chatbot RBAC access checks passed.\n";

        $this->addToAssertionCount(1);
    }
}
